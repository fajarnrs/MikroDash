#!/bin/bash

# MikroDash Automated Installation Script
# Supports Ubuntu 20.04+, AlmaLinux 8+, Rocky Linux 8+

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

print_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Function to detect OS
detect_os() {
    if [ -f /etc/os-release ]; then
        . /etc/os-release
        OS=$ID
        VERSION=$VERSION_ID
    else
        print_error "Cannot detect OS"
        exit 1
    fi
}

# Function to check if running as root
check_root() {
    if [ "$EUID" -ne 0 ]; then
        print_error "This script must be run as root"
        exit 1
    fi
}

# Function to install dependencies for Ubuntu
install_ubuntu_deps() {
    print_status "Installing dependencies for Ubuntu..."
    
    apt-get update
    apt-get install -y curl wget git unzip software-properties-common gnupg2
    
    # Add PHP repository
    add-apt-repository -y ppa:ondrej/php
    
    # Add PostgreSQL repository
    wget --quiet -O - https://www.postgresql.org/media/keys/ACCC4CF8.asc | apt-key add -
    echo "deb http://apt.postgresql.org/pub/repos/apt/ $(lsb_release -cs)-pgdg main" > /etc/apt/sources.list.d/pgdg.list
    
    # Add Node.js repository
    curl -fsSL https://deb.nodesource.com/setup_18.x | bash -
    
    apt-get update
    
    # Install packages
    apt-get install -y \
        php8.1 php8.1-fpm php8.1-cli php8.1-common php8.1-pgsql php8.1-xml \
        php8.1-zip php8.1-gd php8.1-mbstring php8.1-curl php8.1-intl \
        php8.1-bcmath php8.1-redis php8.1-opcache \
        postgresql-13 postgresql-contrib \
        python3 python3-pip python3-venv \
        nodejs \
        nginx \
        nfs-common
    
    # Install Go
    cd /tmp
    wget https://go.dev/dl/go1.21.0.linux-amd64.tar.gz
    tar -C /usr/local -xzf go1.21.0.linux-amd64.tar.gz
    echo 'export PATH=$PATH:/usr/local/go/bin' >> /etc/profile
    
    # Install Composer
    curl -sS https://getcomposer.org/installer | php
    mv composer.phar /usr/local/bin/composer
    chmod +x /usr/local/bin/composer
}

# Function to install dependencies for AlmaLinux/Rocky
install_almalinux_deps() {
    print_status "Installing dependencies for AlmaLinux/Rocky Linux..."
    
    dnf update -y
    dnf install -y epel-release
    dnf install -y https://rpms.remirepo.net/enterprise/remi-release-8.rpm
    
    # Enable PowerTools/CRB
    dnf config-manager --enable powertools || dnf config-manager --enable crb
    
    # Install basic dependencies
    dnf install -y curl wget git unzip policycoreutils-python-utils
    
    # Enable PHP 8.1
    dnf module enable php:remi-8.1 -y
    
    # Install PHP and extensions
    dnf install -y \
        php php-fpm php-cli php-common php-pgsql php-xml php-zip \
        php-gd php-mbstring php-curl php-intl php-bcmath php-redis php-opcache
    
    # Install PostgreSQL
    dnf module enable postgresql:13 -y
    dnf install -y postgresql-server postgresql-contrib
    
    # Install Python
    dnf install -y python3 python3-pip python3-virtualenv
    
    # Install Node.js
    curl -fsSL https://rpm.nodesource.com/setup_18.x | bash -
    dnf install -y nodejs
    
    # Install Go
    cd /tmp
    wget https://go.dev/dl/go1.21.0.linux-amd64.tar.gz
    tar -C /usr/local -xzf go1.21.0.linux-amd64.tar.gz
    echo 'export PATH=$PATH:/usr/local/go/bin' >> /etc/profile
    
    # Install Composer
    curl -sS https://getcomposer.org/installer | php
    mv composer.phar /usr/local/bin/composer
    chmod +x /usr/local/bin/composer
    
    # Install Nginx
    dnf install -y nginx nfs-utils
}

# Function to setup PostgreSQL
setup_postgresql() {
    print_status "Setting up PostgreSQL..."
    
    if [ "$OS" = "ubuntu" ]; then
        systemctl enable postgresql
        systemctl start postgresql
    else
        postgresql-setup --initdb
        systemctl enable postgresql
        systemctl start postgresql
        
        # Configure pg_hba.conf for AlmaLinux
        sed -i 's/local   all             all                                     peer/local   all             all                                     md5/' /var/lib/pgsql/data/pg_hba.conf
        sed -i 's/host    all             all             127.0.0.1\/32            ident/host    all             all             127.0.0.1\/32            md5/' /var/lib/pgsql/data/pg_hba.conf
        systemctl restart postgresql
    fi
}

# Function to create database and user
setup_database() {
    print_status "Setting up database..."
    
    read -p "Enter database password for 'mikro' user: " -s DB_PASSWORD
    echo
    
    sudo -u postgres psql << EOF
CREATE DATABASE mikrodash;
CREATE USER mikro WITH ENCRYPTED PASSWORD '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON DATABASE mikrodash TO mikro;
GRANT ALL ON SCHEMA public TO mikro;
\q
EOF
    
    print_success "Database created successfully"
    echo "$DB_PASSWORD" > /tmp/db_password.txt
}

# Function to create application user
create_app_user() {
    print_status "Creating application user..."
    
    useradd -m -s /bin/bash mikrodash || true
    if [ "$OS" = "ubuntu" ]; then
        usermod -aG www-data mikrodash
    else
        usermod -aG nginx mikrodash
    fi
    
    mkdir -p /opt/mikrodash
    chown mikrodash:mikrodash /opt/mikrodash
}

# Function to configure firewall
configure_firewall() {
    print_status "Configuring firewall..."
    
    if [ "$OS" = "ubuntu" ]; then
        ufw allow 80/tcp
        ufw allow 443/tcp
        ufw allow 8081/tcp
        ufw --force enable
    else
        firewall-cmd --permanent --add-service=http
        firewall-cmd --permanent --add-service=https
        firewall-cmd --permanent --add-port=8081/tcp
        firewall-cmd --reload
        
        # Configure SELinux
        setsebool -P httpd_can_network_connect 1
        setsebool -P httpd_execmem 1
        setsebool -P httpd_can_network_connect_db 1
        setsebool -P httpd_unified 1
    fi
}

# Function to setup application
setup_application() {
    print_status "Setting up application..."
    
    # Get source (assuming it's been uploaded)
    if [ ! -d "/opt/mikrodash/frontend" ]; then
        print_error "Application source not found in /opt/mikrodash"
        print_error "Please upload the application files first"
        exit 1
    fi
    
    cd /opt/mikrodash/frontend
    
    # Install composer dependencies
    sudo -u mikrodash composer install --no-dev --optimize-autoloader
    
    # Setup .env file
    if [ ! -f .env ]; then
        sudo -u mikrodash cp .env.example .env
        
        DB_PASSWORD=$(cat /tmp/db_password.txt)
        
        # Generate encryption key
        ENC_KEY=$(openssl rand -base64 32)
        
        # Update .env file
        sudo -u mikrodash sed -i "s/DB_PASSWORD=.*/DB_PASSWORD=$DB_PASSWORD/" .env
        sudo -u mikrodash sed -i "s/APP_ENV=.*/APP_ENV=production/" .env
        sudo -u mikrodash sed -i "s/APP_DEBUG=.*/APP_DEBUG=false/" .env
        sudo -u mikrodash sed -i "s/APP_ENC_KEY_BASE64=.*/APP_ENC_KEY_BASE64=$ENC_KEY/" .env
        
        # Generate Laravel key
        sudo -u mikrodash php artisan key:generate
    fi
    
    # Run migrations
    sudo -u mikrodash php artisan migrate --force
    
    # Cache config
    sudo -u mikrodash php artisan config:cache
    sudo -u mikrodash php artisan route:cache
    sudo -u mikrodash php artisan view:cache
    
    # Install NPM dependencies and build
    sudo -u mikrodash npm install
    sudo -u mikrodash npm run build
    
    print_success "Frontend setup completed"
}

# Function to setup Go backend
setup_backend() {
    print_status "Setting up Go backend..."
    
    cd /opt/mikrodash/backend
    
    # Source Go environment
    export PATH=$PATH:/usr/local/go/bin
    
    # Build application
    sudo -u mikrodash go mod tidy
    sudo -u mikrodash go build -o mikrodash-api cmd/api/main.go
    chmod +x mikrodash-api
    
    print_success "Backend setup completed"
}

# Function to setup Python scripts
setup_scripts() {
    print_status "Setting up Python scripts..."
    
    cd /opt/mikrodash/scripts
    
    # Create virtual environment
    sudo -u mikrodash python3 -m venv venv
    sudo -u mikrodash /opt/mikrodash/scripts/venv/bin/pip install routeros-api pycryptodome requests
    
    chmod +x *.py
    
    print_success "Scripts setup completed"
}

# Function to configure web server
configure_webserver() {
    print_status "Configuring web server..."
    
    if [ "$OS" = "ubuntu" ]; then
        # Configure PHP-FPM for Ubuntu
        sed -i 's/user = www-data/user = www-data/' /etc/php/8.1/fpm/pool.d/www.conf
        sed -i 's/group = www-data/group = www-data/' /etc/php/8.1/fpm/pool.d/www.conf
        sed -i 's/listen = \/run\/php\/php8.1-fpm.sock/listen = \/run\/php\/php8.1-fpm.sock/' /etc/php/8.1/fpm/pool.d/www.conf
        
        systemctl enable php8.1-fpm
        systemctl start php8.1-fpm
        
        # Nginx config for Ubuntu
        cat > /etc/nginx/sites-available/mikrodash << 'EOF'
server {
    listen 80;
    server_name _;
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
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
        
        ln -sf /etc/nginx/sites-available/mikrodash /etc/nginx/sites-enabled/
        rm -f /etc/nginx/sites-enabled/default
        
    else
        # Configure PHP-FPM for AlmaLinux
        sed -i 's/user = apache/user = nginx/' /etc/php-fpm.d/www.conf
        sed -i 's/group = apache/group = nginx/' /etc/php-fpm.d/www.conf
        sed -i 's/listen = 127.0.0.1:9000/listen = \/run\/php-fpm\/www.sock/' /etc/php-fpm.d/www.conf
        echo "listen.owner = nginx" >> /etc/php-fpm.d/www.conf
        echo "listen.group = nginx" >> /etc/php-fpm.d/www.conf
        
        systemctl enable php-fpm
        systemctl start php-fpm
        
        # Nginx config for AlmaLinux
        cat > /etc/nginx/conf.d/mikrodash.conf << 'EOF'
server {
    listen 80;
    server_name _;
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
EOF
    fi
    
    nginx -t
    systemctl enable nginx
    systemctl start nginx
    
    print_success "Web server configured"
}

# Function to setup systemd services
setup_services() {
    print_status "Setting up systemd services..."
    
    DB_PASSWORD=$(cat /tmp/db_password.txt)
    
    # Go API service
    cat > /etc/systemd/system/mikrodash-api.service << EOF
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
Environment=DB_DSN=postgres://mikro:$DB_PASSWORD@localhost/mikrodash
Environment=PY_BACKUP_PATH=/opt/mikrodash/scripts/backup_mikrotikv2.py

[Install]
WantedBy=multi-user.target
EOF
    
    # Laravel queue service
    if [ "$OS" = "ubuntu" ]; then
        WEB_USER="www-data"
    else
        WEB_USER="nginx"
    fi
    
    cat > /etc/systemd/system/mikrodash-queue.service << EOF
[Unit]
Description=MikroDash Queue Worker
After=network.target

[Service]
Type=simple
User=$WEB_USER
WorkingDirectory=/opt/mikrodash/frontend
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=10

[Install]
WantedBy=multi-user.target
EOF
    
    systemctl daemon-reload
    systemctl enable mikrodash-api mikrodash-queue
    systemctl start mikrodash-api mikrodash-queue
    
    print_success "Services configured and started"
}

# Function to setup cron jobs
setup_cron() {
    print_status "Setting up cron jobs..."
    
    # Add cron jobs for mikrodash user
    sudo -u mikrodash crontab << 'EOF'
# MikroDash scheduled tasks
* * * * * cd /opt/mikrodash/frontend && php artisan schedule:run >> /dev/null 2>&1

# Backup schedules (every 5 minutes check for pending)
*/5 * * * * cd /opt/mikrodash/frontend && php artisan backup:run-pending >> /var/log/mikrodash-backup.log 2>&1
EOF
    
    print_success "Cron jobs configured"
}

# Function to set permissions
set_permissions() {
    print_status "Setting permissions..."
    
    if [ "$OS" = "ubuntu" ]; then
        WEB_GROUP="www-data"
    else
        WEB_GROUP="nginx"
    fi
    
    chown -R mikrodash:$WEB_GROUP /opt/mikrodash
    chmod -R 755 /opt/mikrodash
    chmod -R 775 /opt/mikrodash/frontend/storage
    chmod -R 775 /opt/mikrodash/frontend/bootstrap/cache
    
    if [ "$OS" != "ubuntu" ]; then
        # Apply SELinux contexts
        semanage fcontext -a -t httpd_exec_t "/opt/mikrodash/frontend/storage(/.*)?" 2>/dev/null || true
        semanage fcontext -a -t httpd_exec_t "/opt/mikrodash/frontend/bootstrap/cache(/.*)?" 2>/dev/null || true
        restorecon -R /opt/mikrodash
    fi
    
    print_success "Permissions set"
}

# Function to create admin user
create_admin_user() {
    print_status "Creating admin user..."
    
    echo "Please create an admin user for the application:"
    cd /opt/mikrodash/frontend
    sudo -u mikrodash php artisan make:filament-user
    
    print_success "Admin user created"
}

# Function to cleanup
cleanup() {
    rm -f /tmp/db_password.txt
    rm -f /tmp/go*.tar.gz
}

# Main installation function
main() {
    print_status "Starting MikroDash installation..."
    
    check_root
    detect_os
    
    print_status "Detected OS: $OS $VERSION"
    
    case $OS in
        ubuntu)
            install_ubuntu_deps
            ;;
        almalinux|rocky)
            install_almalinux_deps
            ;;
        *)
            print_error "Unsupported OS: $OS"
            exit 1
            ;;
    esac
    
    setup_postgresql
    setup_database
    create_app_user
    configure_firewall
    
    print_warning "Please ensure you have uploaded the MikroDash source code to /opt/mikrodash/"
    read -p "Press Enter to continue when ready..."
    
    setup_application
    setup_backend
    setup_scripts
    configure_webserver
    setup_services
    setup_cron
    set_permissions
    create_admin_user
    cleanup
    
    print_success "Installation completed!"
    echo
    print_status "Next steps:"
    echo "1. Configure your backup storage in the admin panel"
    echo "2. Add your first router"
    echo "3. Set up SSL certificate (recommended for production)"
    echo
    print_status "Application URLs:"
    echo "- Web Interface: http://$(hostname -I | awk '{print $1}')"
    echo "- Go API: http://$(hostname -I | awk '{print $1}'):8081/api/v1"
    echo
    print_status "Service status:"
    systemctl status mikrodash-api --no-pager -l
    systemctl status mikrodash-queue --no-pager -l
    systemctl status nginx --no-pager -l
}

# Run main function
main "$@"