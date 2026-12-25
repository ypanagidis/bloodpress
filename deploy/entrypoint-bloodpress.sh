#!/usr/bin/env bash
# Starts BloodPress in its container. On an empty database it first creates the site, and on request
# adds sample articles and fills Elasticsearch. Every step looks before it acts, so restarts are safe.
#
# Besides the settings of `bloodpress help` this reads:
#   ADMIN_USER ADMIN_PASSWORD ADMIN_EMAIL   the first administrator; without a password one is made
#                                           and printed in this log once
#   AUTO_SEED_ARTICLES=N                    add N sample articles to a site with fewer than 10 posts
#   AUTO_ES_REINDEX=1                       fill the Elasticsearch index in the background when empty
#   DB_WAIT_SECONDS=60                      how long to wait for PostgreSQL
set -euo pipefail

log() { printf 'entrypoint: %s\n' "$*"; }
die() { printf 'entrypoint: %s\n' "$*" >&2; exit 1; }

# `docker run IMAGE bloodpress --version`, `... IMAGE seed-news 1000` and `... IMAGE bash` all work.
if [ "${1:-}" = bloodpress ]; then shift; fi
case "${1:-serve}" in
  serve) ;;
  init-db | seed-news | es-reindex | help | version | -*) exec bloodpress "$@" ;;
  *) exec "$@" ;;
esac

export PGHOST="${DB_HOST:-127.0.0.1}" PGPORT="${DB_PORT:-5432}" PGUSER="${DB_USER:-bloodpress}"
export PGPASSWORD="${DB_PASSWORD-bloodpress}" PGDATABASE="${DB_NAME:-bloodpress_native}"
export PGCONNECT_TIMEOUT=5
SCHEMA="${DB_SCHEMA:-public}"

# The schema name comes in as a variable of psql, which quotes it.
sql() { psql -XAtq -v ON_ERROR_STOP=1 -v schema="$SCHEMA"; }

wait_for_database() {
  local deadline=$((SECONDS + ${DB_WAIT_SECONDS:-60}))
  until echo 'SELECT 1' | sql >/dev/null 2>/tmp/db-error; do
    if [ "$SECONDS" -ge "$deadline" ]; then
      die "cannot use PostgreSQL at $PGHOST:$PGPORT/$PGDATABASE: $(cat /tmp/db-error)"
    fi
    sleep 1
  done
}

has_site() {
  [ "$(echo "SELECT to_regclass(format('%I.bp_posts', :'schema')) IS NOT NULL" | sql)" = t ]
}

create_site() {
  local user="${ADMIN_USER:-admin}" password="${ADMIN_PASSWORD:-}" made=0
  if [ -z "$password" ]; then
    password="$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')"
    made=1
  fi
  log "first start: creating the site"
  bloodpress init-db "${SITE_URL:-http://localhost}" "$user" "$password" "${ADMIN_EMAIL:-admin@example.com}"
  if [ "$made" = 1 ]; then
    log "administrator \"$user\" has the password $password (shown only this once)"
  fi
}

seed_articles() {
  local wanted="${AUTO_SEED_ARTICLES:-0}" have
  [[ "$wanted" =~ ^[0-9]+$ ]] || die "AUTO_SEED_ARTICLES must be a number, not \"$wanted\""
  [ "$wanted" -gt 0 ] || return 0
  # Counts to 10 at most, which is quick on a site of any size.
  have="$(echo 'SELECT count(*) FROM (SELECT 1 FROM :"schema".bp_posts LIMIT 10) AS few' | sql)"
  if [ "$have" -ge 10 ]; then return 0; fi
  log "adding $wanted sample articles"
  bloodpress seed-news "$wanted"
}

es() {
  local auth=()
  if [ -n "${ELASTICSEARCH_API_KEY:-}" ]; then
    auth=(-H "Authorization: ApiKey $ELASTICSEARCH_API_KEY")
  elif [ -n "${ELASTICSEARCH_USER:-}" ]; then
    auth=(-u "$ELASTICSEARCH_USER:${ELASTICSEARCH_PASSWORD:-}")
  fi
  curl -s --max-time 10 "${auth[@]}" "$@"
}

# Never stops the server from starting: without an index, search falls back to PostgreSQL.
fill_search_index() {
  local url="${ELASTICSEARCH_URL:-${EP_HOST:-}}" index="${ELASTICSEARCH_INDEX:-bloodpress_posts}" answer count
  if [ -z "$url" ] || [ "${AUTO_ES_REINDEX:-0}" != 1 ]; then return 0; fi
  if [[ "$(bloodpress help)" != *es-reindex* ]]; then
    log "this build of bloodpress has no es-reindex; search uses PostgreSQL"
    return 0
  fi
  if ! answer="$(es "${url%/}/$index/_count")"; then
    log "Elasticsearch does not answer at ${url##*@}; skipping es-reindex"
    return 0
  fi
  # A missing index answers with an error and no count.
  count="$(printf '%s' "$answer" | sed -nE 's/.*"count":([0-9]+).*/\1/p')"
  if [ "${count:-0}" -gt 0 ]; then
    log "the search index $index has $count documents already"
    return 0
  fi
  log "filling the search index $index in the background"
  # The extra subshell hands the job to tini, so that bloodpress never has to collect it.
  ( { bloodpress es-reindex && log "the search index is ready" || log "es-reindex failed; run it again with: bloodpress es-reindex"; } & )
}

wait_for_database
if ! has_site; then create_site; fi
seed_articles
fill_search_index

exec bloodpress serve
