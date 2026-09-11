#!/usr/bin/env bash

set -euo pipefail

script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
project_dir="$(cd -- "${script_dir}/.." && pwd)"

cd "$project_dir"

if ! command -v docker >/dev/null 2>&1; then
    echo "docker command was not found" >&2
    exit 1
fi

echo "Starting Vegeful Niwa containers..."
docker compose up -d

echo
docker compose ps

echo
echo "Checking web endpoint..."
for attempt in {1..20}; do
    if curl --fail --silent --show-error --output /dev/null http://localhost:8080/up; then
        echo "Vegeful Niwa is ready."
        echo "Local URL:     http://localhost:8080/"
        echo "LAN URL:       http://10.30.1.156:8080/"
        echo "Tailscale URL: http://100.92.250.120:8080/"
        exit 0
    fi
    sleep 1
done

echo "Containers started, but the web endpoint did not become ready." >&2
exit 1
