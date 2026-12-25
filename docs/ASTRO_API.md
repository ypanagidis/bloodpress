# The route API for headless frontends

`GET /wp-json/bp/v1/route` returns everything one page of the site shows as one JSON document. A frontend such as Astro asks once per page.

```
GET /wp-json/bp/v1/route?path=/category/world/&query=paged%3D2
```

| Parameter | |
| --- | --- |
| `path` | The path of the page, `/` without it |
| `query` | Its query string without `?`, URL-encoded: `s=word`, `paged=2` |

Addresses of the site itself come without a host. Texts are plain, without HTML entities; only `content_html`, `content_css` and `comments_html` hold markup. Only published content is ever in an answer.

## Kinds

Every document has `kind`, `status`, `epoch`, `seo` and `chrome`, and one member that depends on `kind`:

| `kind` | `status` | Member | Page |
| --- | --- | --- | --- |
| `home` | 200 | `sections` | The front page |
| `single`, `page` | 200 | `article` | A post of any type, or a page |
| `category`, `tag`, `author` | 200 | `archive` | Their archives |
| `archive` | 200 | `archive` | Archives of other taxonomies, post types, dates and the posts page |
| `search` | 200 | `search` | `?s=` |
| `redirect` | 301, 302 | `redirect` | The page is elsewhere |
| `not_found` | 404, 410 | | No such page |

The HTTP status is 200 for all of these; send the document's `status` to your visitor. Only a failure of the server itself has another HTTP status, 500 or 503.

## Members

```jsonc
"seo": {
  "title": "World – The Daily", "description": "", "canonical": "https://news.example.com/category/world/",
  "robots": "max-image-preview:large", "og_title": "", "og_description": "", "og_image": "", "og_type": "website", "json_ld": "{...}"
}

"chrome": {
  "site_name": "The Daily", "tagline": "", "theme_assets_base": "/wp-content/themes/daily/assets",
  "nav": [{ "label": "World", "url": "/category/world/", "children": [] }],   // the main categories
  "footer_links": [{ "label": "About", "url": "/about/" }]                    // the pages at the top level
}

"sections": [{ "id": "hero", "template": "hero", "title": "", "link": "", "posts": [CARD] }]
// Then { "id": "section-1", "template": "category", ... }. No article is there twice.

"article": {
  "id": 5, "post_type": "post", "title": "", "subtitle": "", "excerpt": "", "slug": "", "url": "",
  "date": "25/12/2026 12:00", "date_iso": "2026-12-25T12:00:00", "modified_iso": "2026-12-25T12:30:00",   // local time
  "reading_time": 3, "category": TERM, "authors": [AUTHOR], "image": IMAGE,
  "is_breaking": false, "is_live": false, "comment_count": 0,
  "content_html": "<p>…</p>", "content_css": "", "tags": [TERM],
  "related": [CARD], "latest": [CARD], "most_commented": [CARD],
  "comments_enabled": true, "comments_html": ""
}

"archive": {
  "title": "World", "slug": "world", "taxonomy": "category", "description": "", "children": [TERM],
  "posts": [CARD], "latest": [CARD], "page": 1, "total": 135, "total_pages": 7
}

"search": { "query": "word", "posts": [CARD], "page": 1, "total": 12, "total_pages": 1 }

"redirect": { "location": "/category/world/", "status": 301 }
```

The shared shapes:

```jsonc
CARD   { "id", "title", "subtitle", "excerpt", "slug", "url", "date", "date_iso", "post_type", "category": TERM, "authors": [AUTHOR], "image": IMAGE, "is_breaking", "is_live", "comment_count" }
TERM   { "id": 7, "name": "World", "slug": "world", "url": "/category/world/" }     // id 0 when there is none
AUTHOR { "name", "slug", "url", "avatar" }
IMAGE  { "url", "alt", "caption", "credits" }                                       // url "" when there is none
```

`subtitle`, `is_breaking`, `is_live`, `reading_time` and the `credits` of a picture come from post meta: `subtitle`, `is_breaking`, `is_live`, `reading_time` and `image_credits`.

## Caching

- `X-BP-Cache-Epoch`, also `epoch` in the document, is a number that only goes up. It changes whenever something is published or a setting is saved. When it does, drop what you have kept.
- `Cache-Control` allows shared caches 30 seconds.
- `X-BP-Bypass-Cache: 1` in a request makes the answer anew.

A comment changes the article's own document without moving the epoch.

## Your own documents

A site that needs more, such as sections that editors arrange, writes [`FrontPlugins.handle_route_api()`](ARCHITECTURE.md#public-pages). BloodPress keeps and sends its documents like its own.

`FrontPlugins.render_seo_head()` changes `seo` for every page: BloodPress reads the members from the HTML it returns.

## An Astro page

```astro
---
// src/pages/[...path].astro, with `output: "server"`
const api = import.meta.env.BLOODPRESS_URL ?? "http://127.0.0.1:8080";
const ask = new URLSearchParams({ path: Astro.url.pathname, query: Astro.url.searchParams.toString() });
const res = await fetch(`${api}/wp-json/bp/v1/route?${ask}`);
if (!res.ok) return new Response("The site is having trouble", { status: 503 });
const page = await res.json();
if (page.kind === "redirect") return Astro.redirect(page.redirect.location, page.redirect.status);
Astro.response.status = page.status;
---
<html lang="en">
  <head>
    <title>{page.seo.title}</title>
    <meta name="description" content={page.seo.description} />
    <meta name="robots" content={page.seo.robots} />
    {page.seo.canonical && <link rel="canonical" href={page.seo.canonical} />}
    {page.seo.json_ld && <script is:inline type="application/ld+json" set:html={page.seo.json_ld} />}
  </head>
  <body>
    <nav>{page.chrome.nav.map((n) => <a href={n.url}>{n.label}</a>)}</nav>
    {page.sections?.map((s) => <section><h2>{s.title}</h2>{s.posts.map((p) => <a href={p.url}>{p.title}</a>)}</section>)}
    {page.article && <article><h1>{page.article.title}</h1><Fragment set:html={page.article.content_html} /></article>}
    {(page.archive ?? page.search)?.posts.map((p) => <a href={p.url}>{p.title}</a>)}
    {page.kind === "not_found" && <h1>Not found</h1>}
  </body>
</html>
```

[DEPLOY.md](DEPLOY.md#a-headless-frontend) puts such a frontend in front of the site.
