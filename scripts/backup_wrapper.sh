#!/bin/bash

# Backup wrapper script that ensures proper permissions
# This script should be run with sudo or as root for proper ownership

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKUP_SCRIPT="$SCRIPT_DIR/backup_mikrotikv2.py"

# Ensure backup directories have proper permissions
sudo mkdir -p /mnt/Backup-Mikrotik/$(date +%Y-%m-%d)
sudo chown www-data:www-data /mnt/Backup-Mikrotik/$(date +%Y-%m-%d)
sudo chmod 775 /mnt/Backup-Mikrotik/$(date +%Y-%m-%d)

# Run the backup script
python3 "$BACKUP_SCRIPT" "$@"

# Fix permissions of any files created today
TODAY=$(date +%Y-%m-%d)
if [ -d "/mnt/Backup-Mikrotik/$TODAY" ]; then
    sudo chown www-data:www-data /mnt/Backup-Mikrotik/$TODAY/*.backup 2>/dev/null || true
    sudo chmod 664 /mnt/Backup-Mikrotik/$TODAY/*.backup 2>/dev/null || true
fi