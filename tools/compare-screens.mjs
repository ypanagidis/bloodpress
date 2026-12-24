// Drives two WordPress sites with a headless browser: takes the same screenshots of both and
// compares them, and writes, publishes and reads back a post with the block editor.
// usage: node tools/compare-screens.mjs MODULES_DIR CHROMIUM REFERENCE_URL OTHER_URL USER PASSWORD OUT_DIR [PATH ...]
import { mkdirSync, rmSync, writeFileSync } from "node:fs";
import { createRequire } from "node:module";
import { join, resolve } from "node:path";

const [modules, chromium, reference, other, user, password, out, ...asked] = process.argv.slice(2);
const require = createRequire(join(resolve(modules), "package.json"));
const puppeteer = require("puppeteer-core");
const pixelmatch = require("pixelmatch");
const { PNG } = require("pngjs");

const paths = asked.length ? asked : ["/", "/wp-admin/index.php", "/wp-admin/edit.php", "/wp-admin/post-new.php", "/wp-admin/upload.php?mode=grid", "/wp-admin/edit-comments.php", "/wp-admin/themes.php", "/wp-admin/site-editor.php", "/wp-admin/widgets.php", "/wp-admin/plugins.php", "/wp-admin/users.php", "/wp-admin/profile.php", "/wp-admin/tools.php", "/wp-admin/site-health.php", "/wp-admin/options-general.php", "/wp-admin/options-permalink.php", "/wp-admin/nav-menus.php", "/wp-admin/customize.php"];
rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });

const browser = await puppeteer.launch({ executablePath: chromium, headless: true, args: ["--no-sandbox", "--force-device-scale-factor=1", "--hide-scrollbars", "--disable-dev-shm-usage", "--disable-gpu"] });
// Content that differs by nature: clocks, avatars from elsewhere, random strings, the carousel.
const HIDE = "#wp-admin-bar-my-account img, .avatar, #wpadminbar .ab-item img, time, .timestamp, #timestamp, abbr[title], .post-date, #footer-upgrade, kbd, .components-snackbar, #activity-widget span, #pass1, .edit-timestamp, #local-time, #utc-time, td.date, td.column-date, .submitted-on, .date-time-text, .example, .wp-block-post-date { visibility: hidden !important } *, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important }";

async function open(site) {
  const context = await browser.createBrowserContext();
  const problems = [];
  const fresh = async () => {
    const page = await context.newPage();
    await page.setViewport({ width: 1280, height: 900 });
    page.on("pageerror", (e) => problems.push(`script error: ${e.message.split("\n")[0]}`));
    page.on("response", (r) => { if (r.status() >= 400 && r.url().startsWith(site)) problems.push(`${r.status()} ${r.request().method()} ${r.url().slice(site.length)}`); });
    return page;
  };
  const page = await fresh();
  await page.goto(`${site}/wp-login.php`, { waitUntil: "load" });
  await page.type("#user_login", user);
  await page.type("#user_pass", password);
  await Promise.all([page.waitForNavigation({ waitUntil: "load" }), page.click("#wp-submit")]);
  return { site, page, problems, fresh, name: site === reference ? "reference" : "other" };
}

async function settle(page) {
  await page.waitForNetworkIdle({ idleTime: 600, timeout: 20000 }).catch(() => {});
  await page.addStyleTag({ content: HIDE }).catch(() => {});
  await new Promise((done) => setTimeout(done, 300));
}

async function shoot(side, path) {
  // A page of its own, so that one that crashes does not take the rest with it.
  await side.page.close().catch(() => {});
  side.page = await side.fresh();
  side.problems.length = 0;
  await side.page.goto(side.site + path, { waitUntil: "load", timeout: 40000 });
  await settle(side.page);
  // The welcome guide covers the editor on a first visit.
  await side.page.evaluate(() => globalThis.wp?.data?.dispatch?.("core/preferences")?.set?.("core/edit-post", "welcomeGuide", false)).catch(() => {});
  await side.page.evaluate(() => globalThis.wp?.data?.dispatch?.("core/preferences")?.set?.("core/edit-site", "welcomeGuide", false)).catch(() => {});
  await new Promise((done) => setTimeout(done, 400));
  const file = join(out, `${path.replace(/\W+/g, "_") || "root"}.${side.name}.png`);
  const image = await side.page.screenshot({ path: file });
  return { image: PNG.sync.read(Buffer.from(image)), problems: [...side.problems] };
}

let failed = 0;
const sides = await Promise.all([open(reference), open(other)]);
for (const path of paths) {
  try {
    const [a, b] = await Promise.all(sides.map((s) => shoot(s, path)));
    const diff = new PNG({ width: a.image.width, height: a.image.height });
    const pixels = pixelmatch(a.image.data, b.image.data, diff.data, diff.width, diff.height, { threshold: 0.1 });
    if (pixels) writeFileSync(join(out, `${path.replace(/\W+/g, "_") || "root"}.diff.png`), PNG.sync.write(diff));
    const news = b.problems.filter((p) => !a.problems.includes(p));
    if (pixels || news.length) failed++;
    console.log(`${pixels ? "DIFFERENT" : "same     "} ${path}  ${pixels} of ${diff.width * diff.height} pixels${news.length ? `  only here: ${[...new Set(news)].slice(0, 4).join("; ")}` : ""}`);
  } catch (e) {
    failed++;
    console.log(`FAILED    ${path}  ${e.message.split("\n")[0]}`);
  }
}

// The block editor from end to end.
async function write_post(side) {
  await side.page.close().catch(() => {});
  side.page = await side.fresh();
  const { page, site } = side;
  side.problems.length = 0;
  await page.goto(`${site}/wp-admin/post-new.php`, { waitUntil: "load" });
  await page.waitForFunction(() => globalThis.wp?.data?.select("core/editor")?.getCurrentPostId?.(), { timeout: 30000 });
  await settle(page);
  const steps = await page.evaluate(async () => {
    const { select, dispatch, resolveSelect } = wp.data;
    const { createBlock } = wp.blocks;
    const make = [
      createBlock("core/heading", { content: "A <em>heading</em>", level: 2 }),
      createBlock("core/paragraph", { content: "Quotes \"double\" 'single' & \u00e9\u4e2d\ud83d\ude00 <strong>bold</strong>", backgroundColor: "accent-1" }),
      createBlock("core/list", {}, [createBlock("core/list-item", { content: "one" }), createBlock("core/list-item", { content: "two" })]),
      createBlock("core/columns", {}, [createBlock("core/column", {}, [createBlock("core/paragraph", { content: "left" })]), createBlock("core/column", {}, [createBlock("core/quote", {}, [createBlock("core/paragraph", { content: "right" })])])]),
      createBlock("core/code", { content: "if ( a &lt; b ) {\n\treturn '\\\\n';\n}" }),
      createBlock("core/table", { body: [{ cells: [{ content: "1", tag: "td" }, { content: "2", tag: "td" }] }] }),
      createBlock("core/latest-posts"),
      createBlock("core/shortcode", { text: "[gallery]" }),
    ];
    dispatch("core/block-editor").insertBlocks(make);
    dispatch("core/editor").editPost({ title: "Written in the editor \u2013 \"test\"", excerpt: "short", status: "publish", slug: "written-in-the-editor" });
    await dispatch("core/editor").savePost();
    const saved = select("core/editor").didPostSaveRequestSucceed();
    const id = select("core/editor").getCurrentPostId();
    // A second save makes a revision.
    dispatch("core/editor").editPost({ title: "Written in the editor, twice" });
    await dispatch("core/editor").savePost();
    const post = await resolveSelect("core").getEntityRecord("postType", "post", id);
    const revisions = await wp.apiFetch({ path: `/wp/v2/posts/${id}/revisions` });
    const blocks = wp.blocks.parse(post.content.raw);
    return { saved, second: select("core/editor").didPostSaveRequestSucceed(), id, raw: post.content.raw, title: post.title.raw, excerpt: post.excerpt.raw, revisions: revisions.length, valid: blocks.every((b) => b.isValid), names: blocks.map((b) => b.name).join(" ") };
  });
  const front = await page.evaluate(async (id) => {
    const text = await (await fetch(`/?p=${id}`)).text();
    const at = text.indexOf("wp-block-post-content");
    return text.slice(at, text.indexOf("<footer", at)).replaceAll(location.origin, "SITE").replace(/\d{4}\/\d\d\/\d\d/g, "DATE").replace(/wp-container-[\w-]+/g, "CONTAINER")
      .replace(new RegExp(`(posts/|\\?p=|postid-|post=|post-|value=')${id}\\b`, "g"), "$1ID").replace(/_wpnonce=\w+/g, "NONCE").replaceAll(encodeURIComponent(location.origin), "SITE").replace(/T\d\d:\d\d:\d\d/g, "TIME").replace(/\d+ (second|minute|hour)s? ago/g, "AGO").replace(/name="_wp_unfiltered_html_comment_disabled" value="\w+"/g, "NONCE").replace(/"nonce":"\w+"/g, "NONCE");
  }, steps.id);
  return { steps, front, problems: [...side.problems] };
}
if (!asked.length || process.env.EDITOR) {
  try {
    const [a, b] = await Promise.all(sides.map(write_post));
    const same = (x, y) => JSON.stringify({ ...x, id: 0 }) === JSON.stringify({ ...y, id: 0 });
    const ok = same(a.steps, b.steps) && a.front === b.front;
    if (!ok) failed++;
    console.log(`${ok ? "same     " : "DIFFERENT"} the block editor writes, publishes and revises a post: saved ${b.steps.saved}/${b.steps.second}, ${b.steps.names}, ${b.steps.revisions} revisions, valid ${b.steps.valid}`);
    if (!ok) writeFileSync(join(out, "editor.json"), JSON.stringify({ reference: a, other: b }, null, 1));
    for (const p of [...new Set(b.problems)].filter((p) => !a.problems.includes(p)).slice(0, 6)) console.log(`    only here: ${p}`);
  } catch (e) {
    failed++;
    console.log(`FAILED    the block editor: ${e.message.split("\n").slice(0, 2).join(" ")}`);
  }
}
await browser.close();
process.exit(failed ? 1 : 0);
