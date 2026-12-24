#!/bin/sh
# Runs tests/sql/changes.sql, or another file with a statement on each line, on MySQL and PostgreSQL.
# Needs the servers of tools/reference-site.sh and a throwaway PostgreSQL.
# usage: tools/replay-sql.sh NODE_MODULES_DIR BLOODPRESS_BINARY POSTGRES_URL [FILE]
set -eu
root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
list=$(mktemp)
trap 'rm -f "$list"' EXIT
grep -v '^--' "${4:-$root/tests/sql/changes.sql}" | while IFS= read -r line; do printf '1\t%s\n' "$(printf %s "$line" | base64 -w0)"; done > "$list"
mysql=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' bloodpress-reference-db)
node "$root/tools/replay.mjs" "$1" "$2" "$list" "$root/mysql/compat.sql" "mysql://root:reference@$mysql:3306" "$3"
