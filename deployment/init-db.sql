-- Initialize database for MikroDash
-- This script runs when PostgreSQL container starts for the first time

-- Ensure UTF8 encoding
UPDATE pg_database SET datcollate='en_US.UTF-8', datctype='en_US.UTF-8' WHERE datname='mikrodash';

-- Grant necessary permissions
GRANT ALL PRIVILEGES ON DATABASE mikrodash TO mikro;
GRANT ALL ON SCHEMA public TO mikro;

-- Set timezone
SET timezone = 'UTC';