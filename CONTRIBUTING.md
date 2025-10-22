# Contributing to MikroDash

Thank you for your interest in contributing to MikroDash! This document provides guidelines and information for contributors.

## Table of Contents

1. [Code of Conduct](#code-of-conduct)
2. [Getting Started](#getting-started)
3. [Development Setup](#development-setup)
4. [Contribution Workflow](#contribution-workflow)
5. [Coding Standards](#coding-standards)
6. [Testing Guidelines](#testing-guidelines)
7. [Documentation](#documentation)
8. [Issue Reporting](#issue-reporting)
9. [Pull Request Process](#pull-request-process)

## Code of Conduct

This project and everyone participating in it is governed by our Code of Conduct. By participating, you are expected to uphold this code.

### Our Pledge

- Use welcoming and inclusive language
- Be respectful of differing viewpoints and experiences
- Gracefully accept constructive criticism
- Focus on what is best for the community
- Show empathy towards other community members

## Getting Started

### Prerequisites

Before contributing, ensure you have:

- Git installed and configured
- Development environment for the component you're working on:
  - **Frontend**: PHP 8.1+, Composer, Node.js 18+
  - **Backend**: Go 1.21+
  - **Scripts**: Python 3.8+
  - **Database**: PostgreSQL 13+

### Fork and Clone

1. Fork the repository on GitHub
2. Clone your forked repository:

```bash
git clone https://github.com/your-username/mikrodash.git
cd mikrodash
```

3. Add the original repository as upstream:

```bash
git remote add upstream https://github.com/original-owner/mikrodash.git
```

## Development Setup

### Local Development Environment

1. **Setup Backend (Go)**:

```bash
cd backend
go mod tidy
go run cmd/api/main.go
```

2. **Setup Frontend (Laravel)**:

```bash
cd frontend
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run dev
```

3. **Setup Database**:

```bash
# Create PostgreSQL database
createdb mikrodash_dev

# Run migrations
php artisan migrate
```

4. **Setup Python Scripts**:

```bash
cd scripts
python3 -m venv venv
source venv/bin/activate
pip install -r requirements.txt
```

### Development Tools

Recommended tools for development:

- **IDE**: Visual Studio Code, GoLand, or PHPStorm
- **Database**: pgAdmin, DBeaver, or similar
- **API Testing**: Postman, Insomnia, or curl
- **Git GUI**: GitKraken, SourceTree, or command line

## Contribution Workflow

### 1. Create a Branch

Always create a new branch for your work:

```bash
git checkout -b feature/your-feature-name
# or
git checkout -b bugfix/issue-number
# or
git checkout -b docs/improvement-description
```

### 2. Branch Naming Convention

- `feature/feature-name` - New features
- `bugfix/issue-number` - Bug fixes
- `docs/description` - Documentation updates
- `refactor/component-name` - Code refactoring
- `test/component-name` - Test improvements
- `chore/description` - Maintenance tasks

### 3. Make Changes

- Keep commits small and focused
- Write clear, descriptive commit messages
- Test your changes thoroughly
- Update documentation as needed

### 4. Commit Messages

Follow the conventional commit format:

```
type(scope): description

[optional body]

[optional footer(s)]
```

Types:
- `feat`: New feature
- `fix`: Bug fix
- `docs`: Documentation only changes
- `style`: Code style changes (formatting, etc.)
- `refactor`: Code refactoring
- `test`: Adding or updating tests
- `chore`: Maintenance tasks

Examples:

```
feat(backend): add scheduler support to backup API

Add POST body support for scheduler information in backup endpoints.
Includes new BackupRequest struct and enhanced run() function.

Closes #123

fix(frontend): resolve password decryption issue

Fix AES-256-GCM decryption for router passwords stored in bytea fields.
Updated accessor to properly handle binary data conversion.

Fixes #456

docs(install): add AlmaLinux installation guide

Complete installation documentation for AlmaLinux 8+ including
SELinux configuration and firewall setup.
```

## Coding Standards

### Go Backend

Follow Go best practices:

```go
// Use meaningful names
func (h *BackupHandler) CreateRouterBackup(w http.ResponseWriter, r *http.Request) {
    // Implementation
}

// Add comments for exported functions
// CreateRouterBackup initiates a backup process for the specified router
func CreateRouterBackup(routerID int) error {
    // Implementation
}

// Use proper error handling
if err != nil {
    return fmt.Errorf("failed to create backup: %w", err)
}
```

### PHP/Laravel Frontend

Follow PSR-12 coding standards:

```php
<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Support\Facades\Log;

class BackupExecutionService
{
    /**
     * Execute backup for specified router
     */
    public function executeBackup(Router $router, ?string $schedulerName = null): bool
    {
        try {
            // Implementation
        } catch (Exception $e) {
            Log::error('Backup execution failed', [
                'router_id' => $router->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
```

### Python Scripts

Follow PEP 8:

```python
import logging
from typing import Optional

def backup_router(router_id: int, scheduler_name: Optional[str] = None) -> bool:
    """
    Backup router configuration via RouterOS API.
    
    Args:
        router_id: The ID of the router to backup
        scheduler_name: Optional scheduler name for organization
        
    Returns:
        bool: True if backup successful, False otherwise
    """
    try:
        # Implementation
        pass
    except Exception as e:
        logging.error(f"Backup failed for router {router_id}: {e}")
        return False
```

### Database

- Use meaningful table and column names
- Add appropriate indexes
- Include foreign key constraints
- Use migrations for all schema changes

```sql
-- Good migration example
CREATE TABLE backup_histories (
    id SERIAL PRIMARY KEY,
    router_id INTEGER NOT NULL REFERENCES routers(id) ON DELETE CASCADE,
    scheduler_name VARCHAR(255),
    status VARCHAR(50) NOT NULL,
    started_at TIMESTAMP NOT NULL,
    completed_at TIMESTAMP,
    error_message TEXT,
    file_path TEXT,
    file_size BIGINT,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

-- Add indexes for performance
CREATE INDEX idx_backup_histories_router_id ON backup_histories(router_id);
CREATE INDEX idx_backup_histories_status ON backup_histories(status);
CREATE INDEX idx_backup_histories_started_at ON backup_histories(started_at);
```

## Testing Guidelines

### Backend Testing (Go)

```go
func TestBackupRouter(t *testing.T) {
    tests := []struct {
        name        string
        routerID    int
        expectError bool
    }{
        {
            name:        "valid router ID",
            routerID:    1,
            expectError: false,
        },
        {
            name:        "invalid router ID",
            routerID:    -1,
            expectError: true,
        },
    }

    for _, tt := range tests {
        t.Run(tt.name, func(t *testing.T) {
            err := BackupRouter(tt.routerID)
            if (err != nil) != tt.expectError {
                t.Errorf("BackupRouter() error = %v, expectError %v", err, tt.expectError)
            }
        })
    }
}
```

### Frontend Testing (PHP)

```php
<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Models\Router;
use App\Services\BackupExecutionService;

class BackupExecutionServiceTest extends TestCase
{
    public function test_execute_backup_success()
    {
        $router = Router::factory()->create();
        $service = new BackupExecutionService();
        
        $result = $service->executeBackup($router);
        
        $this->assertTrue($result);
    }
    
    public function test_execute_backup_with_scheduler()
    {
        $router = Router::factory()->create();
        $service = new BackupExecutionService();
        
        $result = $service->executeBackup($router, 'daily-backup');
        
        $this->assertTrue($result);
    }
}
```

### Python Testing

```python
import unittest
from unittest.mock import patch, MagicMock
from backup_mikrotikv2 import backup_router

class TestBackupRouter(unittest.TestCase):
    
    @patch('backup_mikrotikv2.RouterOsApi')
    def test_backup_router_success(self, mock_api):
        mock_connection = MagicMock()
        mock_api.return_value = mock_connection
        
        result = backup_router(1, 'test-scheduler')
        
        self.assertTrue(result)
        mock_connection.get_binary_resource.assert_called()
    
    @patch('backup_mikrotikv2.RouterOsApi')
    def test_backup_router_connection_failure(self, mock_api):
        mock_api.side_effect = Exception("Connection failed")
        
        result = backup_router(1)
        
        self.assertFalse(result)

if __name__ == '__main__':
    unittest.main()
```

## Documentation

### Code Documentation

- Document all public functions and methods
- Include parameter and return type information
- Provide usage examples where helpful
- Keep documentation up to date with code changes

### User Documentation

- Update relevant documentation when adding features
- Include screenshots for UI changes
- Provide configuration examples
- Update installation guides if needed

### API Documentation

When adding or modifying API endpoints:

```go
// @Summary Create router backup
// @Description Initiates backup process for specified router
// @Tags backup
// @Accept json
// @Produce json
// @Param id path int true "Router ID"
// @Param request body BackupRequest false "Backup options"
// @Success 200 {object} BackupResponse
// @Failure 400 {object} ErrorResponse
// @Failure 500 {object} ErrorResponse
// @Router /backup/router/{id} [post]
func (h *BackupHandler) CreateBackup(w http.ResponseWriter, r *http.Request) {
    // Implementation
}
```

## Issue Reporting

### Bug Reports

Include the following information:

- **Summary**: Brief description of the issue
- **Environment**: OS, version, components affected
- **Steps to Reproduce**: Detailed steps to replicate the issue
- **Expected Behavior**: What should happen
- **Actual Behavior**: What actually happens
- **Logs**: Relevant log excerpts
- **Screenshots**: If applicable

### Feature Requests

Include:

- **Summary**: Brief description of the feature
- **Use Case**: Why this feature is needed
- **Proposed Solution**: How you envision it working
- **Alternatives**: Other approaches considered

### Templates

Use the provided issue templates when creating new issues.

## Pull Request Process

### Before Submitting

1. Ensure your code follows the coding standards
2. Add or update tests as appropriate
3. Update documentation
4. Verify all tests pass locally
5. Rebase your branch on the latest upstream main

### PR Description

Include:

- **Summary**: What changes are included
- **Motivation**: Why these changes are needed
- **Changes**: Detailed list of modifications
- **Testing**: How the changes were tested
- **Screenshots**: For UI changes

### Review Process

1. Automated tests must pass
2. Code review by maintainers
3. Address feedback and requested changes
4. Final approval and merge

### After Merge

- Delete your feature branch
- Update your local repository
- Consider contributing to related documentation

## Development Environment Tips

### Useful Commands

```bash
# Frontend development
cd frontend
php artisan serve              # Start development server
php artisan queue:work         # Process queues
npm run watch                  # Watch for asset changes

# Backend development
cd backend
go run cmd/api/main.go         # Start API server
go test ./...                  # Run tests

# Database operations
php artisan migrate:fresh      # Fresh migration
php artisan db:seed           # Seed database

# Code quality
go fmt ./...                   # Format Go code
./vendor/bin/phpcs            # PHP CodeSniffer
./vendor/bin/phpstan          # PHP Static Analysis
```

### Debugging

- Use appropriate debuggers for each language
- Add logging for troubleshooting
- Use development environment variables
- Test with real MikroTik devices when possible

## Community

### Communication Channels

- **GitHub Issues**: Bug reports and feature requests
- **GitHub Discussions**: General questions and community discussions
- **Pull Requests**: Code contributions

### Getting Help

If you need help:

1. Check existing documentation
2. Search GitHub issues
3. Create a new issue with detailed information
4. Be patient and respectful

## Recognition

Contributors will be recognized in:

- CHANGELOG.md
- GitHub contributors list
- Special mentions for significant contributions

Thank you for contributing to MikroDash!