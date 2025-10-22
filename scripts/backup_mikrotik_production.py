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
    logging.basicConfig(
        level=logging.INFO,
        format=log_format,
        handlers=[
            logging.StreamHandler(sys.stdout),
            logging.FileHandler('/tmp/mikrotik_backup.log')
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
        
        with FTP(host) as ftp:
            ftp.login(user=username, passwd=password)
            
            # Get file size for progress
            try:
                file_size = ftp.size(remote_filename)
                logger.info(f"Remote file size: {file_size} bytes")
            except:
                file_size = None
            
            # Download file
            with open(local_path, 'wb') as f:
                ftp.retrbinary(f'RETR {remote_filename}', f.write)
        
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

def cleanup_remote_backup(api, filename):
    """Remove backup file from MikroTik"""
    try:
        logger.info(f"Cleaning up remote backup file: {filename}")
        
        file_resource = api.get_resource('/file')
        files = file_resource.call('print')
        
        for file_info in files:
            if file_info.get('name', '').strip().lower() == filename.lower():
                file_id = file_info.get('.id')
                if file_id:
                    file_resource.call('remove', {'numbers': file_id})
                    logger.info(f"Removed backup file {filename} from MikroTik")
                    return True
        
        logger.warning(f"Backup file {filename} not found for cleanup")
        return False
        
    except Exception as e:
        logger.warning(f"Failed to cleanup remote backup: {e}")
        return False

def set_file_permissions(file_path):
    """Set proper file permissions and ownership"""
    try:
        # Set readable permissions
        os.chmod(file_path, 0o644)
        
        # Try to set www-data ownership
        try:
            import pwd, grp
            www_data_uid = pwd.getpwnam('www-data').pw_uid
            www_data_gid = grp.getgrnam('www-data').gr_gid
            os.chown(file_path, www_data_uid, www_data_gid)
            logger.debug("Set file ownership to www-data")
        except (PermissionError, KeyError):
            logger.debug("Could not set www-data ownership (not running as root)")
            
    except Exception as e:
        logger.warning(f"Could not set file permissions: {e}")

def backup_router(router_id):
    """Main backup function for a single router"""
    try:
        logger.info(f"Starting backup for router {router_id}")
        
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
        
        # Create backup directory
        today = datetime.date.today().strftime('%Y-%m-%d')
        backup_dir = Path(BACKUP_BASE_DIR) / today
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
            
            # Download backup via FTP
            if not download_backup_via_ftp(host, working_username, working_password, backup_filename, backup_path):
                raise MikroTikBackupError("Failed to download backup file")
            
            # Verify backup file
            final_size = backup_path.stat().st_size
            if final_size < 1000:
                raise MikroTikBackupError(f"Backup file too small ({final_size} bytes)")
            
            # Set proper permissions
            set_file_permissions(backup_path)
            
            # Cleanup remote file
            cleanup_remote_backup(api, backup_filename)
            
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
        print("Usage: backup_mikrotik_production.py <router_id> [--weekly|--monthly]")
        print("Examples:")
        print("  python3 backup_mikrotik_production.py 4")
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
        logger.info(f"Starting single router backup: {router_id}")
        
        success = backup_router(router_id)
        if success:
            print(f"[backup] Backup completed successfully for router {router_id}")
            sys.exit(0)
        else:
            print(f"[backup] Backup failed for router {router_id}")
            sys.exit(1)

if __name__ == '__main__':
    main()