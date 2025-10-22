# MikroDash Configuration Guide

This guide covers advanced configuration options for MikroDash after installation.

## Table of Contents

1. [Environment Configuration](#environment-configuration)
2. [Database Configuration](#database-configuration)
3. [Storage Configuration](#storage-configuration)
4. [Security Configuration](#security-configuration)
5. [Performance Tuning](#performance-tuning)
6. [SSL/TLS Setup](#ssltls-setup)
7. [Backup Retention](#backup-retention)
8. [Monitoring and Logging](#monitoring-and-logging)

## Environment Configuration

### Laravel Environment (.env)

Key configuration options in `/opt/mikrodash/frontend/.env`:

```env
# Application
APP_NAME="MikroDash"
APP_ENV=production
APP_KEY=base64:your-generated-key
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=mikrodash
DB_USERNAME=mikro
DB_PASSWORD=your_secure_password

# Encryption (32-byte base64 encoded key)
APP_ENC_KEY_BASE64=your_base64_encoded_32_byte_key

# Go API
GO_API_BASE=http://127.0.0.1:8081/api/v1

# Queue Configuration
QUEUE_CONNECTION=database

# Logging
LOG_CHANNEL=stack
LOG_LEVEL=error

# Mail Configuration (for notifications)
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-server.com
MAIL_PORT=587
MAIL_USERNAME=your-email@domain.com
MAIL_PASSWORD=your-email-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@your-domain.com
MAIL_FROM_NAME="MikroDash"

# Cache
CACHE_DRIVER=file
SESSION_DRIVER=file

# Backup Configuration
BACKUP_BASE_PATH=/mnt/backup-mikrotik
BACKUP_RETENTION_DAYS=30
```

### Go API Environment

Configure in systemd service file `/etc/systemd/system/mikrodash-api.service`:

```ini
Environment=PORT=8081
Environment=DB_DSN=postgres://mikro:password@localhost/mikrodash
Environment=PY_BACKUP_PATH=/opt/mikrodash/scripts/backup_mikrotikv2.py
Environment=PY_VENV_PATH=/opt/mikrodash/scripts/venv
Environment=BACKUP_BASE_PATH=/mnt/backup-mikrotik
```

## Database Configuration

### PostgreSQL Optimization

Edit `/var/lib/pgsql/data/postgresql.conf` (AlmaLinux) or `/etc/postgresql/13/main/postgresql.conf` (Ubuntu):

```sql
# Memory settings
shared_buffers = 256MB
effective_cache_size = 1GB
work_mem = 4MB
maintenance_work_mem = 64MB

# Checkpoint settings
checkpoint_completion_target = 0.9
wal_buffers = 16MB

# Connection settings
max_connections = 100

# Logging
log_min_duration_statement = 1000
log_statement = 'mod'
log_line_prefix = '%t [%p]: [%l-1] user=%u,db=%d,app=%a,client=%h '
```

### Database Maintenance

Create maintenance script `/opt/mikrodash/scripts/db_maintenance.sh`:

```bash
#!/bin/bash

# Database maintenance script
DB_NAME="mikrodash"
DB_USER="mikro"

# Vacuum and analyze
sudo -u postgres psql -d $DB_NAME -c "VACUUM ANALYZE;"

# Reindex
sudo -u postgres psql -d $DB_NAME -c "REINDEX DATABASE $DB_NAME;"

# Clean old backup history (older than 90 days)
sudo -u postgres psql -d $DB_NAME -c "DELETE FROM backup_histories WHERE created_at < NOW() - INTERVAL '90 days';"

echo "Database maintenance completed at $(date)"
```

Add to cron:

```bash
# Weekly database maintenance
0 2 * * 0 /opt/mikrodash/scripts/db_maintenance.sh >> /var/log/mikrodash-maintenance.log 2>&1
```

## Storage Configuration

### NFS Mount Configuration

For production NFS storage, edit `/etc/fstab`:

```
your-nfs-server.domain.com:/backup/mikrotik /mnt/backup-mikrotik nfs defaults,_netdev,rsize=8192,wsize=8192,timeo=14,intr 0 0
```

### Local Storage Configuration

For local storage with automatic cleanup:

```bash
# Create storage structure
mkdir -p /opt/mikrodash-storage/{backup,temp,logs}
chown -R mikrodash:nginx /opt/mikrodash-storage

# Mount additional disk (if available)
echo "/dev/sdb1 /opt/mikrodash-storage ext4 defaults 0 2" >> /etc/fstab
```

### Storage Cleanup Script

Create `/opt/mikrodash/scripts/storage_cleanup.sh`:

```bash
#!/bin/bash

BACKUP_BASE="/mnt/backup-mikrotik"
RETENTION_DAYS=30

# Remove backups older than retention period
find $BACKUP_BASE -type f -name "*.backup" -mtime +$RETENTION_DAYS -delete
find $BACKUP_BASE -type f -name "*.rsc" -mtime +$RETENTION_DAYS -delete

# Remove empty directories
find $BACKUP_BASE -type d -empty -delete

# Clean temporary files
find /tmp -name "mikrotik_*" -type f -mtime +1 -delete

echo "Storage cleanup completed at $(date)"
```

## Security Configuration

### Generate Encryption Key

```bash
# Generate a secure 32-byte encryption key
openssl rand -base64 32
```

### Database Security

```sql
-- Create read-only user for monitoring
CREATE USER mikro_readonly WITH ENCRYPTED PASSWORD 'readonly_password';
GRANT CONNECT ON DATABASE mikrodash TO mikro_readonly;
GRANT USAGE ON SCHEMA public TO mikro_readonly;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO mikro_readonly;
```

### File Permissions

```bash
# Secure configuration files
chmod 640 /opt/mikrodash/frontend/.env
chown mikrodash:nginx /opt/mikrodash/frontend/.env

# Secure scripts
chmod 750 /opt/mikrodash/scripts/*.py
chown mikrodash:mikrodash /opt/mikrodash/scripts/*.py
```

### Firewall Rules

#### Ubuntu (UFW)

```bash
# Allow only necessary ports
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp  # SSH
ufw allow 80/tcp  # HTTP
ufw allow 443/tcp # HTTPS
ufw allow from 192.168.1.0/24 to any port 8081 # API (local network only)
ufw enable
```

#### AlmaLinux (firewalld)

```bash
# Create custom zone for MikroDash
firewall-cmd --permanent --new-zone=mikrodash
firewall-cmd --permanent --zone=mikrodash --add-service=http
firewall-cmd --permanent --zone=mikrodash --add-service=https
firewall-cmd --permanent --zone=mikrodash --add-port=8081/tcp
firewall-cmd --permanent --zone=mikrodash --add-source=192.168.1.0/24
firewall-cmd --reload
```

## Performance Tuning

### PHP-FPM Optimization

Edit pool configuration:

#### Ubuntu: `/etc/php/8.1/fpm/pool.d/www.conf`
#### AlmaLinux: `/etc/php-fpm.d/www.conf`

```ini
[www]
user = nginx
group = nginx
listen = /run/php-fpm/www.sock
listen.owner = nginx
listen.group = nginx

pm = dynamic
pm.max_children = 50
pm.start_servers = 10
pm.min_spare_servers = 5
pm.max_spare_servers = 15
pm.process_idle_timeout = 10s
pm.max_requests = 500

php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 300
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 10M
```

### Nginx Optimization

Edit `/etc/nginx/nginx.conf`:

```nginx
worker_processes auto;
worker_rlimit_nofile 65535;

events {
    worker_connections 1024;
    use epoll;
    multi_accept on;
}

http {
    # Basic settings
    sendfile on;
    tcp_nopush on;
    tcp_nodelay on;
    keepalive_timeout 30;
    types_hash_max_size 2048;
    client_max_body_size 10M;
    
    # Gzip compression
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_comp_level 6;
    gzip_types
        text/plain
        text/css
        text/xml
        text/javascript
        application/javascript
        application/xml+rss
        application/json;
    
    # Rate limiting
    limit_req_zone $binary_remote_addr zone=api:10m rate=10r/s;
    limit_req_zone $binary_remote_addr zone=login:10m rate=1r/s;
    
    include /etc/nginx/conf.d/*.conf;
    include /etc/nginx/sites-enabled/*;
}
```

### Laravel Optimization

```bash
# Optimize Laravel
cd /opt/mikrodash/frontend

# Cache configuration
php artisan config:cache

# Cache routes
php artisan route:cache

# Cache views
php artisan view:cache

# Install OPcache
echo "opcache.enable=1" >> /etc/php/8.1/fpm/conf.d/99-opcache.ini
echo "opcache.memory_consumption=128" >> /etc/php/8.1/fpm/conf.d/99-opcache.ini
echo "opcache.max_accelerated_files=4000" >> /etc/php/8.1/fpm/conf.d/99-opcache.ini
```

## SSL/TLS Setup

### Using Let's Encrypt (Certbot)

#### Ubuntu

```bash
apt-get install -y certbot python3-certbot-nginx
certbot --nginx -d your-domain.com
```

#### AlmaLinux

```bash
dnf install -y certbot python3-certbot-nginx
certbot --nginx -d your-domain.com
```

### Manual SSL Certificate

Update Nginx configuration:

```nginx
server {
    listen 443 ssl http2;
    server_name your-domain.com;
    
    ssl_certificate /path/to/your/certificate.crt;
    ssl_certificate_key /path/to/your/private.key;
    
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES256-GCM-SHA512:DHE-RSA-AES256-GCM-SHA512:ECDHE-RSA-AES256-GCM-SHA384:DHE-RSA-AES256-GCM-SHA384;
    ssl_prefer_server_ciphers off;
    ssl_dhparam /etc/nginx/dhparam.pem;
    
    # Security headers
    add_header Strict-Transport-Security "max-age=63072000" always;
    add_header X-Content-Type-Options nosniff;
    add_header X-Frame-Options DENY;
    add_header X-XSS-Protection "1; mode=block";
    
    root /opt/mikrodash/frontend/public;
    index index.php;
    
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    
    location ~ \.php$ {
        fastcgi_pass unix:/run/php-fpm/www.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}

# Redirect HTTP to HTTPS
server {
    listen 80;
    server_name your-domain.com;
    return 301 https://$server_name$request_uri;
}
```

## Backup Retention

### Configure Retention Policies

Edit `/opt/mikrodash/frontend/config/app.php`:

```php
'backup' => [
    'retention_days' => env('BACKUP_RETENTION_DAYS', 30),
    'max_backups_per_router' => env('MAX_BACKUPS_PER_ROUTER', 100),
    'cleanup_enabled' => env('BACKUP_CLEANUP_ENABLED', true),
],
```

### Cleanup Script

Create advanced cleanup script `/opt/mikrodash/scripts/advanced_cleanup.sh`:

```bash
#!/bin/bash

BACKUP_BASE="/mnt/backup-mikrotik"
RETENTION_DAYS=30
MAX_BACKUPS_PER_ROUTER=100

# Function to clean old backups
cleanup_old_backups() {
    local router_dir=$1
    local backup_count=$(find "$router_dir" -name "*.backup" | wc -l)
    
    if [ $backup_count -gt $MAX_BACKUPS_PER_ROUTER ]; then
        # Keep only the latest MAX_BACKUPS_PER_ROUTER files
        find "$router_dir" -name "*.backup" -type f -printf '%T@ %p\n' | \
        sort -n | head -n -$MAX_BACKUPS_PER_ROUTER | cut -d' ' -f2- | \
        xargs rm -f
    fi
    
    # Remove backups older than retention period
    find "$router_dir" -name "*.backup" -type f -mtime +$RETENTION_DAYS -delete
    find "$router_dir" -name "*.rsc" -type f -mtime +$RETENTION_DAYS -delete
}

# Process each router directory
for router_dir in "$BACKUP_BASE"/*; do
    if [ -d "$router_dir" ]; then
        cleanup_old_backups "$router_dir"
    fi
done

# Remove empty directories
find "$BACKUP_BASE" -type d -empty -delete

echo "Advanced cleanup completed at $(date)"
```

## Monitoring and Logging

### Log Rotation

Create `/etc/logrotate.d/mikrodash`:

```
/var/log/mikrodash*.log {
    daily
    missingok
    rotate 14
    compress
    delaycompress
    notifempty
    create 644 mikrodash nginx
    postrotate
        systemctl reload nginx > /dev/null 2>&1 || true
    endscript
}
```

### Monitoring Script

Create `/opt/mikrodash/scripts/monitor.sh`:

```bash
#!/bin/bash

# Check services
check_service() {
    local service=$1
    if ! systemctl is-active --quiet $service; then
        echo "ERROR: $service is not running"
        systemctl restart $service
    else
        echo "OK: $service is running"
    fi
}

# Check disk space
check_disk() {
    local usage=$(df /mnt/backup-mikrotik | awk 'NR==2 {print $5}' | sed 's/%//')
    if [ $usage -gt 90 ]; then
        echo "WARNING: Backup storage is ${usage}% full"
    else
        echo "OK: Backup storage usage: ${usage}%"
    fi
}

# Check database connection
check_database() {
    if sudo -u postgres psql -d mikrodash -c "SELECT 1;" > /dev/null 2>&1; then
        echo "OK: Database connection successful"
    else
        echo "ERROR: Database connection failed"
    fi
}

# Main monitoring
echo "=== MikroDash System Monitor - $(date) ==="
check_service mikrodash-api
check_service mikrodash-queue
check_service nginx
check_service postgresql
check_disk
check_database
echo "=== End Monitor ==="
```

Add to cron:

```bash
# System monitoring every 5 minutes
*/5 * * * * /opt/mikrodash/scripts/monitor.sh >> /var/log/mikrodash-monitor.log 2>&1
```

### Health Check Endpoint

The Go API includes a health check endpoint at `/health`. Configure monitoring:

```bash
# Check API health
curl -f http://localhost:8081/health || echo "API health check failed"
```

## Troubleshooting

### Common Issues

1. **Permission Errors**: Check file ownership and SELinux contexts
2. **Database Connection**: Verify PostgreSQL authentication settings
3. **Python Script Failures**: Check virtual environment and dependencies
4. **Backup Failures**: Verify FTP service and network connectivity

### Debug Mode

To enable debug mode temporarily:

```bash
cd /opt/mikrodash/frontend
php artisan config:clear
# Edit .env: APP_DEBUG=true
php artisan config:cache
```

Remember to disable debug mode in production.

## Next Steps

- [SSL Setup Guide](ssl-setup.md)
- [Backup Configuration](backup-setup.md)
- [API Documentation](api-docs.md)