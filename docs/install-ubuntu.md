# MikroDash Installation Guide - Ubuntu Server

This guide walks you through installing MikroDash on Ubuntu Server 20.04+ or 22.04+.

## Prerequisites

- Ubuntu Server 20.04+ or 22.04+
- Root or sudo access
- Internet connection
- At least 2GB RAM and 10GB disk space

## Step 1: System Update

```bash
sudo apt update && sudo apt upgrade -y
```

## Step 2: Install Required Packages

```bash
# Install basic dependencies
sudo apt install -y curl wget git unzip software-properties-common apt-transport-https ca-certificates

# Add PHP repository
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update

# Install PHP 8.1
sudo apt install -y php8.1 php8.1-fpm php8.1-cli php8.1-common php8.1-mysql php8.1-xml php8.1-zip php8.1-gd php8.1-mbstring php8.1-curl php8.1-intl php8.1-bcmath php8.1-pgsql php8.1-redis

# Install PostgreSQL
sudo apt install -y postgresql postgresql-contrib

# Install Python 3
sudo apt install -y python3 python3-pip python3-venv

# Install Node.js
curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
sudo apt install -y nodejs

# Install Go
wget https://go.dev/dl/go1.21.0.linux-amd64.tar.gz
sudo tar -C /usr/local -xzf go1.21.0.linux-amd64.tar.gz
echo 'export PATH=$PATH:/usr/local/go/bin' | sudo tee -a /etc/profile
source /etc/profile

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install Nginx
sudo apt install -y nginx
```

## Step 3: Configure PostgreSQL

```bash
# Switch to postgres user
sudo -u postgres psql

# Create database and user
CREATE DATABASE mikrodash;
CREATE USER mikro WITH ENCRYPTED PASSWORD 'your_secure_password';
GRANT ALL PRIVILEGES ON DATABASE mikrodash TO mikro;
GRANT ALL ON SCHEMA public TO mikro;
\q

# Enable PostgreSQL
sudo systemctl enable postgresql
sudo systemctl start postgresql
```

## Step 4: Create Application User

```bash
# Create mikrodash user
sudo useradd -m -s /bin/bash mikrodash
sudo usermod -aG www-data mikrodash

# Create application directory
sudo mkdir -p /opt/mikrodash
sudo chown mikrodash:mikrodash /opt/mikrodash
```

## Step 5: Clone and Setup Application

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

## Step 6: Setup Go Backend

```bash
cd /opt/mikrodash/backend

# Build Go application
go mod tidy
go build -o mikrodash-api cmd/api/main.go

# Make executable
chmod +x mikrodash-api
```

## Step 7: Setup Python Scripts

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

## Step 8: Setup NFS/Storage Mount

```bash
# Create backup directory
sudo mkdir -p /mnt/backup-mikrotik
sudo chown mikrodash:www-data /mnt/backup-mikrotik
sudo chmod 775 /mnt/backup-mikrotik

# For NFS mount (replace with your NFS server details)
echo "your-nfs-server:/path/to/backup /mnt/backup-mikrotik nfs defaults 0 0" | sudo tee -a /etc/fstab
sudo mount -a
```

## Step 9: Configure Nginx

Create Nginx configuration:

```bash
sudo nano /etc/nginx/sites-available/mikrodash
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
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable site:

```bash
sudo ln -s /etc/nginx/sites-available/mikrodash /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

## Step 10: Setup Systemd Services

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
User=www-data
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
sudo systemctl enable mikrodash-api mikrodash-queue nginx php8.1-fpm postgresql
sudo systemctl start mikrodash-api mikrodash-queue
```

## Step 11: Setup Cron Jobs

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

## Step 12: Set Permissions

```bash
# Set proper permissions
sudo chown -R mikrodash:www-data /opt/mikrodash
sudo chmod -R 755 /opt/mikrodash
sudo chmod -R 775 /opt/mikrodash/frontend/storage
sudo chmod -R 775 /opt/mikrodash/frontend/bootstrap/cache
```

## Step 13: Configure Firewall

```bash
# Allow HTTP, HTTPS, SSH
sudo ufw allow 22
sudo ufw allow 80
sudo ufw allow 443
sudo ufw --force enable
```

## Step 14: Final Verification

```bash
# Check services status
sudo systemctl status mikrodash-api
sudo systemctl status mikrodash-queue
sudo systemctl status nginx
sudo systemctl status postgresql

# Check logs
sudo journalctl -u mikrodash-api -f
```

## Step 15: Access Application

1. Open web browser
2. Navigate to `http://your-server-ip`
3. Login with the admin credentials you created
4. Configure storage backup in the admin panel
5. Add your first router

## Troubleshooting

### Service Issues:

```bash
# Check service logs
sudo journalctl -u mikrodash-api
sudo journalctl -u mikrodash-queue

# Restart services
sudo systemctl restart mikrodash-api
sudo systemctl restart mikrodash-queue
```

### Permission Issues:

```bash
# Fix Laravel permissions
sudo chown -R mikrodash:www-data /opt/mikrodash/frontend
sudo chmod -R 755 /opt/mikrodash/frontend
sudo chmod -R 775 /opt/mikrodash/frontend/storage
sudo chmod -R 775 /opt/mikrodash/frontend/bootstrap/cache
```

### Database Issues:

```bash
# Reset migrations (caution: this will delete data)
cd /opt/mikrodash/frontend
php artisan migrate:fresh --force
php artisan db:seed --force
```

## Security Hardening

1. **Change default passwords**
2. **Setup SSL/TLS certificates**
3. **Configure fail2ban**
4. **Regular security updates**
5. **Backup database regularly**

## Maintenance

### Regular Updates:

```bash
cd /opt/mikrodash
git pull
cd frontend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
npm run build
sudo systemctl restart mikrodash-api mikrodash-queue
```

### Backup Database:

```bash
pg_dump -U mikro -h localhost mikrodash > mikrodash_backup_$(date +%Y%m%d).sql
```

## Next Steps

- [Configuration Guide](configuration.md)
- [Backup Setup](backup-setup.md)
- [Monitoring Setup](monitoring.md)