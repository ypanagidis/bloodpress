#!/bin/sh
# Converts PHP programs, runs them, and compares what they print with real PHP. The reference is
# the PHP of WordPress's own image. The Alpine builds lack parts of glob() and iconv().
# usage: tools/test-php.sh BLOODPRESS_BINARY [FOLDER]   (default tests/php)
set -eu
repo=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
bin=$1
tests=$(CDPATH='' cd -- "${2:-$repo/tests/php}" && pwd)
# The folder stays, so that later runs rebuild only what changed.
work=$repo/build/test-php
mkdir -p "$work/site" "$work/php" "$work/blood"
# A package has to be a real folder inside the workspace, so the runtime is copied in.
rm -rf "$work/runtime"
cp -rp "$repo/runtime" "$work/runtime"
printf 'Workspace { members: ["site", "runtime"] }\n' > "$work/workspace.blood"
docker run --rm --user "$(id -u):$(id -g)" -v "$tests":/site:ro -v "$work/php":/out -w /site --entrypoint sh wordpress:php8.4-apache -c '
  for f in *.php; do php -d error_reporting=0 -d display_errors=0 "$f" > "/out/$f.txt" & done; wait' &
find "$work/site" -name '*.blood' -delete
"$bin" convert "$tests" "$work/site" "$repo/runtime/prelude.php"
cp "$repo"/templates/cli/*.blood "$work/site/"
# Its packages are fewer than the repository's, so it has a lock file of its own.
[ -f "$work/package.lock" ] && grep -q '"http"' "$work/package.lock" && rm "$work/package.lock"
[ -f "$work/package.lock" ] || (cd "$work" && blood pkg lock)
(cd "$work" && blood build site.main --dev -o "$work/run")
wait
bad=0
for f in "$tests"/*.php; do
  name=$(basename "$f")
  timeout 20 "$work/run" "$name" > "$work/blood/$name.txt" 2> "$work/blood/$name.err" || true
  if cmp -s "$work/php/$name.txt" "$work/blood/$name.txt"; then
    echo "same       $name ($(wc -l < "$work/php/$name.txt") lines)"
  else
    bad=1
    echo "DIFFERENT  $name (< PHP, > Blood)"
    diff -a "$work/php/$name.txt" "$work/blood/$name.txt" | head -"${LINES_SHOWN:-12}" || true
    head -5 "$work/blood/$name.err"
  fi
done
exit $bad
