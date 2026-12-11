#!/bin/bash
# Zamu Monitoring Solution - Startup Script (macOS/Linux)

echo ""
echo "  ╔═══════════════════════════════════════════════════════════╗"
echo "  ║  Zamu - Lightweight Monitoring & Tracing Solution         ║"
echo "  ║  Starting PHP Development Server...                       ║"
echo "  ╚═══════════════════════════════════════════════════════════╝"
echo ""

# Check if PHP is installed
if ! command -v php &> /dev/null; then
    echo "✗ Error: PHP is not installed"
    echo "  Install PHP using:"
    echo "    Ubuntu/Debian: sudo apt-get install php"
    echo "    macOS: brew install php"
    exit 1
fi

# Create data directory if it doesn't exist
if [ ! -d "data" ]; then
    echo "Creating data directory..."
    mkdir -p data
    chmod 755 data
fi

# Display configuration info
echo "Configuration:"
echo "  Database: $(pwd)/data/traces.sqlite"
echo "  Config:   $(pwd)/config/config.json"
echo "  Frontend: http://localhost:8000/frontend/trace.js"
echo "  Dashboard: http://localhost:8000/public/dashboard.html"
echo "  Demo App: http://localhost:8000/public/demo.html"
echo ""

# Start PHP server
echo "Starting PHP server on http://localhost:8000"
echo ""
echo "Press Ctrl+C to stop the server."
echo ""

cd "$(dirname "$0")"
php -S localhost:8000

echo ""
echo "Server stopped."
