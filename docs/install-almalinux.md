# MikroDash Installation Guide - AlmaLinux

This guide walks you through installing MikroDash on AlmaLinux 8+ or Rocky Linux 8+.

## Prerequisites

- AlmaLinux 8+ or Rocky Linux 8+
- Root or sudo access
- Internet connection
- At least 2GB RAM and 10GB disk space

## Step 1: System Update

```bash
sudo dnf update -y
```

## Step 2: Install EPEL and Remi Repositories

```bash
# Install EPEL
sudo dnf install -y epel-release

# Install Remi repository for PHP
sudo dnf install -y https://rpms.remirepo.net/enterprise/remi-release-8.rpm

# Enable PowerTools (AlmaLinux) or CRB (Rocky Linux)
sudo dnf config-manager --enable powertools || sudo dnf config-manager --enable crb
```

## Step 3: Install Required Packages

```bash
# Install basic dependencies
sudo dnf install -y curl wget git unzip

# Enable PHP 8.1 from Remi
sudo dnf module enable php:remi-8.1 -y

# Install PHP 8.1 and extensions
sudo dnf install -y php php-fpm php-cli php-common php-pgsql php-xml php-zip php-gd php-mbstring php-curl php-intl php-bcmath php-redis php-opcache

# Install PostgreSQL 13
sudo dnf module enable postgresql:13 -y
sudo dnf install -y postgresql-server postgresql-contrib

# Install Python 3
sudo dnf install -y python3 python3-pip python3-virtualenv

# Install Node.js
curl -fsSL https://rpm.nodesource.com/setup_18.x | sudo bash -
sudo dnf install -y nodejs

# Install Go
cd /tmp
wget https://go.dev/dl/go1.21.0.linux-amd64.tar.gz
sudo tar -C /usr/local -xzf go1.21.0.linux-amd64.tar.gz
echo 'export PATH=$PATH:/usr/local/go/bin' | sudo tee -a /etc/profile
source /etc/profile

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install Nginx
sudo dnf install -y nginx
```

## Step 4: Configure PostgreSQL

```bash
# Initialize PostgreSQL
sudo postgresql-setup --initdb

# Enable and start PostgreSQL
sudo systemctl enable postgresql
sudo systemctl start postgresql

# Configure PostgreSQL
sudo -u postgres psql

# Create database and user
CREATE DATABASE mikrodash;
CREATE USER mikro WITH ENCRYPTED PASSWORD 'your_secure_password';
GRANT ALL PRIVILEGES ON DATABASE mikrodash TO mikro;
GRANT ALL ON SCHEMA public TO mikro;
\q
```

### Configure PostgreSQL Authentication:

```bash
sudo nano /var/lib/pgsql/data/pg_hba.conf
```

Change the local connections to use md5:

```
# "local" is for Unix domain socket connections only
local   all             all                                     md5
# IPv4 local connections:
host    all             all             127.0.0.1/32            md5
```

Restart PostgreSQL:

```bash
sudo systemctl restart postgresql
```

## Step 5: Configure SELinux

```bash
# Install SELinux utilities
sudo dnf install -y policycoreutils-python-utils

# Set SELinux contexts
sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_execmem 1
sudo semanage fcontext -a -t httpd_exec_t "/opt/mikrodash/frontend/storage(/.*)?"
sudo semanage fcontext -a -t httpd_exec_t "/opt/mikrodash/frontend/bootstrap/cache(/.*)?"
```

## Step 6: Configure Firewall

```bash
# Allow HTTP, HTTPS
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https
sudo firewall-cmd --permanent --add-port=8081/tcp
sudo firewall-cmd --reload
```

## Step 7: Create Application User

```bash
# Create mikrodash user
sudo useradd -m -s /bin/bash mikrodash
sudo usermod -aG nginx mikrodash

# Create application directory
sudo mkdir -p /opt/mikrodash
sudo chown mikrodash:mikrodash /opt/mikrodash
```

## Step 8: Clone and Setup Application

```bash
# Switch to mikrodash user
sudo -u mikrodash bash

# Clone repository
cd /opt
git clone https://github.com/your-org/mikrodash.git
cd mikrodash

# Setup frontend (Laravel)
cd frontend
composer install --no-dev --optimize-autoloader
cp .env.example .env

# Edit .env file
nano .env
```

### Configure .env file:

```env
APP_NAME="MikroDash"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=http://your-server-ip

LOG_CHANNEL=stack
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=error

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=mikrodash
DB_USERNAME=mikro
DB_PASSWORD=your_secure_password

# Encryption key for router passwords
APP_ENC_KEY_BASE64=your_base64_encoded_32_byte_key

# Go API configuration
GO_API_BASE=http://127.0.0.1:8081/api/v1
```

### Generate application key:

```bash
php artisan key:generate
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Run migrations
php artisan migrate --force

# Create admin user
php artisan make:filament-user
```

### Build assets:

```bash
npm install
npm run build
```

## Step 9: Setup Go Backend

```bash
cd /opt/mikrodash/backend

# Build Go application
go mod tidy
go build -o mikrodash-api cmd/api/main.go

# Make executable
chmod +x mikrodash-api
```

## Step 10: Setup Python Scripts

```bash
cd /opt/mikrodash/scripts

# Create virtual environment
python3 -m venv venv
source venv/bin/activate

# Install dependencies
pip install routeros-api pycryptodome requests

# Set permissions
chmod +x *.py
```

## Step 11: Setup NFS/Storage Mount

```bash
# Install NFS utilities
sudo dnf install -y nfs-utils

# Create backup directory
sudo mkdir -p /mnt/backup-mikrotik
sudo chown mikrodash:nginx /mnt/backup-mikrotik
sudo chmod 775 /mnt/backup-mikrotik

# For NFS mount (replace with your NFS server details)
echo "your-nfs-server:/path/to/backup /mnt/backup-mikrotik nfs defaults 0 0" | sudo tee -a /etc/fstab
sudo mount -a
```

## Step 12: Configure PHP-FPM

```bash
# Edit PHP-FPM pool configuration
sudo nano /etc/php-fpm.d/www.conf
```

Update the following settings:

```ini
user = nginx
group = nginx
listen = /run/php-fpm/www.sock
listen.owner = nginx
listen.group = nginx
pm = dynamic
pm.max_children = 50
pm.start_servers = 5
pm.min_spare_servers = 5
pm.max_spare_servers = 35
```

Enable and start PHP-FPM:

```bash
sudo systemctl enable php-fpm
sudo systemctl start php-fpm
```

## Step 13: Configure Nginx

Create Nginx configuration:

```bash
sudo nano /etc/nginx/conf.d/mikrodash.conf
```

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /opt/mikrodash/frontend/public;
    
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    
    index index.php;
    
    charset utf-8;
    
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }
    
    error_page 404 /index.php;
    
    location ~ \.php$ {
        fastcgi_pass unix:/run/php-fpm/www.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Test and start Nginx:

```bash
sudo nginx -t
sudo systemctl enable nginx
sudo systemctl start nginx
```

## Step 14: Setup Systemd Services

### Go API Service:

```bash
sudo nano /etc/systemd/system/mikrodash-api.service
```

```ini
[Unit]
Description=MikroDash Go API
After=network.target

[Service]
Type=simple
User=mikrodash
WorkingDirectory=/opt/mikrodash/backend
ExecStart=/opt/mikrodash/backend/mikrodash-api
Restart=always
RestartSec=10
Environment=PORT=8081
Environment=DB_DSN=postgres://mikro:your_secure_password@localhost/mikrodash
Environment=PY_BACKUP_PATH=/opt/mikrodash/scripts/backup_mikrotikv2.py

[Install]
WantedBy=multi-user.target
```

### Laravel Queue Service:

```bash
sudo nano /etc/systemd/system/mikrodash-queue.service
```

```ini
[Unit]
Description=MikroDash Queue Worker
After=network.target

[Service]
Type=simple
User=nginx
WorkingDirectory=/opt/mikrodash/frontend
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=10

[Install]
WantedBy=multi-user.target
```

Enable services:

```bash
sudo systemctl daemon-reload
sudo systemctl enable mikrodash-api mikrodash-queue
sudo systemctl start mikrodash-api mikrodash-queue
```

## Step 15: Setup Cron Jobs

```bash
sudo -u mikrodash crontab -e
```

Add:

```cron
# MikroDash scheduled tasks
* * * * * cd /opt/mikrodash/frontend && php artisan schedule:run >> /dev/null 2>&1

# Backup schedules (every 5 minutes check for pending)
*/5 * * * * cd /opt/mikrodash/frontend && php artisan backup:run-pending >> /var/log/mikrodash-backup.log 2>&1
```

## Step 16: Set Permissions

```bash
# Set proper permissions
sudo chown -R mikrodash:nginx /opt/mikrodash
sudo chmod -R 755 /opt/mikrodash
sudo chmod -R 775 /opt/mikrodash/frontend/storage
sudo chmod -R 775 /opt/mikrodash/frontend/bootstrap/cache

# Apply SELinux contexts
sudo restorecon -R /opt/mikrodash
```

## Step 17: Final Verification

```bash
# Check services status
sudo systemctl status mikrodash-api
sudo systemctl status mikrodash-queue
sudo systemctl status nginx
sudo systemctl status postgresql
sudo systemctl status php-fpm

# Check logs
sudo journalctl -u mikrodash-api -f
```

## Step 18: Access Application

1. Open web browser
2. Navigate to `http://your-server-ip`
3. Login with the admin credentials you created
4. Configure storage backup in the admin panel
5. Add your first router

## AlmaLinux Specific Troubleshooting

### SELinux Issues:

```bash
# Check SELinux denials
sudo ausearch -m avc -ts recent

# Allow specific permissions if needed
sudo setsebool -P httpd_can_network_connect_db 1
sudo setsebool -P httpd_unified 1
```

### Firewall Issues:

```bash
# Check firewall status
sudo firewall-cmd --list-all

# Add custom ports if needed
sudo firewall-cmd --permanent --add-port=8081/tcp
sudo firewall-cmd --reload
```

### Service Issues:

```bash
# Check service logs
sudo journalctl -u mikrodash-api --no-pager
sudo journalctl -u nginx --no-pager
```

## Security Hardening

1. **Configure fail2ban**:

```bash
sudo dnf install -y fail2ban
sudo systemctl enable fail2ban
sudo systemctl start fail2ban
```

2. **Regular updates**:

```bash
sudo dnf update -y
```

3. **Configure SSL/TLS** (recommended for production)

## Maintenance

Same as Ubuntu guide - see [Ubuntu Installation](install-ubuntu.md#maintenance) for maintenance procedures.

## Next Steps

- [Configuration Guide](configuration.md)
- [Backup Setup](backup-setup.md)
- [SSL Configuration](ssl-setup.md)