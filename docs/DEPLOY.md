# Deploy BloodPress

This puts BloodPress on one Linux server with Docker.

```
visitor ── Caddy (HTTPS) ── BloodPress ─┬─ PostgreSQL 18
                                        ├─ Redis 7
                                        └─ Elasticsearch 8
```

Only Caddy is open to the internet.

| You need | |
| --- | --- |
| Server | 4 vCPU, 8 GB memory, SSD |
| CPU | x86_64 with AVX2. Check that `grep -c avx2 /proc/cpuinfo` is not 0 |
| System | Linux with Docker Engine and Compose 2.24 or later |
| Ports | 80 and 443 open |

## Start

```sh
git clone https://github.com/ypanagidis/bloodpress.git && cd bloodpress
cp .env.example .env
```

Edit `.env`. These lines matter; the file explains the rest.

| | With a domain | With a bare IP |
| --- | --- | --- |
| `SITE_ADDRESS` | `news.example.com` | `:80` |
| `SITE_URL` | `https://news.example.com` | `http://203.0.113.10` |

- `SITE_URL` must be exactly what visitors type. Links and logins use it.
- Set `DB_PASSWORD` before the first start, for example to the output of `openssl rand -hex 24`.
- Set `ADMIN_PASSWORD`, or read the one that is made from the log.
- `AUTO_SEED_ARTICLES=20000` fills a new site with sample articles.

```sh
docker compose up -d --build
docker compose logs bloodpress
```

With a domain, point its DNS record at the server first. Caddy then gets a certificate from Let's Encrypt.

## Run it

| To | Run |
| --- | --- |
| Follow the log | `docker compose logs -f bloodpress` |
| See how it is | `curl http://localhost/wp-json/bp/v1/status` |
| Update | `git pull && docker compose up -d --build` |
| Fill the search index again | `docker compose exec bloodpress bloodpress es-reindex` |
| Back up the database | `docker compose exec -T postgres sh -c 'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > backup.dump` |
| Stop, keep the data | `docker compose down` |
| Start over, **delete all data** | `docker compose down -v` |

`deploy/postgres.conf` is sized for 8 GB. Its first lines say what to raise on a larger server.

To run without Elasticsearch, set `ELASTICSEARCH_URL=` in `.env`; PostgreSQL then does the searching.

| You see | Do this |
| --- | --- |
| No certificate | DNS must point here and ports 80 and 443 must be open. `docker compose logs caddy` says what failed |
| Links or logins go to `localhost` | Set `SITE_URL`, then `docker compose up -d` |
| `password authentication failed` | `DB_PASSWORD` counts only when the database is first created. Put the old one back, or start over |
| Elasticsearch restarts | Too little memory. Set `ES_JAVA_OPTS=-Xms512m -Xmx512m` |
| `Illegal instruction` | The CPU has no AVX2, or the provider hides it |

## Your own site on BloodPress

Your plugins and theme live in a repository of your own, with BloodPress as a submodule. You never change BloodPress itself.

```sh
mkdir my-site && cd my-site && git init
git submodule add https://github.com/ypanagidis/bloodpress.git
cp bloodpress/package.lock .
```

```
my-site/
  workspace.blood
  package.lock
  site/package.blood
  site/main.blood
  bloodpress/            the submodule
```

`workspace.blood`:

```blood
Workspace {
    members: ["site", "bloodpress/packages/*"]
    grants: [
        Grant { via: ["http", "schedule"], caps: [.Clock] }
        Grant { via: ["http", "tls"], caps: [.Fs] }
        Grant { via: ["http", "tls.io"], caps: [.Fs, .Net] }
    ]
    toolchain: "0.0.22"
}
```

`site/package.blood`:

```blood
Package {
    name: "my.site"
    entry: "my.site.main"
    caps: [.Clock, .Env, .Fs, .Net, .Process, .Random, .Scheduler, .Stdio]
    deps: [
        Dep { name: "bp.core", caps: [.Clock, .Fs, .Random] }
        Dep { name: "bp.db", caps: [.Clock, .Fs, .Net, .Random] }
        Dep { name: "bp.admin", caps: [.Clock, .Fs, .Net, .Process, .Random, .Scheduler] }
        Dep { name: "bp.front", caps: [.Clock, .Fs, .Net, .Process, .Random, .Scheduler] }
        Dep { name: "bp.server", caps: [.Clock, .Env, .Fs, .Net, .Process, .Random, .Scheduler, .Stdio] }
        Dep { name: "http", source: .Blood, caps: [.Clock, .Fs, .Net, .Process, .Random, .Scheduler] }
    ]
}
```

`site/main.blood` is a small plugin that sends old addresses to new ones. Editors write them under Tools, and there is a post type for events as well:

```blood
namespace my.site

priv fn my_schemas() -> Vec<str> {
    ["CREATE TABLE IF NOT EXISTS my_redirects (source TEXT PRIMARY KEY, target TEXT NOT NULL)"]
}

pub fn main() -> u8 {
    provide { std.sys.Host, std.tasks.PoolTasks } {
        let args = std.os.args()
        if bp.server.run_cli(args, my_schemas()) is .Some(code) { return code }
        let .Some(r) = bp.server.boot_from_env() else { return 1 }
        let bp.server.BootResources { config, secrets, db, cache, pages } = move r
        let es = config.es.clone()
        let plugin_secrets = config.plugin_secrets.clone()
        let uploads_dir = config.uploads_dir.clone()
        provide {
            bp.core.Secrets.FromKeys(secrets, plugin_secrets),
            bp.core.Storage.LocalDisk(uploads_dir),
            bp.db.Database.Postgres(move db),
            bp.db.ObjectCache.Live(move cache),
            bp.front.PageStore.Memory(move pages),
        } {
            provide { bp.db.DbMail, bp.search.Search.Elasticsearch(es) } {
                provide { bp.server.SitePlugins.Mine, bp.admin.AdminPlugins.Mine, bp.front.FrontPlugins.Mine, bp.front.BlockPlugins.None } {
                    bp.server.serve_ready(config)
                }
            }
        }
    }
}

/// A table for redirects, and a post type.
layer bp.server.SitePlugins.Mine: bp.server.SitePlugins {
    fn extra_schemas() -> Vec<str> { my_schemas() }

    fn register_types(mut reg: bp.core.SiteRegistry) {
        reg.register_post_type(bp.core.PostTypeDef { slug: "event", name: "Events", singular_name: "Event", has_archive: true, menu_icon: "dashicons-calendar", supports: ["title", "editor"] })
    }
}

/// A screen where editors write the redirects.
layer bp.admin.AdminPlugins.Mine: bp.admin.AdminPlugins needs { bp.server.SiteServices } {
    fn plugins_list() -> Vec<bp.admin.PluginDescriptor> { [bp.admin.PluginDescriptor { file: "redirects/redirects.php", name: "Redirects", description: "Sends old addresses to new ones.", always_on: true }] }

    fn admin_menu_items(_env: bp.admin.AdminEnv, _c: bp.admin.AdminCtx) -> Vec<bp.admin.AdminMenuItem> { [bp.admin.AdminMenuItem { slug: "redirects", title: "Redirects", parent: "tools.php" }] }

    fn handle_admin_page(env: bp.admin.AdminEnv, c: bp.admin.AdminCtx, page: str) -> Option<http.Response> fails { bp.core.BpError } {
        if page != "redirects" { return .None }
        if bp.admin.is_post(c) {
            bp.admin.need_nonce(env, c, "redirects")?
            let _ = bp.db.Database.exec("INSERT INTO my_redirects VALUES ($1, $2) ON CONFLICT (source) DO UPDATE SET target = EXCLUDED.target", [bp.db.p_str(bp.admin.post_arg(c, "source")), bp.db.p_str(bp.admin.post_arg(c, "target"))], 0)?
        }
        let b = bp.core.HtmlBuf.new()
        b.open("form", [("method", "post")])
        b.raw(bp.admin.nonce_field(env, c, "redirects", "_wpnonce"))
        b.void_el("input", [("name", "source"), ("placeholder", "/old/")])
        b.raw(" ")
        b.void_el("input", [("name", "target"), ("placeholder", "/new/")])
        b.raw(" ")
        b.el_text("button", [("class", "button button-primary")], "Save")
        b.close("form")
        .Some(bp.admin.render_admin_page(env, c, bp.admin.plugin_page(c, "Redirects", b.into_str())))
    }
}

/// The redirects themselves.
layer bp.front.FrontPlugins.Mine: bp.front.FrontPlugins needs { bp.server.SiteServices } {
    fn handle_front(_env: bp.front.FrontEnv, req: bp.front.FrontReq) -> Option<bp.front.FrontAnswer> fails { bp.core.BpError } {
        let res = bp.db.Database.query("SELECT target FROM my_redirects WHERE source = $1", [bp.db.p_str(req.path)], 0)?
        if res.rows.is_empty() { return .None }
        .Some(bp.front.FrontAnswer.redirect(bp.db.col_str(res.rows[0], 0), 301))
    }
}
```

Build and run it like BloodPress, with the same commands and settings:

```sh
BLOOD_JOBS=8 blood build --release my.site.main -o build/my-site
export SCHEMA_DIR=bloodpress/schema WP_ASSETS_DIR=/path/to/wordpress DB_HOST=127.0.0.1 DB_PASSWORD=...
./build/my-site init-db http://127.0.0.1:8080 admin a-good-password admin@example.com
./build/my-site serve
```

[ARCHITECTURE.md](ARCHITECTURE.md#plugins) lists all hooks.

### Its themes and plugins' files

Scripts and styles of a site can be beside WordPress, as [Bedrock](https://roots.io/bedrock/) has them. When `WP_ASSETS_DIR` ends in `/wp` and the active theme is in `../app/themes`, BloodPress finds `app/themes`, `app/plugins` and `app/mu-plugins` by itself. Anywhere else, set `THEME_DIR` and `PLUGINS_DIR`. Their files are then at `/app/...` and `/wp-content/...`.

### Its image

Build the image of BloodPress first, with `docker compose build bloodpress`. Yours replaces only the program:

```dockerfile
FROM ubuntu:24.04 AS builder
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates clang curl git lld
ADD https://github.com/anomalyco/blood/releases/download/v0.0.22/blood-0.0.22-linux-x86_64.tar.gz /tmp/
RUN mkdir -p /opt/blood && tar -xzf /tmp/blood-0.0.22-linux-x86_64.tar.gz -C /opt/blood
WORKDIR /src
COPY . .
RUN /opt/blood/blood pkg fetch && BLOOD_JOBS=4 /opt/blood/blood build --release my.site.main -o /out/my-site

FROM bloodpress:latest
COPY --from=builder /out/my-site /usr/local/bin/bloodpress
```

Then set `BLOODPRESS_IMAGE` in `.env` to its name.

## A headless frontend

A frontend such as Astro renders the public pages from [the route API](ASTRO_API.md), and editors keep wp-admin. Add it in a `docker-compose.override.yml`, which Compose reads by itself:

```yaml
services:
  astro:
    build: ../my-frontend
    restart: unless-stopped
    environment:
      HOST: 0.0.0.0
      PORT: "4321"
      BLOODPRESS_URL: http://bloodpress:8080
    depends_on:
      bloodpress: { condition: service_healthy }
```

Set `FRONTEND_UPSTREAM=astro:4321` in `.env` and run `docker compose up -d`. Caddy sends the addresses of WordPress, such as `/wp-admin/`, `/wp-json/`, feeds and uploads, to BloodPress and everything else to the frontend.
