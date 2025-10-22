# MikroTik Backup File Permissions Fix

## Problem
Web panel couldn't delete backup files due to permission issues:
- Files were created with restrictive permissions (644)
- Files were owned by script runner instead of www-data
- Web panel runs as www-data user

## Solution Applied

### 1. Updated backup script permissions
- Changed file creation permissions from 644 to 664 (rw-rw-r--)
- Files are now writable by owner and group

### 2. Fixed file ownership
- All backup files are now owned by www-data:www-data
- Web panel can delete files successfully

### 3. Created backup wrapper script
- backup_wrapper.sh ensures proper permissions
- Can be used for automated backups via cron

## Commands Used
```bash
# Fix existing files
sudo chown www-data:www-data /mnt/Backup-Mikrotik/*/*.backup
sudo chmod 664 /mnt/Backup-Mikrotik/*/*.backup

# Make backup directory writable
sudo chmod 775 /mnt/Backup-Mikrotik/*/

# Add user to www-data group (requires re-login)
sudo usermod -a -G www-data gias
```

## For Future Automated Backups
Use the backup_wrapper.sh script which handles permissions automatically:
```bash
./backup_wrapper.sh 4
```

## Verification
Test file deletion permissions:
```bash
sudo -u www-data php -r "echo is_writable('/mnt/Backup-Mikrotik/2025-10-21/file.backup') ? 'YES' : 'NO';"
```