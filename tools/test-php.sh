#!/bin/sh
# Converts PHP programs, runs them, and compares what they print with real PHP. The reference is
# the PHP of WordPress's own image. The Alpine builds lack parts of glob() and iconv().
# usage: tools/test-php.sh BLOODPRESS_BINARY [FOLDER]   (default tests/php)
# With LIVE=1 the programs are not converted, so that the interpreter runs them. That needs bwrap.
set -eu
repo=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
bin=$1
tests=$(CDPATH='' cd -- "${2:-$repo/tests/php}" && pwd)
# The folder stays, so that later runs rebuild only what changed.
work=$repo/build/test-php
mkdir -p "$work/site" "$work/php" "$work/blood"
# A package has to be a real folder inside the workspace, so the runtime is copied in.
rm -rf "$work/runtime" "$work/syntax"
cp -rp "$repo/runtime" "$work/runtime"
cp -rp "$repo/syntax" "$work/syntax"
printf 'Workspace { members: ["site", "runtime", "syntax"] }\n' > "$work/workspace.blood"
docker run --rm --user "$(id -u):$(id -g)" -v "$tests":/site:ro -v "$work/php":/out -w /site --entrypoint sh wordpress:php8.4-apache -c '
  for f in *.php; do php -d error_reporting=0 -d display_errors=0 "$f" > "/out/$f.txt" & done; wait' &
find "$work/site" -name '*.blood' -delete
source=$tests
if [ -n "${LIVE:-}" ]; then
  source=$work/nothing
  mkdir -p "$source"
fi
"$bin" convert "$source" "$work/site" "$repo/runtime/prelude"
cp "$repo"/templates/cli/*.blood "$work/site/"
# Its packages are fewer than the repository's, so it has a lock file of its own.
(cd "$work" && blood pkg lock >/dev/null)
(cd "$work" && blood build site.main --dev -o "$work/run")
wait
run() { "$work/run" "$1"; }
if [ -n "${LIVE:-}" ]; then
  # The program looks for its files in /site.
  run() { bwrap --ro-bind /nix /nix --ro-bind /etc /etc --ro-bind-try /usr /usr --ro-bind-try /run /run --ro-bind-try /.host-etc /.host-etc --ro-bind-try /lib64 /lib64 --proc /proc --dev /dev --tmpfs /tmp --ro-bind "$tests" /site --ro-bind "$work/run" /run-site --chdir /site /run-site "$1"; }
fi
bad=0
for f in "$tests"/*.php; do
  name=$(basename "$f")
  run "$name" > "$work/blood/$name.txt" 2> "$work/blood/$name.err" || true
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
