#!/usr/bin/env bash
# Zonely - stop all containers (your data is kept).
cd "$(dirname "$0")" && docker compose stop
