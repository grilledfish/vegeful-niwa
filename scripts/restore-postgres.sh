#!/usr/bin/env bash

set -euo pipefail

if [[ $# -ne 1 ]]; then
    echo "Usage: RESTORE_DATABASE=<empty-db-name> $0 <dump-file>" >&2
    exit 2
fi

dump_file="$1"
restore_database="${RESTORE_DATABASE:-}"
username="${POSTGRES_USER:-vegeful}"

if [[ -z "$restore_database" ]]; then
    echo "RESTORE_DATABASE must name a non-production restore database" >&2
    exit 2
fi

if [[ ! -f "$dump_file" ]]; then
    echo "Dump file not found: $dump_file" >&2
    exit 2
fi

docker compose exec -T db createdb -U "$username" "$restore_database" 2>/dev/null || true
docker compose exec -T db pg_restore --exit-on-error --clean --if-exists -U "$username" -d "$restore_database" < "$dump_file"

printf 'Restore completed into database: %s\n' "$restore_database"
