# Architecture

BloodPress answers the requests of WordPress's own scripts and themes without PHP. It targets WordPress 6.9 to 7.2 and takes the scripts, styles, blocks and themes from an unpacked WordPress release (`WP_ASSETS_DIR`).

```
bp_server ─┬─ bp_admin ── bp_rest ─┐
           ├─ bp_front ── bp_search ┼─ bp_blocks ── bp_core
           └────────────────────────┴─ bp_db ────── bp_core
```

- One process has any number of workers. Cached pages are answered on the thread that reads the sockets.
- A loaded site (`bp.server.AppState`, `bp.front.FrontEnv`, `bp.admin.AdminEnv`, `bp.rest.RestEnv`) is a pure immutable snapshot with zero connection pools, caches, or secret keys inside it. After a change of settings a new snapshot takes its place and `bp.front.PageStore.purge()` invalidates cached pages and advances the route epoch.
- All runtime infrastructure is modeled as Blood `shareable service` layers composed at boot via `provide { ... }`.

## Core Services

Every stateful resource is injected through Blood's service/layer system (no globals, no hardcoded secrets, and automatic cleanup via `defer` inside owning layers):

| Service | Layers | Responsibility |
| --- | --- | --- |
| `bp.core.Secrets` | `Secrets.FromKeys(keys, plugin_secrets)`, `Secrets.Fixed(keys)` | Auth cookies, nonces, JWT signing, and `PLUGIN_SECRET_*` keys. No default layer — callers must supply keys explicitly. |
| `bp.core.Mail` | `bp.db.DbMail`, `Mail.Noop`, `Mail.Memory(move outbox)` | Outgoing WordPress mail (password resets, email change confirmations, test capture). |
| `bp.core.Storage` | `Storage.LocalDisk(root)`, `Storage.Memory(move files)`, `Storage.Disabled` | Media uploads and attachment file storage with path-traversal protection (`storage_safe_rel`). |
| `bp.db.Database` | `Database.Postgres(move db)`, `Database.Using(db)` | Single unified PostgreSQL 18 pool, transactions, query cache stats, and Redis-backed DB reads. |
| `bp.db.ObjectCache` | `ObjectCache.Live(move cache)`, `ObjectCache.None` | Sharded in-process + optional Redis 7 object cache shared across REST, admin preloading, and front lists. |
| `bp.search.Search` | `Search.Postgres`, `Search.Elasticsearch(cfg)` | Full-text + Greek-normalized trigram search, transparent PostgreSQL fallback on ES I/O errors, and post index sync. |
| `bp.front.PageStore` | `PageStore.Memory(move cache)`, `PageStore.Using(cache)`, `PageStore.Disabled` | Tag-based full-page HTTP cache, pre-gzipped responses, and monotonic route-API cache epoch. |

`bp.server.SiteServices` bundles host I/O (`SiteIo`) with all seven core services.

## Externalized WordPress Specs & Templates

WordPress 7.2 REST route tables, JSON schemas, core entity metadata, built-in block definitions, and client-side Underscore.js templates live outside `.blood` source under `data/specs/` and `data/templates/` and are loaded once at boot (`RestSpecs.load`, `BlockRegistry.builtin_from`, `AssetRegistry.load_with_data`). Set `DATA_DIR` to override auto-discovery (`data/`, `bloodpress/data/`, `/app/data/`).

## HTML & Admin Components

- `bp.core.HtmlBuf` (`packages/bp_core/html.blood`) provides typed, auto-escaping HTML construction (`open`, `close`, `el_text`, `el_raw`, `void_el`, `hidden`, `option`, `link`, `kv`, `flag`). All text and attribute values escape automatically; trusted markup requires explicit `.raw(...)`.
- `packages/bp_admin/components.blood` builds reusable WordPress-compatible admin UI components (`notice`, `notice_text`, form rows, inputs, checkboxes, radios, selects, submit buttons, nonce fields, auth-check dialog, and contextual help) on top of `HtmlBuf`.
- Admin screens are split into focused per-screen modules (`list_table.blood`, `screen_posts.blood`, `screen_media.blood`, `screen_terms.blood`, `screen_comments.blood`, `screen_users.blood`, `screen_dashboard.blood`, `screen_site.blood`, `settings.blood`, `editor.blood`, `editor_preload.blood`, `editor_revisions.blood`, `chrome.blood`, `chrome_assets.blood`).

## Database

`schema/001_core.sql` holds everything. It differs from WordPress's tables where a large archive needs it:

- Revisions and edit locks have tables of their own, `bp_post_revisions` and `bp_post_locks`, so `bp_posts` stays small.
- `bp_term_feed` repeats type, status and date for each term of a post. An archive is one range scan of its index, however many articles there are.
- `bp_post_status_counts`, `bp_post_author_counts` and `bp_post_month_counts` hold totals, kept up to date in the transaction of each write.
- `bp_norm_text()` drops case and accents and folds the final sigma. Titles and excerpts have full-text and trigram indexes on its result.
- Lists and maps that WordPress stores as serialized PHP are JSON.

# Plugins

A site can add its own code without a change to BloodPress. Hooks are Blood services with a default for every operation. A site composes BloodPress's core services and its own plugin layers in `main()`, then calls `bp.server.serve_ready(config)`. There are four plugin services:

| Service | For |
| --- | --- |
| `bp.server.SitePlugins` | Tables, post types, REST routes, what happens after a write, background work |
| `bp.admin.AdminPlugins` | `plugins.php`, menus and screens, Ajax, the block editor |
| `bp.front.FrontPlugins` | Public addresses, themes in Blood, the route API, the `<head>` |
| `bp.front.BlockPlugins` | Blocks rendered on the server |

`bp.server.NoPlugins` is a bundle of the four defaults, and `bp.server.Plugins` names the four services in a `needs`. [DEPLOY.md](DEPLOY.md#your-own-site-on-bloodpress) has a complete site `main.blood` showing service + plugin composition.

All four are `shareable`: every worker calls the same layer at once. Keep mutable state in a `let` of the layer as an `Atomic` or `Mutex`. When two layers share state, give each a `Shared` handle. A plugin layer provided inside `provide { Secrets, Database, ObjectCache, PageStore } { provide { Search } { ... } }` can declare `needs { bp.server.SiteServices }` (or any subset such as `needs { bp.db.Database, bp.db.Io }`).

## Site

```blood
pub shareable service bp.server.SitePlugins {
    fn extra_schemas() -> Vec<str>
    fn register_types(mut reg: bp.core.SiteRegistry)
    fn handle_rest(env: AppState, method: str, path: str, query: str, headers: [(str, str)], body: [u8]) -> Option<bp.rest.PluginResponse>
    fn on_post_write(before: Option<bp.core.Post>, after: Option<bp.core.Post>) fails { bp.core.BpError }
    fn on_tick(site: bp.core.SiteConfig) fails { bp.core.BpError }
}
```

- `extra_schemas()` runs in one transaction in `init-db` (via `bp.server.run_cli(args, schemas)`) and at every start. Write idempotent SQL (`CREATE TABLE IF NOT EXISTS`).
- `register_types()` also takes capabilities: `reg.register_role_cap("editor", "manage_layouts")`. A taxonomy with `rewrite_slug: "/"` has its terms right below the home page.
- `handle_rest()` gets `/acme/v1/things` for `/wp-json/acme/v1/things`. Ask `bp.rest.authenticate(env.admin.rest, headers, query, bp.server.is_secure(headers), true)` who is asking.
- `on_post_write()` covers the REST API, batch requests, and admin screens. `before` is `.None` for a new post and `after` for a deleted one. Use `bp.db.Database.*` directly.
- `on_tick()` runs every ten seconds in one thread, and once more when the server stops.

`handle_rest()` and `AdminPlugins.handle_ajax()` return `Option<bp.rest.PluginResponse>`:
- `bp.rest.PluginResponse.of(response)` uses the default invalidation rule (reads keep the cache; successful writes purge it).
- `bp.rest.PluginResponse.with_change(response, change)` declares an explicit `bp.core.Change`: `.Nothing`, `.Comments { post }`, `.Posts { ids }` (also resyncs external search), or `.Everything`.

Keys for a plugin come from the environment: `PLUGIN_SECRET_WIRE=...` is read via `bp.core.Secrets.plugin_secret("wire")`.

## Admin

```blood
pub shareable service bp.admin.AdminPlugins {
    fn plugins_list() -> Vec<PluginDescriptor>
    fn admin_menu_items(env: AdminEnv, c: AdminCtx) -> Vec<AdminMenuItem>
    fn handle_admin_page(env: AdminEnv, c: AdminCtx, page: str) -> Option<http.Response> fails { bp.core.BpError }
    fn handle_ajax(env: AdminEnv, c: AdminCtx, action: str) -> Option<bp.rest.PluginResponse> fails { bp.core.BpError }
    fn editor_assets(env: AdminEnv, c: AdminCtx, post: bp.core.Post) -> EditorPluginAssets fails { bp.core.BpError }
    fn editor_metaboxes(env: AdminEnv, c: AdminCtx, post: bp.core.Post) -> Vec<EditorMetaBox> fails { bp.core.BpError }
    fn save_metaboxes(env: AdminEnv, c: AdminCtx, post: bp.core.Post) fails { bp.core.BpError }
}
```

- A screen is `render_admin_page(env, c, plugin_page(c, "Title", html))`. For pages in the menu, the capability has been checked; check nonces with `need_nonce()`.
- `handle_ajax()` comes before WordPress's own actions, and also for visitors, whose `c.user.id` is 0.
- `EditorPluginAssets` has scripts, styles, inline scripts, block definitions, editor settings, toolbars of the Classic block, and the layout of classic themes. `bundle_facts()` reads the `index.asset.php` that `wp-scripts` writes.
- Before `save_metaboxes()` the nonce of the form and the right to edit the post have been checked.

`packages/bp_admin/plugins.blood` describes every field, and `admin_plugins_tests.blood` exercises each hook.

## Public pages

```blood
pub shareable service bp.front.FrontPlugins {
    fn handle_front(env: FrontEnv, req: FrontReq) -> Option<FrontAnswer> fails { bp.core.BpError }
    fn handle_route_api(env: FrontEnv, path: str, query: str, bypass_cache: bool) -> Option<str> fails { bp.core.BpError }
    fn render_seo_head(env: FrontEnv, page_kind: str, post: Option<bp.core.Post>, term: Option<bp.core.Term>, info: PageInfo) -> Option<str> fails { bp.core.BpError }
    fn page_slots(env: FrontEnv, info: PageInfo) -> PageSlots fails { bp.core.BpError }
}

pub shareable service bp.front.BlockPlugins {
    fn render_block(env: FrontEnv, info: PageInfo, block: bp.blocks.Block) -> Option<str> fails { bp.core.BpError }
}
```

- `handle_front()` sees every public request that is not in the page cache, forms included. It can answer with a redirect, `ads.txt`, a sitemap, or every page of a theme written in Blood.
- `FrontAnswer.tags` say what a page shows, so that it is made anew when that changes. `keep: false` leaves it out of the page cache.
- For a theme in Blood, `resolve()` finds what an address shows, `load_page()` loads it, and `render_article_html()` renders the text of a post. `list_posts()`, `post_url()`, `term_url()`, `load_facts()`, `route_epoch()`, and the lists of `kept.blood` are public as well.
- `handle_route_api()` answers [the route API](ASTRO_API.md) with a document of its own. Answer redirects with `redirect_document()`.
- `render_seo_head()` replaces the title, robots, description and canonical link that WordPress writes, in pages and in the `seo` of the route API.
- `page_slots()` puts HTML at the end of the head, after the header, before and after the content, before the footer, and in place of the comments. It works in block themes and in the news theme.

## Converting PHP Plugins

Run `bloodpress convert-plugin <plugin-dir> [--out=DIR] [--namespace=NS] [--bloodpress-path=PATH]` (`packages/bp_convert/`) to scan a WordPress PHP plugin directory and emit a native BloodPress plugin package (`package.blood`, `plugin.blood`, and a `README.md` migration report) targeting `SitePlugins`, `AdminPlugins`, `FrontPlugins`, and `BlockPlugins`, including automatic MySQL `dbDelta` to PostgreSQL 18 DDL conversion.

# Working on BloodPress

- No `unsafe`.
- A trap such as an index out of bounds ends the whole server, so read input with `get_view`, `get_cloned` and the parsers of `std.num`.
- `BLOOD_JOBS=8` is enough; more jobs need much more memory and are hardly faster.
- [README.md](../README.md#tests) says what the tests need. Compare with real WordPress before you decide how something should behave: `tools/reference-site.sh` starts one.
