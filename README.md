<img src="assets/icon.svg" width="64" height="64" alt="">

# BloodPress

WordPress 6.9 and 7.x, rewritten in [Blood](https://blood-lang.org) on PostgreSQL 18. It serves WordPress's own block editor, site editor and wp-admin scripts unchanged. Everything behind them is native code, and no PHP runs.

It is built for news sites with very large archives: a section of a million articles is one index range scan.

> Blood 0.0.22 is pre-alpha, and its TLS and cryptography are unaudited. Put Caddy, nginx or a CDN in front for HTTPS.

## What it does

- **Admin side:** login, dashboard, lists with Quick Edit, media library, block editor, site editor and settings. Classic blocks can be edited too.
- **REST API:** `wp/v2`, batch requests, JWT, application passwords, oEmbed and Site Health.
- **Public pages:** block themes rendered as WordPress renders them, a built-in news theme, feeds, sitemaps and a page cache.
- **Headless:** one request returns everything a page shows, for Astro or any other frontend. See [docs/ASTRO_API.md](docs/ASTRO_API.md).
- **Search:** PostgreSQL full-text search that ignores case and accents and forgives typing errors, with special care for Greek. Elasticsearch 8 is optional.
- **Plugins in Blood:** a site adds tables, post types, routes, admin screens, editor blocks and whole themes from its own repository. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md#plugins).
- **PHP Plugin Converter:** `bloodpress convert-plugin <plugin-dir>` scans an existing WordPress PHP plugin (CPTs, taxonomies, REST routes, admin screens, meta boxes, AJAX actions, Gutenberg `block.json`, enqueued assets, shortcodes, and `dbDelta` MySQL tables) and generates a native BloodPress plugin package + PostgreSQL DDL + migration report.

PHP plugins and themes do not run directly; convert them with `bloodpress convert-plugin`. An earlier attempt to compile PHP to Blood is on the branch `archive/php-compiler`.

## Packages

| Package | What is in it |
| --- | --- |
| `bp_core` | Types, JSON (`J`/`JKind`), typed `HtmlBuf`, `Secrets`, `Mail`, `Storage`, passwords, cookies, nonces, JWT, roles, text formatting, post type registry |
| `bp_db` | `Database` & `ObjectCache` services, PostgreSQL pool and queries, Redis cache, `DbMail`, installer |
| `bp_blocks` | Block parser, block registry, server-side rendering, `theme.json`, shortcodes |
| `bp_rest` | The REST API (`RestSpecs` loaded from `data/specs/`) and `PluginResponse` |
| `bp_search` | `Search` service for PostgreSQL full-text/trigram and Elasticsearch 8 |
| `bp_admin` | wp-admin, typed admin components, Gutenberg & Site Editor, `admin-ajax.php`, uploads |
| `bp_front` | Router, `PageStore` cache, themes, headless route API, feeds, sitemaps |
| `bp_convert` | WordPress PHP-to-BloodPress plugin analyzer, MySQL-to-PostgreSQL DDL translator, and code generator |
| `bp_server` | HTTP server, composable boot API, and command line (`serve`, `init-db`, `seed-news`, `es-reindex`, `convert-plugin`) |

## Try it with Docker

```sh
cp .env.example .env      # then set DB_PASSWORD
docker compose up -d --build
docker compose logs bloodpress
```

The log shows the administrator's password. The site is at <http://localhost>. [docs/DEPLOY.md](docs/DEPLOY.md) has the rest.

## Build it yourself

You need Blood 0.0.22, Clang 16 or later, lld, PostgreSQL 18 and an unpacked WordPress 6.9 or 7.x for its scripts and styles.

```sh
BLOOD_JOBS=8 blood build --release bp.server.main -o build/bloodpress

export DB_HOST=127.0.0.1 DB_USER=bloodpress DB_PASSWORD=bloodpress DB_NAME=bloodpress
export WP_ASSETS_DIR=/path/to/wordpress UPLOADS_DIR=$PWD/data/uploads
./build/bloodpress init-db http://127.0.0.1:8080 admin a-good-password admin@example.com
./build/bloodpress serve
```

`./build/bloodpress help` lists every command and setting. `WP_ASSETS_DIR` must be a real folder, not a symbolic link.

To fill a site for load tests, run `./build/bloodpress seed-news 500000`.

## Bring an existing site

`tools/import-wp-mysql.mjs` copies a WordPress database from a MySQL or MariaDB container. It lists the tables of plugins that it leaves behind.

```sh
node tools/import-wp-mysql.mjs --mysql-container my-mysql --mysql-db wordpress \
  --pg-container my-postgres --pg-db bloodpress --site-url http://127.0.0.1:8080
```

## Tests

The tests use PostgreSQL 18 on port 8473 and two WordPress releases in `data/test`:

```sh
docker run -d --name bloodpress-postgres -p 127.0.0.1:8473:5432 \
  -e POSTGRES_USER=bloodpress -e POSTGRES_PASSWORD=bloodpress -e POSTGRES_DB=bloodpress_native postgres:18-alpine
mkdir -p data/test
for v in 7.2 7.1.5; do
  mkdir data/test/wp-$v
  curl -fsSL https://wordpress.org/wordpress-$v.tar.gz | tar -xz -C data/test/wp-$v --strip-components=1
done

BLOOD_JOBS=8 blood check && BLOOD_JOBS=8 blood test
```

Each test works in a schema of its own and removes it.

| Tool | Does |
| --- | --- |
| `tools/reference-site.sh` | Starts stock WordPress on PHP and MySQL to compare with |
| `tools/compare-pages.mjs`, `tools/compare-screens.mjs` | Compare the HTML and screenshots of two sites |
| `tools/bench.mjs` | Measures both under load |
| `tools/scale-newsroom.mjs` | Grows an imported site to any number of articles, in MySQL and PostgreSQL alike |
| `tools/test-import.mjs` | Tests the importer and `scale-newsroom.mjs` |
