#!/bin/bash

# Auto-setup cron jobs for MikroTik Dashboard Traffic Monitoring
# This script will automatically add the required cron jobs

DASHBOARD_PATH="/opt/mikro-dash/mikrodash-dashboard"
CRON_USER="www-data"  # Change this to your web server user
LOG_PATH="/var/log/mikrotik-dashboard"

echo "Setting up automatic cron jobs for MikroTik Dashboard..."

# Create log directory
sudo mkdir -p $LOG_PATH
sudo chown $CRON_USER:$CRON_USER $LOG_PATH

# Check if cron jobs already exist
if crontab -u $CRON_USER -l 2>/dev/null | grep -q "traffic:schedule-live-collection"; then
    echo "Cron jobs already exist. Skipping..."
else
    echo "Adding new cron jobs..."
    
    # Get current crontab or create empty one
    (crontab -u $CRON_USER -l 2>/dev/null; echo "") | {
        cat
        echo "# MikroTik Dashboard - Live traffic collection every 5 minutes"
        echo "*/5 * * * * cd $DASHBOARD_PATH && php artisan traffic:schedule-live-collection >> $LOG_PATH/traffic-collection.log 2>&1"
        echo ""
        echo "# MikroTik Dashboard - Clean old traffic data daily at 2 AM (keep 30 days)"
        echo "0 2 * * * cd $DASHBOARD_PATH && php artisan traffic:cleanup --days=30 >> $LOG_PATH/cleanup.log 2>&1"
        echo ""
        echo "# MikroTik Dashboard - Queue worker (if using database queue)"
        echo "* * * * * cd $DASHBOARD_PATH && php artisan queue:work --stop-when-empty --timeout=60 >> $LOG_PATH/queue.log 2>&1"
    } | crontab -u $CRON_USER -
    
    echo "✅ Cron jobs added successfully!"
fi

echo "📋 Current cron jobs for user $CRON_USER:"
crontab -u $CRON_USER -l | grep -A 10 -B 2 "MikroTik Dashboard"

echo ""
echo "🔍 You can check logs at:"
echo "   - Traffic collection: $LOG_PATH/traffic-collection.log"
echo "   - Cleanup: $LOG_PATH/cleanup.log"  
echo "   - Queue: $LOG_PATH/queue.log"

echo ""
echo "✅ Setup complete! Traffic monitoring will start automatically."