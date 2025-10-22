#!/usr/bin/env python3
"""
MikroTik Backup Script dengan RouterOS API + FTP
Backup otomatis dari MikroTik ke storage QNAP/NFS
"""

import sys
import os
import time
import datetime
import logging
from pathlib import Path
from ftplib import FTP
import requests
from routeros_api import RouterOsApiPool
from app_crypto import Crypto

# Konfigurasi
BACKUP_BASE_DIR = '/mnt/Backup-Mikrotik'
LARAVEL_API_BASE = 'http://127.0.0.1'

# Daftar kombinasi username/password yang akan dicoba
CREDENTIAL_COMBINATIONS = [
    ('admingias', 'sPRINghILL@suEBgI4S2021saP'),  # Router 7
    ('admingias', '&2017sprinGHIllbGPgias'),  # Router 6, 10
    ('admingias', 'gias168sa'),  # Router 4
    ('admin', 'gias168sa'),
    ('admin', ''),
    ('admingias', ''),
    ('admin', 'admin'),
    ('support', 'gias168sa'),
    ('supportgias', 'gias168sa'),
]

# Setup logging
def setup_logging():
    log_format = '%(asctime)s [%(levelname)s] %(message)s'
    
    # Use a log file location that www-data can write to
    log_file = '/var/log/mikrotik_backup.log'
    
    # Try to create log file with proper permissions
    try:
        with open(log_file, 'a') as f:
            pass
    except PermissionError:
        # Fallback to home directory or writable location
        import os
        log_file = f'/tmp/mikrotik_backup_{os.getuid()}.log'
    
    logging.basicConfig(
        level=logging.DEBUG,  # Changed to DEBUG for more verbose output
        format=log_format,
        handlers=[
            logging.StreamHandler(sys.stdout),
            logging.FileHandler(log_file)
        ]
    )
    return logging.getLogger(__name__)

logger = setup_logging()

class MikroTikBackupError(Exception):
    """Custom exception for backup errors"""
    pass

def get_router_info(router_id):
    """Get router information from Laravel API"""
    try:
        url = f"{LARAVEL_API_BASE}/api/router/{router_id}"
        response = requests.get(url, timeout=10)
        
        if response.status_code == 404:
            logger.error(f"Router {router_id} not found in database")
            return None
            
        if response.status_code != 200:
            logger.error(f"API error getting router {router_id}: {response.status_code}")
            return None
            
        data = response.json()
        
        # Validasi data required
        if not all(key in data for key in ['hostname', 'host']):
            logger.error(f"Invalid router data for {router_id}: missing required fields")
            return None
            
        # Set default credentials jika tidak ada
        if not data.get('username') or not data.get('password'):
            logger.warning(f"Missing credentials for router {router_id}, will try multiple combinations")
            
        return data
        
    except requests.RequestException as e:
        logger.error(f"Network error getting router {router_id}: {e}")
        return None
    except Exception as e:
        logger.error(f"Unexpected error getting router {router_id}: {e}")
        return None

def connect_to_mikrotik_with_fallback(host, db_username, db_password, port=8728):
    """Try to connect with database credentials first, then fallback to common combinations"""
    
    # Build credential list - database first, then common combinations
    credentials_to_try = []
    
    # Add database credentials if available
    if db_username and db_password:
        credentials_to_try.append((db_username, db_password))
    
    # Add common combinations
    for username, password in CREDENTIAL_COMBINATIONS:
        cred = (username, password)
        if cred not in credentials_to_try:
            credentials_to_try.append(cred)
    
    logger.info(f"Will try {len(credentials_to_try)} credential combinations for {host}")
    
    for i, (username, password) in enumerate(credentials_to_try, 1):
        try:
            logger.info(f"Trying credentials {i}/{len(credentials_to_try)}: {username}/{'*'*len(password)}")
            
            connection = RouterOsApiPool(
                host=host,
                username=username,
                password=password,
                plaintext_login=True,
                port=port
            )
            
            api = connection.get_api()
            logger.info(f"✅ Successfully connected to {host} with {username}")
            return connection, api, username, password
            
        except Exception as e:
            logger.debug(f"Credentials {username}/{'*'*len(password)} failed: {e}")
            continue
    
    raise MikroTikBackupError(f"All credential combinations failed for {host}")

def connect_to_mikrotik(host, username, password, port=8728, max_retries=3):
    """Connect to MikroTik with retry logic - DEPRECATED, use connect_to_mikrotik_with_fallback"""
    # This function is kept for compatibility but not used
    for attempt in range(1, max_retries + 1):
        try:
            logger.info(f"Connecting to {host}:{port} (attempt {attempt}/{max_retries})")
            
            connection = RouterOsApiPool(
                host=host,
                username=username,
                password=password,
                plaintext_login=True,
                port=port
            )
            
            api = connection.get_api()
            logger.info(f"Successfully connected to {host}")
            return connection, api
            
        except Exception as e:
            logger.warning(f"Connection attempt {attempt} failed: {e}")
            if attempt == max_retries:
                raise MikroTikBackupError(f"Failed to connect after {max_retries} attempts: {e}")
            time.sleep(2)
    
    return None, None

def wait_for_backup_file(api, filename, timeout=60):
    """Wait for backup file to be created on MikroTik"""
    file_resource = api.get_resource('/file')
    start_time = time.time()
    
    while time.time() - start_time < timeout:
        try:
            files = file_resource.call('print')
            for file_info in files:
                if file_info.get('name', '').strip().lower() == filename.lower():
                    size = file_info.get('size', '0')
                    logger.info(f"Backup file found: {filename} (size: {size})")
                    return True
            
            logger.debug(f"Waiting for backup file {filename}...")
            time.sleep(2)
            
        except Exception as e:
            logger.warning(f"Error checking backup file: {e}")
            time.sleep(2)
    
    logger.error(f"Timeout waiting for backup file {filename}")
    return False

def download_backup_via_ftp(host, username, password, remote_filename, local_path):
    """Download backup file via FTP"""
    try:
        logger.info(f"Downloading {remote_filename} via FTP from {host}")
        logger.debug(f"FTP credentials: {username} / {'*' * len(password)}")
        
        with FTP(host) as ftp:
            logger.debug(f"FTP connection established to {host}")
            ftp.login(user=username, passwd=password)
            logger.debug(f"FTP login successful for user: {username}")
            
            # List files to verify backup exists
            try:
                files = ftp.nlst()
                logger.debug(f"FTP files available: {len(files)} files")
                backup_files = [f for f in files if f.endswith('.backup')]
                logger.debug(f"Backup files found: {backup_files}")
                
                if remote_filename not in files:
                    logger.error(f"Remote file {remote_filename} not found in FTP directory")
                    return False
            except Exception as list_error:
                logger.warning(f"Could not list FTP files: {list_error}")
            
            # Get file size for progress
            try:
                file_size = ftp.size(remote_filename)
                logger.info(f"Remote file size: {file_size} bytes")
            except Exception as size_error:
                logger.warning(f"Could not get file size: {size_error}")
                file_size = None
            
            # Download file
            logger.debug(f"Starting FTP download to: {local_path}")
            with open(local_path, 'wb') as f:
                ftp.retrbinary(f'RETR {remote_filename}', f.write)
            
            logger.debug("FTP download completed")
        
        # Verify download
        if local_path.exists():
            downloaded_size = local_path.stat().st_size
            logger.info(f"Downloaded {downloaded_size} bytes to {local_path}")
            
            if downloaded_size < 1000:
                logger.warning(f"Downloaded file seems small ({downloaded_size} bytes)")
            
            return True
        else:
            logger.error("Downloaded file not found")
            return False
            
    except Exception as e:
        logger.error(f"FTP download failed: {e}")
        # Clean up partial file
        if local_path.exists():
            local_path.unlink()
        return False

def cleanup_remote_backup(api, backup_filename):
    """Remove backup file from MikroTik using RouterOS API resource methods"""
    try:
        logger.debug("=== CLEANUP REMOTE BACKUP ATTEMPT ===")
        
        # Get file resource
        file_resource = api.get_resource('/file')
        
        # Method 1: Find file by name and get ID
        logger.debug("Method 1: Finding file by name...")
        files = file_resource.get()
        target_file = None
        
        logger.debug(f"Found {len(files)} files on MikroTik")
        for file_item in files:
            file_name = file_item.get('name', '')
            logger.debug(f"Checking file: {file_name}")
            if file_name.lower() == backup_filename.lower():
                target_file = file_item
                logger.debug(f"Found target file: {target_file}")
                break
        
        if not target_file:
            logger.warning(f"Backup file {backup_filename} not found for cleanup")
            # List all backup files for debugging
            backup_files = [f for f in files if f.get('name', '').endswith('.backup')]
            logger.debug(f"Available backup files: {[f.get('name') for f in backup_files]}")
            return False
        
        # Method 2: Remove file using resource.remove()
        file_id = target_file.get('id')
        if file_id:
            logger.debug(f"Method 2: Removing file by ID: {file_id}")
            result = file_resource.remove(id=file_id)
            logger.debug(f"Removal result: {result}")
            logger.info(f"Successfully removed backup file: {backup_filename}")
            return True
        else:
            logger.warning(f"No ID found for file {backup_filename}")
            return False
            
    except Exception as e:
        logger.warning(f"Error during cleanup of {backup_filename}: {e}")
        logger.debug(f"Cleanup exception details: {type(e).__name__}: {e}")
        return False

def set_file_permissions(file_path):
    """Set proper file permissions and ownership"""
    try:
        # Set readable and writable permissions for owner and group
        os.chmod(file_path, 0o664)  # rw-rw-r-- allows deletion by web panel
        
        # Try to set www-data ownership using sudo if needed
        try:
            import pwd, grp
            www_data_uid = pwd.getpwnam('www-data').pw_uid
            www_data_gid = grp.getgrnam('www-data').gr_gid
            os.chown(file_path, www_data_uid, www_data_gid)
            logger.debug("Set file ownership to www-data with 664 permissions")
        except (PermissionError, KeyError) as e:
            logger.debug(f"Could not set www-data ownership directly: {e}")
            # Try using sudo as fallback
            try:
                import subprocess
                subprocess.run(['sudo', 'chown', 'www-data:www-data', str(file_path)], 
                             check=True, capture_output=True)
                logger.debug("Set file ownership to www-data using sudo")
            except (subprocess.CalledProcessError, FileNotFoundError):
                logger.debug("Could not set www-data ownership (sudo not available or failed)")
            
    except Exception as e:
        logger.warning(f"Could not set file permissions: {e}")

def backup_router(router_id, scheduler_name=None):
    """Main backup function for a single router"""
    try:
        logger.info(f"Starting backup for router {router_id}")
        if scheduler_name:
            logger.info(f"Backup for scheduler: {scheduler_name}")
        
        # Get router information
        router_info = get_router_info(router_id)
        if not router_info:
            raise MikroTikBackupError(f"Could not get router {router_id} information")
        
        hostname = router_info['hostname']
        host = router_info['host']
        db_username = router_info.get('username')
        db_password = router_info.get('password')
        port = router_info.get('ros_api_port', 8728)
        
        logger.info(f"Backup target: {hostname} ({host})")
        
        # Create backup directory with scheduler structure: scheduler-name/date/
        today = datetime.date.today().strftime('%Y-%m-%d')
        
        if scheduler_name:
            # New structure: /backup-base/scheduler-name/date/
            backup_dir = Path(BACKUP_BASE_DIR) / scheduler_name / today
        else:
            # Fallback to old structure for manual backups: /backup-base/date/
            backup_dir = Path(BACKUP_BASE_DIR) / "manual-backup" / today
            
        backup_dir.mkdir(parents=True, exist_ok=True)
        
        # Generate backup filename
        ip_parts = host.split('.')
        if len(ip_parts) >= 4:
            short_ip = f"{ip_parts[2]}.{ip_parts[3]}"
        else:
            short_ip = host.replace('.', '_')
        
        backup_filename = f"{hostname}_{short_ip}.backup"
        backup_path = backup_dir / backup_filename
        
        # Check if backup already exists
        if backup_path.exists():
            existing_size = backup_path.stat().st_size
            if existing_size > 1000:  # Real backup file
                logger.info(f"Valid backup already exists: {backup_path} ({existing_size} bytes)")
                return True
            else:
                logger.info(f"Removing small/dummy backup file: {backup_path} ({existing_size} bytes)")
                backup_path.unlink()
        
        # Connect to MikroTik with credential fallback
        connection, api, working_username, working_password = connect_to_mikrotik_with_fallback(host, db_username, db_password, port)
        
        try:
            # Create backup on MikroTik
            logger.info(f"Creating backup '{backup_filename}' on {hostname}")
            backup_resource = api.get_resource('/system/backup')
            backup_resource.call('save', {'name': backup_filename})
            
            # Wait for backup to complete
            if not wait_for_backup_file(api, backup_filename):
                raise MikroTikBackupError(f"Backup file {backup_filename} was not created")
            
            # List files before download for debugging
            logger.debug("Files on MikroTik before download:")
            file_resource = api.get_resource('/file')
            files_before = file_resource.call('print')
            for f in files_before:
                if backup_filename.lower() in f.get('name', '').lower():
                    logger.debug(f"  Found backup file: {f.get('name')} (size: {f.get('size')})")
            
            # Download backup via FTP
            if not download_backup_via_ftp(host, working_username, working_password, backup_filename, backup_path):
                raise MikroTikBackupError("Failed to download backup file")
            
            # Verify backup file
            final_size = backup_path.stat().st_size
            if final_size < 1000:
                raise MikroTikBackupError(f"Backup file too small ({final_size} bytes)")
            
            # Set proper permissions
            set_file_permissions(backup_path)
            
            # Cleanup remote backup file
            logger.info("Attempting to cleanup backup file from MikroTik...")
            cleanup_success = cleanup_remote_backup(api, backup_filename)
            
            if cleanup_success:
                logger.info("✅ Backup file successfully removed from MikroTik")
            else:
                logger.warning("⚠️ Cleanup failed, but backup was successful - file may remain on router")
            
            logger.info(f"✅ Backup completed successfully: {backup_path} ({final_size} bytes)")
            return True
            
        finally:
            if connection:
                connection.disconnect()
                logger.debug("Disconnected from MikroTik")
        
    except MikroTikBackupError as e:
        logger.error(f"❌ Backup failed for router {router_id}: {e}")
        return False
    except Exception as e:
        logger.error(f"❌ Unexpected error backing up router {router_id}: {e}")
        return False

def main():
    """Main entry point"""
    if len(sys.argv) < 2:
        print("Usage: backup_mikrotik_production.py <router_id> [scheduler_name]")
        print("Examples:")
        print("  python3 backup_mikrotik_production.py 4")
        print("  python3 backup_mikrotik_production.py 4 'Backup-Main-Router'")
        print("  python3 backup_mikrotik_production.py --weekly")
        sys.exit(1)
    
    arg = sys.argv[1]
    
    if arg == '--weekly':
        logger.info("Starting weekly backup for all routers")
        # TODO: Implement weekly backup for all routers
        print("Weekly backup not implemented yet")
        sys.exit(1)
    elif arg == '--monthly':
        logger.info("Starting monthly backup archive")
        # TODO: Implement monthly archive
        print("Monthly archive not implemented yet")
        sys.exit(1)
    else:
        # Single router backup
        router_id = arg
        scheduler_name = sys.argv[2] if len(sys.argv) > 2 else None
        
        logger.info(f"Starting single router backup: {router_id}")
        if scheduler_name:
            logger.info(f"Scheduler: {scheduler_name}")
        
        success = backup_router(router_id, scheduler_name)
        if success:
            print(f"[backup] Backup completed successfully for router {router_id}")
            sys.exit(0)
        else:
            print(f"[backup] Backup failed for router {router_id}")
            sys.exit(1)

if __name__ == '__main__':
    main()