# Architecture

BloodPress answers the requests of WordPress's own scripts and themes without PHP. It targets WordPress 6.9 to 7.2 and takes the scripts, styles, blocks and themes from an unpacked WordPress release (`WP_ASSETS_DIR`).

```
bp_server ─┬─ bp_admin ── bp_rest ─┐
           ├─ bp_front ── bp_search ┼─ bp_blocks ── bp_core
           └────────────────────────┴─ bp_db ────── bp_core
```

- One process has any number of workers. Cached pages are answered on the thread that reads the sockets.
- A loaded site (`bp.server.AppState`) never changes. After a change of settings a new one takes its place, and requests that are running keep the old one.
- Public pages stay in the page cache until something they show changes. Every page is stored with tags such as `post:5` and `term:3`, and a write makes those tags stale.
- Reads of the database are cached in the process and, when there is one, in Redis.

## Database

`schema/001_core.sql` holds everything. It differs from WordPress's tables where a large archive needs it:

- Revisions and edit locks have tables of their own, `bp_post_revisions` and `bp_post_locks`, so `bp_posts` stays small.
- `bp_term_feed` repeats type, status and date for each term of a post. An archive is one range scan of its index, however many articles there are.
- `bp_post_status_counts`, `bp_post_author_counts` and `bp_post_month_counts` hold totals, kept up to date in the transaction of each write.
- `bp_norm_text()` drops case and accents and folds the final sigma. Titles and excerpts have full-text and trigram indexes on its result.
- Lists and maps that WordPress stores as serialized PHP are JSON.

# Plugins

A site can add its own code without a change to BloodPress. Hooks are Blood services with a default for every operation. A site writes layers with the operations it wants and starts the server with them. There are four services:

| Service | For |
| --- | --- |
| `bp.server.SitePlugins` | Tables, post types, REST routes, what happens after a write, background work |
| `bp.admin.AdminPlugins` | `plugins.php`, menus and screens, Ajax, the block editor |
| `bp.front.FrontPlugins` | Public addresses, themes in Blood, the route API, the `<head>` |
| `bp.front.BlockPlugins` | Blocks rendered on the server |

`bp.server.NoPlugins` is a bundle of the four defaults, and `bp.server.Plugins` names the four services in a `needs`. [DEPLOY.md](DEPLOY.md#your-own-site-on-bloodpress) has a whole site to start from.

All four are `shareable`: every worker calls the same layer at once. Keep state in a `let` of the layer, as an `Atomic` or `Mutex`. When two layers share state, give each a `Shared` handle. A layer that reads the database or the clock says `needs { bp.server.SiteIo }`.

## Site

```blood
pub shareable service bp.server.SitePlugins {
    fn extra_schemas() -> Vec<str>
    fn register_types(mut reg: bp.core.SiteRegistry)
    fn handle_rest(env: AppState, method: str, path: str, query: str, headers: [(str, str)], body: [u8]) -> Option<http.Response>
    fn on_post_write(db: bp.db.Db, before: Option<bp.core.Post>, after: Option<bp.core.Post>) fails { bp.core.BpError }
    fn on_tick(db: bp.db.Db, site: bp.core.SiteConfig) fails { bp.core.BpError }
}
```

- `extra_schemas()` runs in one transaction, in `init-db` and at every start. Write statements that can run again, such as `CREATE TABLE IF NOT EXISTS`.
- `register_types()` also takes capabilities: `reg.register_role_cap("editor", "manage_layouts")`. A taxonomy with `rewrite_slug: "/"` has its terms right below the home page.
- `handle_rest()` gets `/acme/v1/things` for `/wp-json/acme/v1/things`. Ask `bp.rest.authenticate(env.admin.rest, headers, query, bp.server.is_secure(headers), true)` who is asking.
- `on_post_write()` covers the REST API, batch requests and the admin screens. `before` is `.None` for a new post and `after` for a deleted one.
- `on_tick()` runs every ten seconds in one thread, and once more when the server stops.

A successful write by a plugin empties the page cache. Say what changed to keep more of it: `bp.server.with_change(response, .Nothing)`, `.Comments { post }`, `.Posts { ids }` or `.Everything`. `.Posts` also brings the search index up to date.

Keys for a plugin come from the environment: `PLUGIN_SECRET_WIRE=...` is `env.config.plugin_secrets.lookup("wire")`, and the same in `SiteConfig.plugin_secrets`.

## Admin

```blood
pub shareable service bp.admin.AdminPlugins {
    fn plugins_list() -> Vec<PluginDescriptor>
    fn admin_menu_items(env: AdminEnv, c: AdminCtx) -> Vec<AdminMenuItem>
    fn handle_admin_page(env: AdminEnv, c: AdminCtx, page: str) -> Option<http.Response> fails { bp.core.BpError }
    fn handle_ajax(env: AdminEnv, c: AdminCtx, action: str) -> Option<http.Response> fails { bp.core.BpError }
    fn editor_assets(env: AdminEnv, c: AdminCtx, post: bp.core.Post) -> EditorPluginAssets fails { bp.core.BpError }
    fn editor_metaboxes(env: AdminEnv, c: AdminCtx, post: bp.core.Post) -> Vec<EditorMetaBox> fails { bp.core.BpError }
    fn save_metaboxes(env: AdminEnv, c: AdminCtx, post: bp.core.Post) fails { bp.core.BpError }
}
```

- A screen is `render_admin_page(env, c, plugin_page(c, "Title", html))`. For pages in the menu, the capability has been checked; check nonces with `need_nonce()`.
- `handle_ajax()` comes before WordPress's own actions, and also for visitors, whose `c.user.id` is 0.
- `EditorPluginAssets` has scripts, styles, inline scripts, block definitions, editor settings, toolbars of the Classic block, and the layout of classic themes. `bundle_facts()` reads the `index.asset.php` that `wp-scripts` writes.
- Before `save_metaboxes()` the nonce of the form and the right to edit the post have been checked.

`packages/bp_admin/plugins.blood` describes every field, and `admin_plugins_tests.blood` uses each hook.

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
- `FrontAnswer.tags` say what a page shows, so that it is made anew when that changes. `keep: false` leaves it out of the page cache. The key of that cache has the path and only the parameters WordPress knows, so do not keep a page that depends on another one.
- For a theme in Blood, `resolve()` finds what an address shows, `load_page()` loads it and `render_article_html()` renders the text of a post. `list_posts()`, `post_url()`, `term_url()`, `load_facts()` and the lists of `kept.blood` are public as well.
- `handle_route_api()` answers [the route API](ASTRO_API.md) with a document of its own. It does not know the redirects of `handle_front()`; answer those addresses with `redirect_document()`.
- `render_seo_head()` replaces the title, robots, description and canonical link that WordPress writes, in pages and in the `seo` of the route API.
- `page_slots()` puts HTML at the end of the head, after the header, before and after the content, before the footer, and in place of the comments. It works in block themes and in the news theme.

# Working on BloodPress

- No `unsafe`.
- A trap such as an index out of bounds ends the whole server, so read input with `get_view`, `get_cloned` and the parsers of `std.num`.
- `BLOOD_JOBS=8` is enough; more jobs need much more memory and are hardly faster.
- [README.md](../README.md#tests) says what the tests need. Compare with real WordPress before you decide how something should behave: `tools/reference-site.sh` starts one.
