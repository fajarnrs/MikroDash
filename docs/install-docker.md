# MikroDash Docker Installation Guide

This guide covers deploying MikroDash using Docker and Docker Compose for easy containerized deployment.

## Prerequisites

- Docker Engine 20.10+
- Docker Compose 2.0+
- At least 4GB RAM and 20GB disk space
- Access to target MikroTik routers

## Quick Start

### 1. Clone Repository

```bash
git clone https://github.com/your-org/mikrodash.git
cd mikrodash
```

### 2. Configure Environment

```bash
# Copy environment template
cp .env.example .env

# Edit configuration
nano .env
```

### 3. Generate Encryption Key

```bash
# Generate a secure 32-byte encryption key
echo "APP_ENC_KEY_BASE64=$(openssl rand -base64 32)" >> .env
```

### 4. Set Database Password

```bash
# Set a secure database password
echo "DB_PASSWORD=your_secure_database_password" >> .env
```

### 5. Start Services

```bash
# Start all services
docker-compose up -d

# Check status
docker-compose ps
```

### 6. Initialize Application

```bash
# Run database migrations
docker-compose exec php-fpm php artisan migrate

# Create admin user
docker-compose exec php-fpm php artisan make:filament-user
```

### 7. Access Application

- Web Interface: http://localhost
- Go API: http://localhost:8081/api/v1

## Configuration

### Environment Variables

Create a `.env` file in the project root:

```env
# Database
DB_PASSWORD=your_secure_password

# Encryption
APP_ENC_KEY_BASE64=your_base64_encoded_32_byte_key

# Application URL
APP_URL=http://your-domain.com

# Mail Configuration (optional)
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-server.com
MAIL_PORT=587
MAIL_USERNAME=your-email@domain.com
MAIL_PASSWORD=your-email-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@your-domain.com
MAIL_FROM_NAME="MikroDash"

# Backup Configuration
BACKUP_RETENTION_DAYS=30
MAX_BACKUPS_PER_ROUTER=100
```

### Custom Docker Compose

For production deployment, create `docker-compose.override.yml`:

```yaml
version: '3.8'

services:
  nginx:
    ports:
      - "443:443"
    volumes:
      - ./ssl:/etc/ssl/certs
      - ./deployment/nginx-ssl.conf:/etc/nginx/conf.d/default.conf:ro

  postgres:
    environment:
      POSTGRES_PASSWORD: ${DB_PASSWORD}
    volumes:
      - postgres_data:/var/lib/postgresql/data
      - ./backups/database:/backup

  backup-storage:
    volumes:
      - /mnt/nfs-backup:/backup-storage
```

## Storage Options

### Local Storage

Default configuration uses Docker volumes:

```yaml
volumes:
  backup_storage:
    driver: local
```

### NFS Storage

Mount NFS share for backup storage:

```yaml
services:
  backup-storage:
    volumes:
      - type: volume
        source: nfs_backup
        target: /backup-storage
        volume:
          driver: local
          driver_opts:
            type: nfs
            o: addr=nfs-server.local,nolock,soft,rw
            device: ":/path/to/backup"
```

### SMB/CIFS Storage

Mount SMB share:

```yaml
services:
  backup-storage:
    volumes:
      - type: volume
        source: smb_backup
        target: /backup-storage
        volume:
          driver: local
          driver_opts:
            type: cifs
            o: username=user,password=pass,uid=1000,gid=1000
            device: "//smb-server/backup"
```

## SSL/TLS Configuration

### Using Let's Encrypt

1. **Install Certbot**:

```bash
# On host system
sudo apt-get install certbot

# Generate certificate
sudo certbot certonly --standalone -d your-domain.com

# Copy certificates to project
sudo cp /etc/letsencrypt/live/your-domain.com/fullchain.pem ./ssl/
sudo cp /etc/letsencrypt/live/your-domain.com/privkey.pem ./ssl/
```

2. **Update Nginx Configuration**:

Create `deployment/nginx-ssl.conf`:

```nginx
server {
    listen 80;
    server_name your-domain.com;
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    server_name your-domain.com;
    
    ssl_certificate /etc/ssl/certs/fullchain.pem;
    ssl_certificate_key /etc/ssl/certs/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES256-GCM-SHA512:DHE-RSA-AES256-GCM-SHA512;
    ssl_prefer_server_ciphers off;
    
    # Security headers
    add_header Strict-Transport-Security "max-age=63072000" always;
    add_header X-Content-Type-Options nosniff;
    add_header X-Frame-Options DENY;
    
    root /var/www/html/public;
    index index.php;
    
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    
    location ~ \.php$ {
        fastcgi_pass php-fpm:9000;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## Development Setup

### Local Development

```bash
# Start development environment
docker-compose -f docker-compose.yml -f docker-compose.dev.yml up -d

# Watch for file changes
docker-compose exec php-fpm php artisan serve --host=0.0.0.0
```

Create `docker-compose.dev.yml`:

```yaml
version: '3.8'

services:
  php-fpm:
    environment:
      APP_ENV: local
      APP_DEBUG: true
    volumes:
      - ./frontend:/var/www/html
    
  nginx:
    volumes:
      - ./frontend/public:/var/www/html/public
```

## Management Commands

### Application Management

```bash
# View logs
docker-compose logs -f

# Access containers
docker-compose exec php-fpm bash
docker-compose exec postgres psql -U mikro -d mikrodash

# Database operations
docker-compose exec php-fpm php artisan migrate
docker-compose exec php-fpm php artisan migrate:rollback
docker-compose exec php-fpm php artisan db:seed

# Cache management
docker-compose exec php-fpm php artisan cache:clear
docker-compose exec php-fpm php artisan config:cache
docker-compose exec php-fpm php artisan route:cache

# Queue management
docker-compose exec php-fpm php artisan queue:work
docker-compose exec php-fpm php artisan queue:restart
```

### Service Management

```bash
# Start services
docker-compose up -d

# Stop services
docker-compose down

# Restart specific service
docker-compose restart nginx

# View service status
docker-compose ps

# Update images
docker-compose pull
docker-compose up -d --force-recreate
```

### Backup and Restore

```bash
# Database backup
docker-compose exec postgres pg_dump -U mikro mikrodash > backup.sql

# Database restore
cat backup.sql | docker-compose exec -T postgres psql -U mikro -d mikrodash

# Full backup
docker-compose exec postgres pg_dump -U mikro -c -f /backup/mikrodash-$(date +%Y%m%d).sql mikrodash

# Volume backup
docker run --rm -v mikrodash_backup_storage:/data -v $(pwd):/backup alpine tar czf /backup/backup-storage.tar.gz -C /data .
```

## Monitoring

### Health Checks

```bash
# Check all services
docker-compose exec nginx curl -f http://localhost/health
docker-compose exec api curl -f http://localhost:8081/health

# Check database
docker-compose exec postgres pg_isready -U mikro -d mikrodash
```

### Log Monitoring

```bash
# View all logs
docker-compose logs -f

# View specific service logs
docker-compose logs -f nginx
docker-compose logs -f api
docker-compose logs -f php-fpm
docker-compose logs -f queue

# View logs with timestamps
docker-compose logs -f -t
```

### Resource Monitoring

```bash
# Container stats
docker stats

# System usage
docker system df

# Container resource usage
docker-compose top
```

## Scaling

### Horizontal Scaling

Scale specific services:

```yaml
version: '3.8'

services:
  queue:
    deploy:
      replicas: 3
  
  php-fpm:
    deploy:
      replicas: 2
```

```bash
# Scale queue workers
docker-compose up -d --scale queue=3

# Scale PHP-FPM
docker-compose up -d --scale php-fpm=2
```

## Troubleshooting

### Common Issues

1. **Permission Errors**:

```bash
# Fix storage permissions
docker-compose exec php-fpm chown -R www-data:www-data /var/www/html/storage
docker-compose exec php-fpm chmod -R 775 /var/www/html/storage
```

2. **Database Connection Issues**:

```bash
# Check database status
docker-compose exec postgres pg_isready

# Test connection
docker-compose exec php-fpm php artisan tinker
>>> DB::connection()->getPdo()
```

3. **Service Dependencies**:

```bash
# Check service startup order
docker-compose logs postgres
docker-compose logs api
```

### Debug Mode

```bash
# Enable debug temporarily
docker-compose exec php-fpm sed -i 's/APP_DEBUG=false/APP_DEBUG=true/' .env
docker-compose exec php-fpm php artisan config:clear

# Disable debug
docker-compose exec php-fpm sed -i 's/APP_DEBUG=true/APP_DEBUG=false/' .env
docker-compose exec php-fpm php artisan config:cache
```

## Security Considerations

### Production Security

1. **Use Strong Passwords**:
   - Database passwords
   - Application encryption keys
   - Router credentials

2. **Limit Network Access**:
   - Use Docker networks
   - Implement firewall rules
   - Restrict database access

3. **Regular Updates**:

```bash
# Update images
docker-compose pull
docker-compose up -d --force-recreate

# Update dependencies
docker-compose exec php-fpm composer update
```

4. **Backup Strategy**:
   - Regular database backups
   - Volume backups
   - Configuration backups

## Production Deployment

### Using Docker Swarm

```bash
# Initialize swarm
docker swarm init

# Deploy stack
docker stack deploy -c docker-compose.yml mikrodash

# Check services
docker service ls
```

### Using Kubernetes

Convert to Kubernetes manifests:

```bash
# Install kompose
curl -L https://github.com/kubernetes/kompose/releases/download/v1.28.0/kompose-linux-amd64 -o kompose
chmod +x kompose

# Convert
./kompose convert

# Deploy
kubectl apply -f .
```

## Migration from Bare Metal

### Export Data

```bash
# From bare metal installation
pg_dump -U mikro -h localhost mikrodash > mikrodash-backup.sql

# Copy backup files
tar -czf backup-files.tar.gz /mnt/backup-mikrotik/
```

### Import to Docker

```bash
# Start Docker services
docker-compose up -d postgres

# Import database
cat mikrodash-backup.sql | docker-compose exec -T postgres psql -U mikro -d mikrodash

# Extract backup files
docker-compose exec backup-storage tar -xzf /backup-storage/backup-files.tar.gz -C /backup-storage/

# Start remaining services
docker-compose up -d
```

## Next Steps

- [Configuration Guide](configuration.md)
- [Backup Setup](backup-setup.md)
- [Monitoring Setup](monitoring.md)