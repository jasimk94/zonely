@echo off
REM Zonely - start everything with Docker Desktop (PostgreSQL, Redis, app, queue, scheduler, Mailpit).
cd /d "%~dp0"
docker info >nul 2>nul || (echo Docker Desktop is not running. Open Docker Desktop, wait for "Engine running", then try again. & pause & exit /b 1)
echo Starting Zonely. The first start builds everything and takes about 3-5 minutes...
docker compose up --build -d --wait || (echo. & echo Start failed. See: docker compose logs app & pause & exit /b 1)
echo.
echo Zonely is running:  http://localhost:8000
echo Mail viewer:        http://localhost:8025
echo Admin login:        admin@example.com / password
start "" http://localhost:8000
pause
