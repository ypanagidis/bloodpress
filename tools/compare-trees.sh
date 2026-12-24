#!/bin/sh
# Compares Blood's syntax trees with nikic/PHP-Parser's for every PHP file under the given folders.
# usage: tools/compare-trees.sh BLOODPRESS_BINARY REF_DIR FOLDER...
# REF_DIR holds the FOLDERs and a checkout of PHP-Parser named php-parser.
set -eu
repo=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
bin=$1
ref=$2
shift 2
shards=16
work=$(mktemp -d "${TMPDIR:-/tmp}/bloodpress-trees.XXXXXX")
cd "$ref"
find "$@" -name '*.php' | sort > "$work/files"
split -n "r/$shards" -d "$work/files" "$work/list."

i=0
while [ "$i" -lt "$shards" ]; do
  n=$(printf '%02d' "$i")
  "$bin" tree "$work/list.$n" > "$work/blood.$n" &
  i=$((i + 1))
done
wait

# One container for all shards: starting sixteen costs more than the parsing.
docker run --rm --user "$(id -u):$(id -g)" -v "$ref":/ref:ro -v "$work":/work -v "$repo/tools":/tools:ro -w /ref \
  php:8.4-cli-alpine sh -c '
    for list in /work/list.*; do
      php /tools/tree.php /ref/php-parser "$list" > "/work/php.${list##*.}" &
    done
    wait'

# A shard that died part way would otherwise look like a difference in the trees.
for side in php blood; do
  seen=$(cat "$work/$side".* | grep -c '^== ' || true)
  [ "$seen" -eq "$(wc -l < "$work/files")" ] || { echo "$side printed only $seen files, see $work"; exit 1; }
done
cat "$work"/blood.* > "$work/blood"
cat "$work"/php.* > "$work/php"
echo "$(wc -l < "$work/files") files, $(wc -l < "$work/php") lines from PHP-Parser, $(wc -l < "$work/blood") from Blood"
if cmp -s "$work/php" "$work/blood"; then
  echo "identical"
  rm -r "$work"
else
  echo "different: compare $work/php with $work/blood"
  exit 1
fi
