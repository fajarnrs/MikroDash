#!/bin/bash

# Wrapper script to run backup with proper permissions
# Usage: ./run_backup_with_sudo.sh <router_id>

if [ $# -eq 0 ]; then
    echo "Usage: $0 <router_id>"
    echo "Example: $0 4"
    exit 1
fi

ROUTER_ID=$1
SCRIPT_DIR="/opt/mikro-dash/mikrodash-scripts"
BACKUP_SCRIPT="$SCRIPT_DIR/backup_mikrotikv2.py"
TODAY=$(date +%Y-%m-%d)
BACKUP_DIR="/mnt/Backup-Mikrotik/$TODAY"

# Check if script exists
if [ ! -f "$BACKUP_SCRIPT" ]; then
    echo "Error: Backup script not found at $BACKUP_SCRIPT"
    exit 1
fi

# Create backup directory with proper permissions
echo "Setting up backup directory..."
sudo mkdir -p "$BACKUP_DIR"
sudo chown www-data:www-data "$BACKUP_DIR"
sudo chmod 775 "$BACKUP_DIR"

# Run backup script
echo "Running backup for router $ROUTER_ID..."
cd "$SCRIPT_DIR"
python3 "$BACKUP_SCRIPT" "$ROUTER_ID"
BACKUP_RESULT=$?

# Set proper permissions for all backup files created today
echo "Setting proper permissions..."
sudo chown -R www-data:www-data "$BACKUP_DIR"
sudo chmod 775 "$BACKUP_DIR"
sudo chmod 644 "$BACKUP_DIR"/*.backup 2>/dev/null || true

if [ $BACKUP_RESULT -eq 0 ]; then
    echo "✅ Backup and permission setup completed successfully."
else
    echo "❌ Backup failed."
fi

exit $BACKUP_RESULT