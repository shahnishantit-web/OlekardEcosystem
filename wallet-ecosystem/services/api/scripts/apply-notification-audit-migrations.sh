#!/usr/bin/env bash
set -Eeuo pipefail

API_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$API_DIR"

if [[ ! -f artisan ]]; then
  echo "Could not find the Laravel API artisan file from $API_DIR" >&2
  exit 1
fi

migrations=(
  "app/Modules/Notification/Infrastructure/Migrations/2026_12_02_100000_add_safe_identity_delivery_audit.php"
  "app/Modules/Notification/Infrastructure/Migrations/2026_12_02_100100_seed_identity_security_templates.php"
)

for migration in "${migrations[@]}"; do
  php artisan migrate --force --path="$migration"
done

for migration in "${migrations[@]}"; do
  php artisan migrate:status --path="$migration"
done
