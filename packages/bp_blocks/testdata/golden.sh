#!/bin/sh
# Rewrites the files here from the reference site that tools/reference-site.sh starts.
# usage: packages/bp_blocks/testdata/golden.sh [CONTAINER]
set -eu
web=${1:-bloodpress-reference-web}
here=$(CDPATH='' cd -- "$(dirname "$0")" && pwd)
script=/tmp/bp_blocks_golden.php
docker exec -i "$web" sh -c "cat > $script" < "$here/golden.php"
trap 'docker exec "$web" rm -f $script' EXIT
run() { docker exec "$web" php -d display_errors=stderr "$script" "$@"; }
# The parts do not depend on each other, so they run side by side.
pids=
for what in context parse defs shortcodes php; do run "$what" > "$here/$what.json" & pids="$pids $!"; done
run corpus > "$here/corpus.txt" & pids="$pids $!"
for theme in ipsum twentytwentyfive twentytwentyfour twentytwentythree; do
  { run css "$theme" > "$here/$theme.css" && run settings "$theme" > "$here/$theme.settings.json"; } & pids="$pids $!"
done
for pid in $pids; do wait "$pid"; done
# One process per case, because WordPress numbers generated class names per request; eight at a time.
# The numbers in front put the cases back in order.
docker exec "$web" sh -c "php $script render-list | cat -n | xargs -P 8 -d '\n' -I{} sh -c 'n=\$(echo \"\$1\" | cut -f1 | tr -d \" \"); printf \"%s\t%s\n\" \"\$n\" \"\$(php -d display_errors=stderr $script render \"\$(echo \"\$1\" | cut -f2-)\")\"' _ {}" | sort -n | cut -f2- > "$here/render.jsonl"
