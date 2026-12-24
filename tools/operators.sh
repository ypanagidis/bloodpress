#!/bin/sh
# Checks the runtime's operators and conversions against PHP's own answers.
# usage: tools/operators.sh   (needs blood and clang on PATH, and Docker)
set -eu
repo=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
work=$(mktemp -d "${TMPDIR:-/tmp}/bloodpress-operators.XXXXXX")
trap 'rm -r "$work"' EXIT
cd "$repo"
docker run --rm -v "$repo/tools":/tools:ro --entrypoint php wordpress:php8.4-apache /tools/operators.php > "$work/php" &
blood build php.operators.main -o "$work/operators"
"$work/operators" > "$work/blood"
wait
if diff "$work/php" "$work/blood" > "$work/diff"; then
  echo "$(wc -l < "$work/php") answers, all the same"
else
  echo "$(grep -c '^<' "$work/diff") of $(wc -l < "$work/php") answers differ (< PHP, > Blood):"
  head -40 "$work/diff"
  exit 1
fi
