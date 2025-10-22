#!/bin/bash

# MikroDash Backend Service Management Script

SERVICE_NAME="mikrodash-backend"

case "${1:-}" in
    start)
        echo "Starting $SERVICE_NAME service..."
        sudo systemctl start $SERVICE_NAME
        ;;
    stop)
        echo "Stopping $SERVICE_NAME service..."
        sudo systemctl stop $SERVICE_NAME
        ;;
    restart)
        echo "Restarting $SERVICE_NAME service..."
        sudo systemctl restart $SERVICE_NAME
        ;;
    status)
        echo "Checking $SERVICE_NAME service status..."
        sudo systemctl status $SERVICE_NAME
        ;;
    logs)
        echo "Showing $SERVICE_NAME service logs..."
        sudo journalctl -u $SERVICE_NAME -f --no-pager
        ;;
    enable)
        echo "Enabling $SERVICE_NAME service to start on boot..."
        sudo systemctl enable $SERVICE_NAME
        ;;
    disable)
        echo "Disabling $SERVICE_NAME service from starting on boot..."
        sudo systemctl disable $SERVICE_NAME
        ;;
    reload)
        echo "Reloading systemd and restarting $SERVICE_NAME..."
        sudo systemctl daemon-reload
        sudo systemctl restart $SERVICE_NAME
        ;;
    test)
        echo "Testing API endpoints..."
        echo "1. Testing routers endpoint:"
        curl -s http://127.0.0.1:8082/api/v1/routers | jq '.[] | {ID, Hostname, Host, Status}' 2>/dev/null || curl -s http://127.0.0.1:8082/api/v1/routers
        echo -e "\n2. Testing backup endpoint for router ID 4:"
        curl -s -X POST http://127.0.0.1:8082/api/v1/backup/router/4 | jq . 2>/dev/null || curl -s -X POST http://127.0.0.1:8082/api/v1/backup/router/4
        ;;
    *)
        echo "Usage: $0 {start|stop|restart|status|logs|enable|disable|reload|test}"
        echo ""
        echo "Commands:"
        echo "  start    - Start the service"
        echo "  stop     - Stop the service" 
        echo "  restart  - Restart the service"
        echo "  status   - Show service status"
        echo "  logs     - Show service logs (real-time)"
        echo "  enable   - Enable service to start on boot"
        echo "  disable  - Disable service from starting on boot"
        echo "  reload   - Reload systemd config and restart service"
        echo "  test     - Test API endpoints"
        exit 1
        ;;
esac

exit 0