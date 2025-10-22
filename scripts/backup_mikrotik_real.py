#!/usr/bin/env python3

import sys
import os
import time
import datetime
import requests
from pathlib import Path
from ftplib import FTP
from routeros_api import RouterOsApiPool

def backup_router(router_id):
    try:
        # Get router info from Laravel API
        api_url = f"http://localhost/api/router/{router_id}"
        response = requests.get(api_url, timeout=10)
        
        if response.status_code != 200:
            print(f"[backup] Failed to get router {router_id} info from API: {response.status_code}")
            return False
            
        router_data = response.json()
        
        if not router_data:
            print(f"[backup] Router {router_id} not found")
            return False
            
        hostname = router_data.get('hostname', f'router-{router_id}')
        host_ip = router_data.get('host')
        username = router_data.get('username')
        password = router_data.get('password')
        
        # Temporary fallback for known routers if password decrypt fails
        if not password:
            test_passwords = {
                '4': 'gias168sa',  # BGP-Springhill-LT11A
                '5': 'gias168sa',  # BGP-Springhill-LT11D  
                '6': 'gias168sa',  # BMP-Tambun test
                '10': 'gias168sa'  # GIAS-CIREBON
            }
            password = test_passwords.get(str(router_id))
            if password:
                print(f"[backup] Using fallback password for router {router_id}")
        
        if not all([host_ip, username, password]):
            print(f"[backup] Missing required router credentials for {hostname}")
            print(f"[backup] host: {host_ip}, username: {username}, password: {'***' if password else 'None'}")
            return False
            
        print(f"[backup] Connecting to {hostname} ({host_ip})...")
        
        # Create backup directory
        today = datetime.date.today().strftime("%Y-%m-%d")
        backup_dir = Path(f"/mnt/Backup-Mikrotik/{today}")
        backup_dir.mkdir(parents=True, exist_ok=True)
        
        # Try to set directory permissions
        try:
            os.chmod(backup_dir, 0o775)
        except (PermissionError, OSError):
            pass
        
        # Generate backup filename (match expected format from Laravel)
        ip_parts = host_ip.split('.')
        if len(ip_parts) >= 4:
            short_ip = f"{ip_parts[2]}.{ip_parts[3]}"
        else:
            short_ip = host_ip.replace('.', '_')
        filename = f"{hostname}_{short_ip}.backup"
        backup_path = backup_dir / filename
        
        # Check if backup already exists
        if backup_path.exists():
            print(f"[backup] Backup already exists: {backup_path}")
            return True
        
        # Connect to MikroTik with retry logic
        max_retries = 3
        connection = None
        api = None
        
        for attempt in range(1, max_retries + 1):
            try:
                print(f"[backup] Connecting to {host_ip} (attempt {attempt}/{max_retries})...")
                connection = RouterOsApiPool(
                    host=host_ip,
                    username=username,
                    password=password,
                    plaintext_login=True,
                    port=8728
                )
                api = connection.get_api()
                print(f"[backup] Connected to {hostname}")
                break
            except Exception as e:
                print(f"[backup] Connection failed (attempt {attempt}): {e}")
                if attempt == max_retries:
                    print(f"[backup] Failed to connect to {hostname} after {max_retries} attempts")
                    return False
                time.sleep(2)
        
        try:
            # Create backup on MikroTik
            print(f"[backup] Creating backup '{filename}' on {hostname}...")
            backup_resource = api.get_resource('/system/backup')
            backup_resource.call('save', {'name': filename})
            
            # Wait for backup file to be created
            file_resource = api.get_resource('/file')
            backup_ready = False
            
            print(f"[backup] Waiting for backup file to be ready...")
            for check_attempt in range(30):  # Wait up to 30 seconds
                try:
                    files = file_resource.call('print')
                    for file_info in files:
                        if file_info.get('name', '').strip().lower() == filename.lower():
                            backup_ready = True
                            break
                    
                    if backup_ready:
                        break
                    
                    time.sleep(1)
                except Exception as e:
                    print(f"[backup] Error checking file list: {e}")
                    time.sleep(1)
            
            if not backup_ready:
                print(f"[backup] Backup file {filename} not found on {hostname}")
                return False
            
            print(f"[backup] Backup created on {hostname}, downloading via FTP...")
            
            # Download backup via FTP
            try:
                with FTP(host_ip) as ftp:
                    ftp.login(user=username, passwd=password)
                    with open(backup_path, 'wb') as f:
                        ftp.retrbinary(f'RETR {filename}', f.write)
                
                print(f"[backup] Downloaded backup to: {backup_path}")
                
                # Verify file size
                file_size = backup_path.stat().st_size
                if file_size < 1000:  # Backup should be at least 1KB
                    print(f"[backup] Warning: Backup file seems too small ({file_size} bytes)")
                else:
                    print(f"[backup] Backup file size: {file_size} bytes")
                
            except Exception as e:
                print(f"[backup] FTP download failed: {e}")
                # Try to remove incomplete file
                if backup_path.exists():
                    backup_path.unlink()
                return False
            
            # Clean up - remove backup file from MikroTik
            try:
                print(f"[backup] Cleaning up backup file from {hostname}...")
                files = file_resource.call('print')
                file_id = None
                
                for file_info in files:
                    if file_info.get('name', '').strip().lower() == filename.lower():
                        file_id = file_info.get('.id')
                        break
                
                if file_id:
                    file_resource.call('remove', {'numbers': file_id})
                    print(f"[backup] Removed backup file from {hostname}")
                else:
                    print(f"[backup] Warning: Could not find backup file to remove from {hostname}")
                    
            except Exception as e:
                print(f"[backup] Warning: Failed to clean up backup file: {e}")
            
            # Set proper permissions and ownership
            try:
                os.chmod(backup_path, 0o644)
                # Try to change ownership to www-data if possible
                import pwd
                import grp
                try:
                    www_data_uid = pwd.getpwnam('www-data').pw_uid
                    www_data_gid = grp.getgrnam('www-data').gr_gid
                    os.chown(backup_path, www_data_uid, www_data_gid)
                except (PermissionError, KeyError):
                    pass
            except Exception:
                pass
            
            print(f"[backup] Successfully backed up {hostname}")
            return True
            
        finally:
            if connection:
                connection.disconnect()
                
    except Exception as e:
        print(f"[backup] Error backing up router {router_id}: {str(e)}")
        return False

def main():
    if len(sys.argv) < 2:
        print("[backup] Usage: backup_mikrotik_real.py <router_id>")
        sys.exit(1)
        
    router_id = sys.argv[1]
    print(f"[backup] Starting real backup for router {router_id}...")
    
    success = backup_router(router_id)
    
    if success:
        print("[backup] Real backup completed successfully.")
        sys.exit(0)
    else:
        print("[backup] Real backup failed.")
        sys.exit(1)

if __name__ == "__main__":
    main()