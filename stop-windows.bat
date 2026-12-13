@echo off
REM Zonely - stop all containers (your data is kept).
cd /d "%~dp0"
docker compose stop
pause
