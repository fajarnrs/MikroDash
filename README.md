# MikroDash - MikroTik Router Management Dashboard

A comprehensive web-based management system for MikroTik routers with automated backup scheduling, traffic monitoring, and centralized administration.

## Features

- 🔧 **Router Management**: Centralized MikroTik router administration
- 📊 **Traffic Monitoring**: Real-time traffic data collection and visualization
- 💾 **Automated Backup**: Scheduled backup with configurable schedules
- 🔐 **Secure Authentication**: Role-based access control
- 📁 **Smart Backup Organization**: Scheduler-based folder structure
- 🔄 **Auto Gap-Filling IDs**: Smart ID assignment for new routers
- 🛡️ **Comprehensive Logging**: Detailed audit trails and error logging

## System Requirements

- **OS**: Ubuntu Server 20.04+ / AlmaLinux 8+ / CentOS 8+
- **PHP**: 8.1+
- **Go**: 1.19+
- **PostgreSQL**: 13+
- **Python**: 3.8+
- **Node.js**: 16+ (for asset compilation)
- **Storage**: NFS/CIFS mount for backup storage
- **Memory**: 2GB+ RAM
- **Disk**: 10GB+ free space

## Architecture

```
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   Frontend      │    │    Backend      │    │    Scripts      │
│   (Laravel +    │◄──►│   (Go API)      │◄──►│   (Python)      │
│   Filament)     │    │                 │    │                 │
└─────────────────┘    └─────────────────┘    └─────────────────┘
         │                       │                       │
         ▼                       ▼                       ▼
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   PostgreSQL    │    │   File System   │    │   NFS Storage   │
│   Database      │    │   Logs         │    │   Backups       │
└─────────────────┘    └─────────────────┘    └─────────────────┘
```

## 🚀 Quick Start

### Prerequisites

Choose your preferred deployment method:

**Docker (Recommended)**:
- Docker Engine 20.10+
- Docker Compose 2.0+
- 4GB RAM, 20GB disk space

**Bare Metal**:
- Ubuntu 20.04+ or AlmaLinux 8+
- PostgreSQL 13+, PHP 8.1+, Go 1.21+, Python 3.8+
- Nginx

### Installation

Choose your installation method:

#### Option 1: Docker Deployment (Recommended)

```bash
# Clone repository
git clone https://github.com/your-org/mikrodash.git
cd mikrodash

# Configure environment
cp .env.example .env
echo "APP_ENC_KEY_BASE64=$(openssl rand -base64 32)" >> .env
echo "DB_PASSWORD=your_secure_password" >> .env

# Start services
docker-compose up -d

# Initialize application
docker-compose exec php-fpm php artisan migrate
docker-compose exec php-fpm php artisan make:filament-user
```

[📖 Complete Docker Guide](docs/install-docker.md)

#### Option 2: Bare Metal Installation

1. **Ubuntu Server**: Follow our [Ubuntu Installation Guide](docs/install-ubuntu.md)
2. **AlmaLinux/Rocky**: Follow our [AlmaLinux Installation Guide](docs/install-almalinux.md)
3. **Automated Script**: Use our [automated installer](deployment/install.sh)

```bash
# Download and run automated installer
curl -sSL https://github.com/your-org/mikrodash/raw/main/deployment/install.sh | sudo bash
```

## Manual Installation

See detailed installation guides:
- [Docker Installation](docs/install-docker.md) (Recommended)
- [Ubuntu Server Installation](docs/install-ubuntu.md)
- [AlmaLinux Installation](docs/install-almalinux.md)
- [Configuration Guide](docs/configuration.md)
- [Backup Setup](docs/backup-setup.md)

## 📁 Project Structure

```
mikrodash/
├── 📂 backend/          # Go API service
│   ├── cmd/api/         # Application entry point
│   ├── internal/        # Internal packages
│   │   ├── api/         # HTTP handlers
│   │   ├── core/        # Business logic
│   │   └── db/          # Database operations
│   ├── go.mod          # Go dependencies
│   └── Dockerfile      # Docker configuration
├── 📂 frontend/         # Laravel + Filament dashboard
│   ├── app/            # Application code
│   │   ├── Models/     # Eloquent models
│   │   ├── Services/   # Business services
│   │   └── Filament/   # Admin interface
│   ├── database/       # Migrations & seeders
│   ├── resources/      # Frontend assets
│   ├── Dockerfile.php-fpm   # PHP-FPM container
│   └── Dockerfile.queue     # Queue worker container
├── 📂 scripts/          # Python backup scripts
│   ├── backup_mikrotikv2.py # Main backup script
│   └── requirements.txt     # Python dependencies
├── 📂 deployment/       # Deployment configurations
│   ├── install.sh      # Automated installer
│   ├── nginx.conf      # Nginx configuration
│   └── *.service       # Systemd services
├── 📂 docs/            # Documentation
│   ├── install-ubuntu.md      # Ubuntu guide
│   ├── install-almalinux.md   # AlmaLinux guide
│   ├── install-docker.md      # Docker guide
│   ├── configuration.md       # Advanced config
│   └── backup-setup.md        # Backup guide
├── docker-compose.yml   # Docker Compose configuration
├── .env.example        # Environment template
└── README.md          # This file
```

## Development

```bash
# Start development environment
./deployment/dev-setup.sh

# Build production
./deployment/build.sh

# Deploy
./deployment/deploy.sh
```

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## Support

- **Documentation**: [docs/](docs/)
- **Issues**: [GitHub Issues](https://github.com/your-org/mikrodash/issues)
- **Wiki**: [GitHub Wiki](https://github.com/your-org/mikrodash/wiki)