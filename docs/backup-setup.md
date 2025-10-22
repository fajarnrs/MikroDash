# Backup Setup Guide

This guide covers configuring and managing MikroTik router backups in MikroDash.

## Table of Contents

1. [Storage Configuration](#storage-configuration)
2. [Router Setup](#router-setup)
3. [Scheduler Configuration](#scheduler-configuration)
4. [Backup Types](#backup-types)
5. [Retention Policies](#retention-policies)
6. [Troubleshooting](#troubleshooting)

## Storage Configuration

### NFS Storage Setup

MikroDash supports various storage backends for backups:

#### 1. NFS Network Storage

```bash
# Install NFS client
# Ubuntu:
sudo apt-get install -y nfs-common

# AlmaLinux:
sudo dnf install -y nfs-utils

# Create mount point
sudo mkdir -p /mnt/backup-mikrotik

# Mount NFS share
sudo mount -t nfs your-nfs-server:/backup/mikrotik /mnt/backup-mikrotik

# Add to /etc/fstab for persistent mount
echo "your-nfs-server:/backup/mikrotik /mnt/backup-mikrotik nfs defaults,_netdev 0 0" | sudo tee -a /etc/fstab
```

#### 2. Local Storage

```bash
# Create local backup directory
sudo mkdir -p /opt/mikrodash-backups
sudo chown mikrodash:nginx /opt/mikrodash-backups
sudo chmod 775 /opt/mikrodash-backups

# Update environment variable
echo "BACKUP_BASE_PATH=/opt/mikrodash-backups" >> /opt/mikrodash/frontend/.env
```

#### 3. SMB/CIFS Storage

```bash
# Install CIFS utilities
sudo apt-get install -y cifs-utils  # Ubuntu
sudo dnf install -y cifs-utils      # AlmaLinux

# Create credentials file
sudo nano /etc/cifs-credentials
```

Content of `/etc/cifs-credentials`:

```
username=your-smb-username
password=your-smb-password
domain=your-domain
```

```bash
# Secure credentials file
sudo chmod 600 /etc/cifs-credentials

# Mount SMB share
sudo mount -t cifs //your-smb-server/backup /mnt/backup-mikrotik -o credentials=/etc/cifs-credentials,uid=mikrodash,gid=nginx

# Add to fstab
echo "//your-smb-server/backup /mnt/backup-mikrotik cifs credentials=/etc/cifs-credentials,uid=mikrodash,gid=nginx 0 0" | sudo tee -a /etc/fstab
```

### Storage Structure

MikroDash organizes backups in the following structure:

```
/mnt/backup-mikrotik/
├── scheduler-name-1/
│   ├── 2024-01-15/
│   │   ├── router1-192.168.1.1/
│   │   │   ├── config-2024-01-15-10-30-00.backup
│   │   │   └── config-2024-01-15-10-30-00.rsc
│   │   └── router2-192.168.1.2/
│   │       ├── config-2024-01-15-10-30-00.backup
│   │       └── config-2024-01-15-10-30-00.rsc
│   └── 2024-01-16/
├── scheduler-name-2/
│   └── 2024-01-15/
└── manual-backups/
    └── 2024-01-15/
```

## Router Setup

### Adding Routers

1. **Access Admin Panel**: Navigate to your MikroDash installation
2. **Login**: Use your admin credentials
3. **Add Router**: Go to Routers section and click "Add Router"

### Router Configuration Fields

| Field | Description | Example |
|-------|-------------|---------|
| Name | Router identifier | Office-Main-Router |
| IP Address | Router IP address | 192.168.1.1 |
| Username | RouterOS username | admin |
| Password | RouterOS password | (encrypted automatically) |
| Port | RouterOS API port | 8728 |
| Description | Optional description | Main office router |

### RouterOS Configuration

Ensure your MikroTik router has:

1. **API Service Enabled**:

```
/ip service
set api disabled=no port=8728
```

2. **User with Backup Permissions**:

```
/user group
add name=backup-user policy=read,write,policy,test,password,web,!local,!telnet,!ssh,!ftp,!reboot,!api,backup

/user
add name=backup-user group=backup-user password=secure-password
```

3. **FTP Service Enabled** (for file download):

```
/ip service
set ftp disabled=no port=21
```

## Scheduler Configuration

### Creating Backup Schedules

1. **Navigate to Schedulers**: In the admin panel, go to Backup Schedulers
2. **Create New Scheduler**: Click "Add Scheduler"
3. **Configure Schedule**: Set name, cron expression, and routers

### Scheduler Fields

| Field | Description | Example |
|-------|-------------|---------|
| Name | Scheduler identifier | daily-backup |
| Description | Schedule description | Daily backup at 2 AM |
| Cron Expression | Cron schedule | `0 2 * * *` |
| Active | Enable/disable schedule | Yes |
| Routers | Routers to backup | Select multiple |

### Cron Expression Examples

| Expression | Description |
|------------|-------------|
| `0 2 * * *` | Daily at 2 AM |
| `0 2 * * 1` | Weekly on Monday at 2 AM |
| `0 */6 * * *` | Every 6 hours |
| `0 2 1 * *` | Monthly on 1st at 2 AM |
| `0 2 1 */3 *` | Quarterly on 1st at 2 AM |

### Manual Backup

For immediate backups:

1. **Go to Routers**: Select the router
2. **Click Backup**: Use the backup button
3. **Monitor Progress**: Check backup history

## Backup Types

### Configuration Backup (.backup)

Binary backup file containing:
- Complete router configuration
- User accounts and certificates
- Scripts and schedules
- Can be restored directly

### Script Export (.rsc)

Text-based export containing:
- Configuration commands
- Human-readable format
- Can be edited before import
- Useful for configuration review

### Backup Process

1. **Connect to Router**: Using RouterOS API
2. **Create Backup**: Generate .backup file on router
3. **Export Configuration**: Generate .rsc file
4. **Download Files**: Transfer via FTP
5. **Store Safely**: Move to configured storage
6. **Update Database**: Record backup metadata

## Retention Policies

### Configure Retention

Edit `/opt/mikrodash/frontend/.env`:

```env
# Keep backups for 30 days
BACKUP_RETENTION_DAYS=30

# Maximum backups per router
MAX_BACKUPS_PER_ROUTER=100

# Enable automatic cleanup
BACKUP_CLEANUP_ENABLED=true
```

### Cleanup Schedule

Cleanup runs automatically via cron:

```bash
# Check cron schedule
sudo -u mikrodash crontab -l

# Manual cleanup
cd /opt/mikrodash/frontend
php artisan backup:cleanup
```

### Custom Retention Script

Create `/opt/mikrodash/scripts/custom_cleanup.sh`:

```bash
#!/bin/bash

BACKUP_BASE="/mnt/backup-mikrotik"
RETENTION_DAYS=30

# Different retention for different schedulers
declare -A RETENTION_POLICIES=(
    ["daily-backup"]=7
    ["weekly-backup"]=30
    ["monthly-backup"]=365
    ["critical-systems"]=90
)

for scheduler in "${!RETENTION_POLICIES[@]}"; do
    retention_days=${RETENTION_POLICIES[$scheduler]}
    scheduler_path="$BACKUP_BASE/$scheduler"
    
    if [ -d "$scheduler_path" ]; then
        echo "Cleaning $scheduler with $retention_days days retention"
        find "$scheduler_path" -name "*.backup" -mtime +$retention_days -delete
        find "$scheduler_path" -name "*.rsc" -mtime +$retention_days -delete
        find "$scheduler_path" -type d -empty -delete
    fi
done

echo "Custom cleanup completed at $(date)"
```

## Monitoring and Alerts

### Backup Status Monitoring

Check backup status via:

1. **Web Interface**: Backup History section
2. **Database Query**:

```sql
SELECT 
    r.name,
    bh.status,
    bh.started_at,
    bh.completed_at,
    bh.error_message
FROM backup_histories bh
JOIN routers r ON bh.router_id = r.id
WHERE bh.started_at >= NOW() - INTERVAL '24 hours'
ORDER BY bh.started_at DESC;
```

3. **Log Files**:

```bash
# Backup logs
tail -f /var/log/mikrodash-backup.log

# System logs
journalctl -u mikrodash-api -f
```

### Email Notifications

Configure in `/opt/mikrodash/frontend/.env`:

```env
# Mail settings
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-server.com
MAIL_PORT=587
MAIL_USERNAME=your-email@domain.com
MAIL_PASSWORD=your-email-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@your-domain.com
MAIL_FROM_NAME="MikroDash"

# Notification settings
BACKUP_FAILURE_NOTIFICATIONS=true
BACKUP_SUCCESS_NOTIFICATIONS=false
NOTIFICATION_EMAIL=admin@your-domain.com
```

### Custom Monitoring Script

Create `/opt/mikrodash/scripts/backup_monitor.sh`:

```bash
#!/bin/bash

# Check for failed backups in last 24 hours
FAILED_BACKUPS=$(cd /opt/mikrodash/frontend && php artisan tinker --execute="
echo App\Models\BackupHistory::where('status', 'failed')
    ->where('started_at', '>=', now()->subDay())
    ->count();
")

if [ "$FAILED_BACKUPS" -gt 0 ]; then
    echo "WARNING: $FAILED_BACKUPS failed backups in last 24 hours"
    # Send notification
    mail -s "MikroDash: Backup Failures Detected" admin@your-domain.com << EOF
$FAILED_BACKUPS backup failures detected in the last 24 hours.
Please check the MikroDash admin panel for details.

Dashboard: https://your-mikrodash-url.com
EOF
else
    echo "OK: No failed backups in last 24 hours"
fi
```

## Troubleshooting

### Common Issues

#### 1. Connection Failures

**Symptoms**: Cannot connect to router
**Solutions**:
- Verify IP address and port
- Check RouterOS API service
- Verify firewall rules
- Test network connectivity

```bash
# Test API connection
telnet router-ip 8728

# Check if API service is running
ssh admin@router-ip "/ip service print"
```

#### 2. Authentication Errors

**Symptoms**: Login failed errors
**Solutions**:
- Verify username/password
- Check user permissions
- Ensure user group has backup policy

```bash
# Check user permissions on router
/user print detail
/user group print detail
```

#### 3. FTP Download Failures

**Symptoms**: Backup created but not downloaded
**Solutions**:
- Check FTP service status
- Verify FTP user permissions
- Check firewall for FTP ports

```bash
# Test FTP connection
ftp router-ip
# Try anonymous or specific user
```

#### 4. Storage Issues

**Symptoms**: Cannot save backup files
**Solutions**:
- Check mount status
- Verify permissions
- Check disk space

```bash
# Check mount status
mount | grep backup

# Check permissions
ls -la /mnt/backup-mikrotik

# Check disk space
df -h /mnt/backup-mikrotik
```

#### 5. Python Script Errors

**Symptoms**: Backup process fails with Python errors
**Solutions**:
- Check virtual environment
- Verify dependencies
- Check Python script permissions

```bash
# Test Python environment
cd /opt/mikrodash/scripts
source venv/bin/activate
python -c "import routeros_api, Crypto; print('Dependencies OK')"

# Check script permissions
ls -la /opt/mikrodash/scripts/backup_mikrotikv2.py
```

### Debug Mode

Enable debug logging:

```bash
cd /opt/mikrodash/frontend

# Enable debug temporarily
sed -i 's/APP_DEBUG=false/APP_DEBUG=true/' .env
php artisan config:clear

# Run backup manually for debugging
php artisan backup:router 1

# Disable debug mode
sed -i 's/APP_DEBUG=true/APP_DEBUG=false/' .env
php artisan config:cache
```

### Log Analysis

Key log files:

```bash
# Laravel logs
tail -f /opt/mikrodash/frontend/storage/logs/laravel.log

# Backup specific logs
tail -f /var/log/mikrodash-backup.log

# System service logs
journalctl -u mikrodash-api -f
journalctl -u mikrodash-queue -f

# Nginx logs
tail -f /var/log/nginx/access.log
tail -f /var/log/nginx/error.log
```

## Best Practices

1. **Regular Testing**: Test backup restore procedures
2. **Multiple Schedules**: Use different retention for different backup types
3. **Monitoring**: Set up automated monitoring and alerts
4. **Security**: Use strong passwords and limit API access
5. **Storage**: Ensure adequate storage space with monitoring
6. **Documentation**: Document your backup procedures and schedules

## Next Steps

- [Configuration Guide](configuration.md)
- [SSL Setup](ssl-setup.md)
- [API Documentation](api-docs.md)