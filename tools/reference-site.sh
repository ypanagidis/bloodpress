#!/bin/sh
# Starts stock WordPress on PHP and MySQL as the reference to compare BloodPress with.
# It listens on 127.0.0.1:8472 only. REFERENCE_NAME and REFERENCE_PORT start a second one beside it. The login is admin / reference, for this throwaway site.
# usage: tools/reference-site.sh start WORDPRESS_DIR | queries OUT_FILE | stop
set -eu
net=${REFERENCE_NAME:-bloodpress-reference}
port=${REFERENCE_PORT:-8472}
db=$net-db
web=$net-web
site=http://127.0.0.1:$port

wait_for() {
  tries=0
  until "$@" >/dev/null 2>&1; do
    tries=$((tries + 1))
    [ "$tries" -lt 60 ] || { echo "timed out: $*" >&2; exit 1; }
    sleep 1
  done
}

sql() { docker exec -i "$db" mysql -h127.0.0.1 -uroot -preference --default-character-set=utf8mb4 -N "$@" 2>/dev/null; }

case "${1:-}" in
start)
  source=$(CDPATH='' cd -- "$2" && pwd)
  docker network create "$net" >/dev/null
  # The log holds each query in full. It is a table so that queries with line breaks stay whole.
  docker run -d --name "$db" --network "$net" --network-alias db \
    -e MYSQL_ROOT_PASSWORD=reference -e MYSQL_DATABASE=wordpress mysql:8.0 \
    --log-output=TABLE --general-log=0 --skip-log-bin >/dev/null
  # It listens on the same port inside, because WordPress makes requests to its own address.
  # The image brings PHP with mysqli and gd. The WordPress it serves is our checkout, copied in.
  docker run -d --name "$web" --network "$net" -p "127.0.0.1:$port:$port" -e PORT="$port" \
    -e WORDPRESS_DB_HOST=db -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=reference -e WORDPRESS_DB_NAME=wordpress \
    -v "$source":/reference:ro --entrypoint sh wordpress:php8.4-apache \
    -c 'sed -i "s/80/$PORT/" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf && cp -r /reference/. /var/www/html/ && rm -rf /var/www/html/.git /var/www/html/wp-config.php && chown -R www-data:www-data /var/www/html && exec docker-entrypoint.sh apache2-foreground' >/dev/null
  wait_for sql -e 'SELECT 1'
  wait_for curl -fsS -o /dev/null "$site/wp-admin/install.php"
  sql -e 'SET GLOBAL general_log = 1'
  curl -fsS -o /dev/null "$site/wp-admin/install.php?step=2" \
    --data-urlencode 'weblog_title=Reference' --data-urlencode 'user_name=admin' \
    --data-urlencode 'admin_password=reference' --data-urlencode 'admin_password2=reference' \
    --data-urlencode 'pw_weak=1' --data-urlencode 'admin_email=admin@example.com'
  echo "$site is ready, version $(curl -fsS "$site/?feed=rss2" | sed -n 's/.*<generator>.*v=\(.*\)<.*/\1/p')"
  ;;
queries)
  sql wordpress -e "SET GLOBAL general_log = 0; SELECT thread_id, TO_BASE64(argument) FROM mysql.general_log WHERE command_type = 'Query' AND user_host NOT LIKE '%[127.0.0.1]' AND user_host NOT LIKE '%.1]' ORDER BY event_time" \
    | sed 's/\\n//g' > "$2"
  sql -e 'SET GLOBAL general_log = 1'
  wc -l "$2"
  ;;
stop)
  docker rm -f -v "$web" "$db" >/dev/null
  docker network rm "$net" >/dev/null
  ;;
*)
  echo "usage: $0 start WORDPRESS_DIR | queries OUT_FILE | stop" >&2
  exit 2
  ;;
esac
