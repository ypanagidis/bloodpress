// Signs in to a WordPress site and activates plugins the way a person does, through the Plugins page.
// usage: node tools/activate-plugins.mjs SITE_URL USER PASSWORD [PLUGIN_FOLDER ...]   (default: all of them)
// DEACTIVATE=1 turns them off instead.
const action = process.env.DEACTIVATE ? "deactivate" : "activate";
const [site, user, password, ...asked] = process.argv.slice(2);
const jar = new Map([["wordpress_test_cookie", "WP%20Cookie%20check"]]);
async function get(path, options = {}) {
  const r = await fetch(new URL(path, site), { redirect: "manual", ...options, headers: { cookie: [...jar].map(([k, v]) => `${k}=${v}`).join("; ") } });
  for (const line of r.headers.getSetCookie()) {
    const pair = line.split(";")[0];
    jar.set(pair.slice(0, pair.indexOf("=")), pair.slice(pair.indexOf("=") + 1));
  }
  return { status: r.status, to: r.headers.get("location"), text: await r.text() };
}
await get("/wp-login.php", { method: "POST", body: new URLSearchParams({ log: user, pwd: password, testcookie: "1" }) });
const links = (text) => [...text.matchAll(new RegExp(`href="(plugins\\.php\\?action=${action}&amp;plugin=([^&"]+)[^"]*)"`, "g"))].map((m) => ({ path: `/wp-admin/${m[1].replaceAll("&amp;", "&")}`, plugin: decodeURIComponent(m[2]) }));
let failed = false;
for (const { plugin } of links((await get("/wp-admin/plugins.php")).text)) {
  if (asked.length && !asked.includes(plugin.split("/")[0])) continue;
  // The page is read again each time, because a plugin can change it.
  const link = links((await get("/wp-admin/plugins.php")).text).find((l) => l.plugin === plugin);
  if (!link) continue;
  const { status, to, text } = await get(link.path);
  const ok = status === 302 && !/error=true/.test(to);
  if (!ok) failed = true;
  const said = text.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").slice(0, 600);
  console.log(`${ok ? `${action}d  ${plugin}` : `FAILED  ${plugin}  ${status} ${to ?? ""} ${said}`}`);
  if (to) await get(new URL(to, `${site}/wp-admin/`));
}
process.exit(failed ? 1 : 0);
