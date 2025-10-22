# MikroDash Backend Service Documentation

## Service Management

### Service File Location
```
/etc/systemd/system/mikrodash-backend.service
```

### Management Script
```
/opt/mikro-dash/mikrodash-backend/service-manager.sh
```

## Commands

### Basic Service Management
```bash
# Start service
sudo systemctl start mikrodash-backend

# Stop service
sudo systemctl stop mikrodash-backend

# Restart service
sudo systemctl restart mikrodash-backend

# Check status
sudo systemctl status mikrodash-backend

# View logs
sudo journalctl -u mikrodash-backend -f

# Enable auto-start on boot
sudo systemctl enable mikrodash-backend

# Disable auto-start on boot
sudo systemctl disable mikrodash-backend
```

### Using the Service Manager Script
```bash
cd /opt/mikro-dash/mikrodash-backend

# Start service
./service-manager.sh start

# Stop service
./service-manager.sh stop

# Restart service
./service-manager.sh restart

# Check status
./service-manager.sh status

# View logs in real-time
./service-manager.sh logs

# Test API endpoints
./service-manager.sh test

# Reload systemd and restart
./service-manager.sh reload
```

## Configuration

### Environment Variables
The service is configured with the following environment variables:

- `API_ADDR=:8082` - API listening port
- `PY_BACKUP_PATH=/opt/mikro-dash/mikrodash-scripts/backup_individual.py` - Python backup script path
- `DB_HOST=127.0.0.1` - Database host
- `DB_PORT=5432` - Database port  
- `DB_DATABASE=mikrodash` - Database name
- `DB_USERNAME=mikro` - Database username
- `DB_PASSWORD=gias168sa` - Database password
- `DB_DSN=postgres://mikro:gias168sa@localhost/mikrodash?sslmode=disable` - Full database connection string
- `APP_ENC_KEY_BASE64=gne9NSQ8+6ee3blBv4/bjOevw/2c4u+ahInCaeeG7wI=` - Laravel encryption key
- `GIN_MODE=release` - Run in production mode

### File Permissions
- Service runs as `www-data:www-data`
- Backend directory: `/opt/mikro-dash/mikrodash-backend` (owned by www-data)
- Scripts directory: `/opt/mikro-dash/mikrodash-scripts` (owned by www-data)
- NFS mount: `/mnt/Backup-Mikrotik` (owned by www-data)

## API Endpoints

### Available Endpoints
- `GET /api/v1/routers` - List all routers
- `POST /api/v1/routers` - Create new router
- `GET /api/v1/routers/{id}/overview` - Get router overview
- `GET /api/v1/routers/{id}/interfaces` - Get router interfaces
- `GET /api/v1/routers/{id}/if/{name}/traffic` - Get interface traffic
- `POST /api/v1/backup/run` - Run weekly backup
- `POST /api/v1/backup/archive` - Run monthly backup
- `POST /api/v1/backup/router/{id}` - Backup specific router

### Testing API
```bash
# Test routers endpoint
curl -s http://127.0.0.1:8082/api/v1/routers | jq .

# Test backup for router ID 4
curl -s -X POST http://127.0.0.1:8082/api/v1/backup/router/4 | jq .
```

## Backup System

### Backup Flow
1. Laravel dashboard calls Go API endpoint `/backup/router/{id}`
2. Go API executes Python script with router ID
3. Python script connects to database, gets router credentials
4. Python script creates mock backup file in NFS mount
5. Go API returns success/failure status to Laravel

### Backup File Location
```
/mnt/Backup-Mikrotik/{YYYY-MM-DD}/{hostname}_{last_two_octets}.backup
```

Example:
```
/mnt/Backup-Mikrotik/2025-10-15/BGP-Springhill-LT11A_92.102.backup
```

### Backup File Format
Mock backup files contain RouterOS configuration in text format for testing purposes.

## Troubleshooting

### Check Service Status
```bash
sudo systemctl status mikrodash-backend
```

### View Service Logs
```bash
sudo journalctl -u mikrodash-backend -f --no-pager
```

### Check API Connectivity
```bash
curl http://127.0.0.1:8082/api/v1/routers
```

### Check NFS Mount
```bash
ls -la /mnt/Backup-Mikrotik/
```

### Restart Service After Configuration Changes
```bash
sudo systemctl daemon-reload
sudo systemctl restart mikrodash-backend
```

## Security Notes

- Service runs with minimal privileges (www-data user)
- No new privileges allowed (`NoNewPrivileges=yes`)
- Private temporary directory (`PrivateTmp=yes`)
- Protected system directories (`ProtectSystem=strict`)
- Limited read/write access to specific paths only

## Laravel Integration

The Laravel dashboard connects to the Go API via:
```php
// config/services.php
'go' => ['base' => env('GO_API_BASE', 'http://127.0.0.1:8082/api/v1')]
```

Backup execution is handled by:
```php
App\Services\BackupExecutionService
```

Which calls the Go API endpoint:
```php
POST {goApiBase}/backup/router/{router_id}
```