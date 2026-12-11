@echo off
REM Zamu Monitoring Solution - Startup Script (Windows)

echo.
echo   ╔═══════════════════════════════════════════════════════════╗
echo   ║  Zamu - Lightweight Monitoring & Tracing Solution         ║
echo   ║  Starting PHP Development Server...                       ║
echo   ╚═══════════════════════════════════════════════════════════╝
echo.

REM Check if PHP is installed
where php >nul 2>nul
if %errorlevel% neq 0 (
    echo ✗ Error: PHP is not installed or not in PATH
    echo   Install PHP from: https://www.php.net/downloads
    echo   Make sure PHP is added to your system PATH
    pause
    exit /b 1
)

REM Check if data directory exists
if not exist "data" (
    echo Creating data directory...
    mkdir data
)

REM Display configuration info
echo Configuration:
echo   Database: %CD%\data\traces.sqlite
echo   Config:   %CD%\config\config.json
echo   Frontend: http://localhost:8000/frontend/trace.js
echo   Dashboard: http://localhost:8000/public/dashboard.html
echo   Demo App: http://localhost:8000/public/demo.html
echo.

REM Start PHP server
echo Starting PHP server on http://localhost:8000
echo.
echo Press Ctrl+C to stop the server.
echo.

php -S localhost:8000 -t .

echo.
echo Server stopped.
pause
