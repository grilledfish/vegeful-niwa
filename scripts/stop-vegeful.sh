#!/usr/bin/env bash

set -euo pipefail

script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
project_dir="$(cd -- "${script_dir}/.." && pwd)"

cd "$project_dir"

if ! command -v docker >/dev/null 2>&1; then
    echo "docker command was not found" >&2
    exit 1
fi

echo "Stopping Tailscale Funnel..."
if command -v tailscale >/dev/null 2>&1; then
    tailscale funnel --https=443 off || echo "Tailscale Funnel was already stopped or could not be stopped." >&2
else
    echo "tailscale command was not found; skipping Funnel shutdown." >&2
fi

echo "Stopping Vegeful Niwa containers..."
docker compose down

echo
echo "Vegeful Niwa has been stopped."
