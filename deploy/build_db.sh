#!/usr/bin/env bash
# Build the demo database from scratch: schema snapshot, migrations, demo data.
# Usage: deploy/build_db.sh <mysql client args...>   e.g. -h127.0.0.1 -P3306 -uroot
set -euo pipefail
cd "$(dirname "$0")/.."

DB="${FLOW_DB_NAME:-flow}"
mysql "$@" -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
mysql "$@" "$DB" < src/database/schema/flow.sql
# The snapshot has the older slot-based availability table. Current scheduling code
# (meetings, cancel/reschedule, notifications) uses the block model from migration 007.
mysql "$@" "$DB" -e "ALTER TABLE appointments DROP FOREIGN KEY fk_appointment_slot; DROP TABLE advisor_availability;"

# The snapshot already contains most migrations, so "already exists" errors are expected.
# --force applies the remaining statements of each file. USE lines name the old course database.
for migration in $(ls src/database/migrations/*.sql | sort); do
  sed -E '/^USE[[:space:]]/d' "$migration" | mysql --force "$@" "$DB" 2>&1 \
    | grep -vE 'ERROR (1050|1060|1061|1022|1826|3822|3819)|^[a-z_]+$|^[0-9]+$' || true
done
