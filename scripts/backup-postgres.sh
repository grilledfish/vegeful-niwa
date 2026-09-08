#!/usr/bin/env bash

set -euo pipefail

backup_dir="${BACKUP_DIR:-./backups}"
database="${POSTGRES_DB:-vegeful}"
username="${POSTGRES_USER:-vegeful}"
timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
output="${backup_dir}/vegeful-${timestamp}.dump"

mkdir -p "$backup_dir"

docker compose exec -T db pg_dump -Fc -U "$username" -d "$database" > "$output"

test -s "$output"
printf 'Backup created: %s\n' "$output"
