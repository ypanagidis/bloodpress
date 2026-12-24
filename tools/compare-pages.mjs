// Fetches the same pages from two WordPress sites and compares them.
// usage: node tools/compare-pages.mjs REFERENCE_URL OTHER_URL USER PASSWORD OUT_DIR [PATH ...]
// Without paths it takes the list below. The pages land in OUT_DIR/reference and OUT_DIR/other.
// ROOTS=/var/www/html,/path/to/other names the folder of each site, which some pages show.
import { execFileSync } from "node:child_process";
import { mkdirSync, rmSync, writeFileSync } from "node:fs";
import { join } from "node:path";

const [reference, other, user, password, out, ...asked] = process.argv.slice(2);
const front = ["/", "/?p=1", "/?page_id=2", "/?cat=1", "/?author=1", "/?s=hello", "/?s=nothing-has-this", "/?m=202612", "/?feed=rss2", "/?feed=atom", "/?feed=comments-rss2", "/?p=999", "/wp-login.php?action=lostpassword", "/?sitemap=index", "/robots.txt", "/wp-links-opml.php", "/xmlrpc.php", "/wp-comments-post.php"];
const rest = ["/", "/wp/v2/posts", "/wp/v2/pages", "/wp/v2/posts/1?context=edit", "/wp/v2/types?context=edit", "/wp/v2/taxonomies?context=edit", "/wp/v2/statuses?context=edit", "/wp/v2/users/me?context=edit", "/wp/v2/users?context=edit", "/wp/v2/categories", "/wp/v2/comments?context=edit", "/wp/v2/media", "/wp/v2/settings", "/wp/v2/themes?context=edit", "/wp/v2/plugins", "/wp/v2/block-types?context=edit", "/wp/v2/block-patterns/patterns", "/wp/v2/block-patterns/categories", "/wp/v2/templates?context=edit", "/wp/v2/template-parts?context=edit", "/wp/v2/global-styles/themes/twentytwentyfive?context=edit", "/wp/v2/global-styles/themes/twentytwentyfive/variations", "/wp/v2/navigation?context=edit", "/wp/v2/menus", "/wp/v2/menu-locations", "/wp/v2/sidebars", "/wp/v2/widget-types", "/wp/v2/blocks?context=edit", "/wp/v2/font-families?context=edit", "/wp/v2/search?search=hello", "/wp/v2/block-renderer/core/archives?context=edit", "/wp-block-editor/v1/settings", "/wp/v2/posts/999", "/no/such/route"].map((r) => `/?rest_route=${r.replace("?", "&")}`);
const admin = ["index.php", "edit.php", "post-new.php", "post.php?post=1&action=edit", "edit.php?post_type=page", "post-new.php?post_type=page", "edit-tags.php?taxonomy=category", "edit-tags.php?taxonomy=post_tag", "term.php?taxonomy=category&tag_ID=1", "upload.php?mode=grid", "upload.php?mode=list", "media-new.php", "edit-comments.php", "comment.php?action=editcomment&c=1", "themes.php", "site-editor.php", "site-editor.php?p=/styles", "font-library.php", "theme-editor.php", "plugins.php", "plugin-install.php", "plugin-editor.php", "users.php", "user-new.php", "profile.php", "user-edit.php?user_id=1", "tools.php", "import.php", "export.php", "site-health.php", "site-health.php?tab=debug", "export-personal-data.php", "erase-personal-data.php", "options-general.php", "options-writing.php", "options-reading.php", "options-discussion.php", "options-media.php", "options-permalink.php", "options-privacy.php", "options.php", "update-core.php", "about.php", "credits.php", "freedoms.php", "privacy.php", "contribute.php", "nav-menus.php", "widgets.php", "customize.php", "async-upload.php", "admin-ajax.php?action=nothing", "load-styles.php?c=0&dir=ltr&load[]=dashicons,buttons,forms", "load-scripts.php?c=0&load[]=hoverIntent,common"].map((p) => `/wp-admin/${p}`);
// The login page starts a new session, which ends every nonce of the old one, so it comes last.
const paths = asked.length ? asked : [...front, ...rest, ...admin, "/wp-login.php"];

async function sign_in(site) {
  const jar = new Map([["wordpress_test_cookie", "WP%20Cookie%20check"]]);
  const get = async (path, options = {}) => {
    const cookie = [...jar].map(([k, v]) => `${k}=${v}`).join("; ");
    const start = performance.now();
    const r = await fetch(site + path, { redirect: "manual", signal: AbortSignal.timeout(60000), ...options, headers: { cookie, ...options.headers } });
    for (const line of r.headers.getSetCookie()) {
      const [pair] = line.split(";");
      jar.set(pair.slice(0, pair.indexOf("=")), pair.slice(pair.indexOf("=") + 1));
    }
    return { status: r.status, headers: r.headers, body: Buffer.from(await r.arrayBuffer()).toString("utf8"), ms: Math.round(performance.now() - start) };
  };
  const body = new URLSearchParams({ log: user, pwd: password, "wp-submit": "Log In", testcookie: "1", redirect_to: `${site}/wp-admin/` });
  const r = await get("/wp-login.php", { method: "POST", body });
  if (r.status !== 302) throw new Error(`${site}: signing in gave ${r.status}`);
  // The REST API wants a nonce with the cookie.
  const nonce = (await get("/wp-admin/admin-ajax.php?action=rest-nonce")).body;
  // Sessions from earlier runs would show on the profile page.
  const profile = (await get("/wp-admin/profile.php")).body;
  const token = /id="_wpnonce" name="_wpnonce" value="(\w+)"/.exec(profile)?.[1];
  await get("/wp-admin/admin-ajax.php", { method: "POST", body: new URLSearchParams({ action: "destroy-sessions", user_id: "1", nonce: token ?? "" }) });
  return (path) => get(path, path.includes("rest_route") ? { headers: { "X-WP-Nonce": nonce } } : {});
}

// What differs between two copies of one site: addresses, nonces, times, random ids.
function evened(text, site) {
  const { host, port, hostname } = new URL(site);
  text = text.replaceAll(site, "SITE").replaceAll(site.replaceAll("/", "\\/"), "SITE").replaceAll(encodeURIComponent(site), "SITE").replaceAll(host, "HOST").replaceAll(encodeURIComponent(host), "HOST");
  const root = (process.env.ROOTS ?? "").split(",")[site === reference ? 0 : 1];
  if (root) text = text.replaceAll(root, "ROOT").replaceAll(root.replaceAll("/", "\\/"), "ROOT");
  if (port) text = text.replaceAll(`${hostname}:${port}`, "HOST");
  return text
    .replace(/(nonce\w*(?:&quot;|\\?"|'|=|:|\s|%3D|value=|name=|id=|\\)*?["'=:;]\s*(?:&quot;|\\?["'])?)[0-9a-f]{10}\b/gi, "$1NONCE")
    .replace(/\b(_wpnonce|_ajax_nonce|nonce|_nonce\w*)(=|%3D)[0-9a-f]{10}\b/g, "$1$2NONCE")
    .replace(/(value=["'])[0-9a-f]{10}(["'])/g, "$1NONCE$2")
    .replace(/"[0-9a-f]{10}"/g, '"NONCE"')
    .replace(/\b\d{4}-\d\d-\d\d([ T])\d\d:\d\d(:\d\d)?(?:\.\d{3})?(?:[+-]\d\d:?\d\d|Z)?/g, "DATE$1TIME")
    .replace(/\b(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun), \d\d \w{3} \d{4} \d\d:\d\d:\d\d [+-]?\w+/g, "HTTPDATE")
    .replace(/\b1[78]\d{8}(\.\d+)?\b/g, "UNIXTIME")
    // antispambot() writes letters as numbers at random.
    .replace(/&#0?(\d{2,3});/g, (all, n) => (/[\w@.:]/.test(String.fromCharCode(n)) ? String.fromCharCode(n) : all))
    .replace(/&#x([0-9a-f]{2});|%([0-9a-f]{2})(?=[\w@.%]*@|[\w%.]*%40)/gi, (all, a, b) => (/[\w@.:]/.test(String.fromCharCode(parseInt(a ?? b, 16))) ? String.fromCharCode(parseInt(a ?? b, 16)) : all))
    .replace(/data-pw="[^"]*"/g, 'data-pw="PASSWORD"')
    // The clock of a post form.
    .replace(/(<div class="(?:jj|mn|hh|ss)">|(?:id|name)="(?:hidden_|cur_)?(?:jj|mn|hh|ss)" value=")\d+/g, "$1CLOCK")
    .replace(/(name="post_ID" value=")\d+/g, "$1ID")
    .replace(/"(initialServerTimestamp)":\d+/g, '"$1":TIME')
    .replace(/\b\d{1,2}:\d\d (am|pm)\b/g, "CLOCK")
    .replace(/(scheduled in|at) \d+( minutes?|:\d\d\b)/g, "$1 CLOCK")
    .replace(/<kbd>\w{8}<\/kbd>/g, "<kbd>RANDOM</kbd>")
    .replace(/\b[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}\b/g, "UUID")
    .replace(/(id='post_ID' name='post_ID' value=')\d+/g, "$1ID");
}
// The credits are shuffled on every view.
const in_order = (path, text) => (path.includes("credits.php") ? text.split("\n").sort().join("\n") + "\n" : text);
// One element or statement to a line, so that a difference shows itself and not its whole page.
const broken = (text) => (/^\s*[[{]/.test(text) ? pretty(text) : text.replace(/></g, ">\n<").replace(/","/g, '",\n"').replace(/;\s*(?=\w[\w-]*\s*:)/g, ";\n"));
function pretty(text) {
  try { return JSON.stringify(JSON.parse(text), null, 1); } catch { return text; }
}

rmSync(out, { recursive: true, force: true });
for (const side of ["reference", "other"]) mkdirSync(join(out, side), { recursive: true });
const [a, b] = await Promise.all([sign_in(reference), sign_in(other)]);
let same = 0;
const slow = [];
const results = new Array(paths.length);
let next = 0;
async function work() {
  while (next < paths.length) {
    const i = next++;
    const path = paths[i];
    const name = path.replace(/[^\w.=-]+/g, "_").slice(0, 100) || "root";
    try {
      const [x, y] = await Promise.all([a(path), b(path)]);
      const text = (r, site) => in_order(path, evened(numbered(path, `${r.status} ${r.headers.get("location") ?? ""} ${r.headers.get("content-type")}\n${broken(r.body)}\n`), site));
      writeFileSync(join(out, "reference", name), text(x, reference));
      writeFileSync(join(out, "other", name), text(y, other));
      slow.push([y.ms, x.ms, path]);
      let diff = "";
      try { execFileSync("diff", ["-a", join(out, "reference", name), join(out, "other", name)], { maxBuffer: 1 << 28 }); } catch (e) { diff = e.stdout.toString(); }
      if (!diff) { same++; continue; }
      results[i] = { path, x: x.status, y: y.status, lines: diff.split("\n").filter((l) => /^[<>]/.test(l)).length, total: x.body.split("\n").length, diff };
    } catch (e) {
      results[i] = { path, x: "-", y: "-", lines: 1e9, total: 0, diff: `${e.message} ${e.cause?.message ?? ""}` };
    }
  }
}
// A new post gets the next free number, which depends on what the site did before.
function numbered(path, text) {
  const id = path.includes("post-new") && /id='post_ID' name='post_ID' value='(\d+)'/.exec(text)?.[1];
  return id ? text.replaceAll(new RegExp(`(posts/|pages/|[?&;]p=|page_id=|post=|post-|"id":|post_id":|value='|postid-|post_id=)${id}\\b`, "g"), "$1NEW") : text;
}
await Promise.all(Array.from({ length: Number(process.env.JOBS ?? 4) }, work));
const bad = results.filter(Boolean);
for (const r of bad) {
  console.log(`DIFFERENT ${r.path}  ${r.x === r.y ? r.x : `${r.x} -> ${r.y}`}, ${r.lines} lines`);
  if (process.env.SHOW !== "0") console.log(r.diff.split("\n").slice(0, Number(process.env.SHOW ?? 4)).map((l) => "    " + l.slice(0, Number(process.env.WIDTH ?? 200))).join("\n"));
}
slow.sort((p, q) => q[0] - p[0]);
console.log(`${same} of ${paths.length} pages the same. Slowest: ${slow.slice(0, 3).map(([y, x, p]) => `${p} ${y} ms (reference ${x} ms)`).join(", ")}`);
process.exit(bad.length ? 1 : 0);
