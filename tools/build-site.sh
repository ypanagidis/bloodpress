#!/bin/sh
# Turns a WordPress folder, with its plugins and themes, into one server program.
# usage: tools/build-site.sh SITE_DIR OUTPUT [release|dev]
# Needs blood 0.0.22 and clang on PATH. The whole of WordPress takes about 3 minutes and 13 GB for a
# release build, and 95 seconds and 10 GB for a dev one. MEMORY (default 16G) is the most it may take.
set -eu
[ $# -ge 2 ] || { sed -n '2,5s/^# //p' "$0" >&2; exit 2; }
repo=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
site=$(CDPATH='' cd -- "$1" && pwd)
output=$(CDPATH='' cd -- "$(dirname -- "$2")" && pwd)/$(basename -- "$2")
kind=--${3:-release}
[ -f "$site/wp-settings.php" ] || { echo "$site is not a WordPress folder" >&2; exit 1; }
if [ ! -f "$site/wp-config.php" ]; then
  echo "adding a wp-config.php that reads its settings from the environment"
  cp "$repo/templates/wp-config.php" "$site/wp-config.php"
fi

# Each worker of the compiler takes memory, and more than 8 do not make it faster.
cores=$(nproc)
export BLOOD_JOBS="${BLOOD_JOBS:-$((cores < 8 ? cores : 8))}"

# A build must never take the machine down with it.
capped() {
  if command -v systemd-run >/dev/null && systemd-run --user --scope --quiet true 2>/dev/null; then
    systemd-run --user --scope --quiet -p "MemoryMax=${MEMORY:-16G}" -p MemorySwapMax=0 nice -n 19 "$@"
  else
    nice -n 19 "$@"
  fi
}

# One folder for each site, so that a second build only compiles what changed.
work=$repo/build/sites/$(printf '%s' "$site" | cksum | cut -d' ' -f1)
mkdir -p "$work"
(cd "$repo" && capped blood build bloodpress.main -o "$repo/build/bloodpress")
# With the cache of an older build, blood 0.0.22 can stay busy for many minutes in a release build.
if [ "$kind" = --release ]; then rm -rf "$work/.blood"; fi
rm -rf "$work/site" "$work/runtime" "$work/server" "$work/mysql" "$work/syntax"
"$repo/build/bloodpress" convert "$site" "$work/site" "$repo/runtime/prelude" | tee "$work/convert.log"
grep ', first in wp-content/' "$work/site/missing.txt" > "$work/missing.log" || true
if [ -s "$work/missing.log" ]; then
  echo "Plugins and themes also use these, which BloodPress does not have. Code that checks for them first is fine:"
  sed 's/^/  /' "$work/missing.log"
fi
for part in runtime server mysql syntax; do cp -rp "$repo/$part" "$work/$part"; done
cp "$repo"/templates/server/*.blood "$work/site/"
sed 's/members: \[[^]]*\]/members: ["site", "runtime", "server", "mysql", "syntax"]/' "$repo/workspace.blood" > "$work/workspace.blood"
cp "$repo/package.lock" "$work/"
cd "$work"
capped blood build site.main "$kind" -o "$output"
echo "Start it with: DB_HOST=.. DB_PORT=.. DB_USER=.. DB_PASSWORD=.. DB_NAME=.. $output $site 8080"
