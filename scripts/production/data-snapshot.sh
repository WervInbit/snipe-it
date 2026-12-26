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
#   bash scripts/production/data-snapshot.sh DB_CONTAINER [TABLE.COLUMN ...] > before.tsv
#
# A column that a release adds or empties on purpose changes the checksum of its
# whole table. Name those columns in both snapshots, also when they do not exist
# yet: their tables then get a checksum of all other columns, so any other change
# still shows.
#
# DB_CONTAINER is the MariaDB container of the managed-dependencies or the
# rehearsal overlay. The root password is read from its secret file inside the
# container and is never printed. Set DOCKER_BIN (for example "sudo -n docker")
# when docker needs a different command on this host.
set -euo pipefail

usage() {
    echo "Usage: $0 DB_CONTAINER [TABLE.COLUMN ...]" >&2
    exit 64
}

[[ $# -ge 1 && -n "$1" ]] || usage
container="$1"
shift
for column in "$@"; do
    [[ "$column" =~ ^[A-Za-z0-9_]+\.[A-Za-z0-9_]+$ ]] || usage
done

read -r -a docker <<< "${DOCKER_BIN:-docker}"

"${docker[@]}" exec -i "$container" sh -eu -s -- "$@" <<'SNAPSHOT'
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
    left_out=""
    for column in "$@"; do
        if [ "${column%%.*}" = "$table" ]; then
            left_out="$left_out,'${column#*.}'"
        fi
    done
    rows="$(query "SELECT COUNT(*) FROM \`$table\`")"
    if [ -z "$left_out" ]; then
        checksum="$(query "CHECKSUM TABLE \`$table\`" | cut -f2)"
    else
        values="$(query "SET SESSION group_concat_max_len = 1048576; SELECT GROUP_CONCAT(CONCAT('QUOTE(\`', column_name, '\`)') ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$table' AND column_name NOT IN (${left_out#,})")"
        checksum="$(query "SELECT COALESCE(BIT_XOR(CAST(CONV(LEFT(MD5(CONCAT_WS(',', $values)), 16), 16, 10) AS UNSIGNED)), 0) FROM \`$table\`")"
    fi
    printf '%s\t%s\t%s\n' "$table" "$rows" "$checksum"
done
SNAPSHOT
