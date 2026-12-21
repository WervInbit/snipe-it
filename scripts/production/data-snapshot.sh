#!/usr/bin/env bash
# Print a read-only fingerprint of every table in the Snipe-IT database: the
# table name, its row count and its CHECKSUM TABLE value, tab-separated.
#
# Take one snapshot before a release (in maintenance, with queue and scheduler
# stopped) and one right after the migrations, then compare them with diff.
# Only the tables the release changes on purpose may differ. The script runs
# SELECT and CHECKSUM TABLE only; it changes nothing.
#
# Usage:
#   bash scripts/production/data-snapshot.sh DB_CONTAINER > before.tsv
#
# DB_CONTAINER is the MariaDB container of the managed-dependencies or the
# rehearsal overlay. The root password is read from its secret file inside the
# container and is never printed. Set DOCKER_BIN (for example "sudo -n docker")
# when docker needs a different command on this host.
set -euo pipefail

if [[ $# -ne 1 || -z "$1" ]]; then
    echo "Usage: $0 DB_CONTAINER" >&2
    exit 64
fi

read -r -a docker <<< "${DOCKER_BIN:-docker}"

"${docker[@]}" exec -i "$1" sh -eu <<'SNAPSHOT'
MYSQL_PWD="$(cat /run/secrets/db_root_password)"
export MYSQL_PWD
query() {
    mariadb --user=root --batch --skip-column-names \
        --database="$MARIADB_DATABASE" --execute="$1"
}
tables="$(query "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")"
if [ -z "$tables" ]; then
    echo "No tables found in $MARIADB_DATABASE." >&2
    exit 1
fi
for table in $tables; do
    rows="$(query "SELECT COUNT(*) FROM \`$table\`")"
    checksum="$(query "CHECKSUM TABLE \`$table\`" | cut -f2)"
    printf '%s\t%s\t%s\n' "$table" "$rows" "$checksum"
done
SNAPSHOT
