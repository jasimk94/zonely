#!/usr/bin/env bash
# Zonely - start everything with Docker (PostgreSQL, Redis, app, queue, scheduler, Mailpit).
set -e
cd "$(dirname "$0")"
docker info >/dev/null 2>&1 || { echo "Docker is not running. Start Docker Desktop (or the docker service) first."; exit 1; }
echo "Starting Zonely. The first start builds everything and takes about 3-5 minutes..."
docker compose up --build -d --wait
echo
echo "Zonely is running:  http://localhost:${APP_PORT:-8000}"
echo "Mail viewer:        http://localhost:${MAIL_UI_PORT:-8025}"
echo "Admin login:        admin@example.com / password"
