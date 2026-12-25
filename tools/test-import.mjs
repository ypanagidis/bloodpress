// Tests import-wp-mysql.mjs and scale-newsroom.mjs end to end, on a small site in databases that it makes and removes.
//
// usage: node tools/test-import.mjs --mysql-container NAME --pg-container NAME [--target 2000]
// The containers are any MySQL 8 or MariaDB, such as that of tools/reference-site.sh, and a PostgreSQL 18.
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { Mysql, Pg, myStr, parseArgs, phpToJson } from "./import-wp-mysql.mjs";
import { pluginTables, slugBase, zoneOffsets } from "./scale-newsroom.mjs";

const args = parseArgs(process.argv.slice(2), { "mysql-container": undefined, "pg-container": undefined, target: "2000" }, ["mysql-container", "pg-container"]);
const DB = `bp_import_test_${process.pid}`;
const P = "site7_";

/** PHP's serialize(), with byte lengths. */
function php(v) {
  if (v === null) return "N;";
  if (typeof v === "boolean") return `b:${v ? 1 : 0};`;
  if (typeof v === "number") return Number.isInteger(v) ? `i:${v};` : `d:${v};`;
  if (typeof v === "string") return `s:${Buffer.byteLength(v)}:"${v}";`;
  const entries = Array.isArray(v) ? v.map((x, i) => [i, x]) : Object.entries(v);
  return `a:${entries.length}:{${entries.map(([k, x]) => (/^\d+$/.test(k) ? `i:${k};` : php(k)) + php(x)).join("")}}`;
}

/** The tables of WordPress, with the columns that are read, and one of a plugin. */
function siteSql() {
  const text = (...names) => names.map((n) => `${n} longtext`).join(", ");
  const insert = (table, rows) => rows.map((r) => `INSERT INTO ${P}${table} (${Object.keys(r).join(", ")}) VALUES (${Object.values(r).map((v) => (typeof v === "number" ? v : myStr(v))).join(", ")});`).join("\n");
  const post = (ID, more) => ({
    ID, post_author: 1, post_date: "2026-07-11 12:00:00", post_date_gmt: "2026-07-11 09:00:00", post_content: "<p>Κείμενο\r\n\\ 👏</p>", post_title: `Τίτλος ${ID}`, post_excerpt: "", post_status: "publish", comment_status: "open", ping_status: "open",
    post_password: "", post_name: `slug-${ID}`, post_modified: "2026-07-11 12:00:00", post_modified_gmt: "2026-07-11 09:00:00", post_parent: 0, guid: `http://old/?p=${ID}`, menu_order: 0, post_type: "post", post_mime_type: "", ...more,
  });
  const meta = (post_id, pairs) => pairs.map(([meta_key, meta_value]) => ({ post_id, meta_key, meta_value }));
  return `
CREATE TABLE ${P}options (option_id int AUTO_INCREMENT PRIMARY KEY, option_name varchar(191) UNIQUE, option_value longtext, autoload varchar(20));
CREATE TABLE ${P}users (ID bigint PRIMARY KEY, user_login varchar(60), user_pass varchar(255), user_nicename varchar(50), user_email varchar(100), user_url varchar(100), user_registered datetime, user_activation_key varchar(255), user_status int, display_name varchar(250));
CREATE TABLE ${P}usermeta (umeta_id bigint AUTO_INCREMENT PRIMARY KEY, user_id bigint, meta_key varchar(255), meta_value longtext);
CREATE TABLE ${P}posts (ID bigint AUTO_INCREMENT PRIMARY KEY, post_author bigint, post_date datetime, post_date_gmt datetime, ${text("post_content", "post_title", "post_excerpt")}, post_status varchar(20), comment_status varchar(20), ping_status varchar(20), post_password varchar(255), post_name varchar(200), ${text("to_ping", "pinged")},
  post_modified datetime, post_modified_gmt datetime, ${text("post_content_filtered")}, post_parent bigint, guid varchar(255), menu_order int, post_type varchar(20), post_mime_type varchar(100), comment_count bigint DEFAULT 0);
CREATE TABLE ${P}postmeta (meta_id bigint AUTO_INCREMENT PRIMARY KEY, post_id bigint, meta_key varchar(255), meta_value longtext, KEY (post_id));
CREATE TABLE ${P}terms (term_id bigint PRIMARY KEY, name varchar(200), slug varchar(200), term_group bigint DEFAULT 0);
CREATE TABLE ${P}term_taxonomy (term_taxonomy_id bigint PRIMARY KEY, term_id bigint, taxonomy varchar(32), description longtext, parent bigint DEFAULT 0, count bigint DEFAULT 0);
CREATE TABLE ${P}termmeta (meta_id bigint AUTO_INCREMENT PRIMARY KEY, term_id bigint, meta_key varchar(255), meta_value longtext);
CREATE TABLE ${P}term_relationships (object_id bigint, term_taxonomy_id bigint, term_order int DEFAULT 0, PRIMARY KEY (object_id, term_taxonomy_id));
CREATE TABLE ${P}comments (comment_ID bigint PRIMARY KEY, comment_post_ID bigint, ${text("comment_author", "comment_content")}, comment_date datetime, comment_date_gmt datetime, comment_approved varchar(20), comment_type varchar(20), comment_parent bigint DEFAULT 0, user_id bigint DEFAULT 0);
CREATE TABLE ${P}commentmeta (meta_id bigint AUTO_INCREMENT PRIMARY KEY, comment_id bigint, meta_key varchar(255), meta_value longtext);
CREATE TABLE ${P}recipes (post_id bigint PRIMARY KEY, minutes int);
${insert("options", [["siteurl", "http://old"], ["home", "http://old"], ["blogname", "Δοκιμή"], ["timezone_string", "Europe/Athens"], ["gmt_offset", ""], ["sticky_posts", php([2])], ["rewrite_rules", "x"], ["_transient_a", "x"]].map(([option_name, option_value]) => ({ option_name, option_value, autoload: "yes" })))}
${insert("users", [{ ID: 1, user_login: "maria", user_pass: "$P$x", user_nicename: "maria", user_email: "m@example.com", display_name: "Μαρία" }, { ID: 2, user_login: "nikos", user_pass: "x", user_nicename: "maria", user_email: "", display_name: "Νίκος" }])}
${insert("usermeta", [{ user_id: 1, meta_key: `${P}capabilities`, meta_value: php({ editor: true, fly: true }) }, { user_id: 1, meta_key: "session_tokens", meta_value: "x" }, { user_id: 1, meta_key: "first_name", meta_value: "Μαρία" }])}
${insert("posts", [
    post(1), post(2), post(3), post(4, { post_type: "page", post_name: "about" }), post(5, { post_status: "draft", post_name: "", post_date_gmt: null, post_modified_gmt: null }),
    post(6, { post_type: "attachment", post_status: "inherit", post_name: "photo", post_mime_type: "image/jpeg" }), post(7, { post_type: "revision", post_status: "inherit", post_name: "1-revision-v1", post_parent: 1 }),
    post(8, { post_type: "revision", post_status: "inherit", post_name: "1-autosave-v1", post_parent: 1 }), post(9, { post_type: "revision", post_status: "inherit", post_name: "99-revision-v1", post_parent: 99 }),
  ])}
${insert("postmeta", [...meta(1, [["_thumbnail_id", "6"], ["_yoast_wpseo_primary_category", "11"], ["list", php([{ name: "αλάτι", qty: 1.5 }])], ["_edit_lock", "1760000000:2"], ["_edit_last", "1"]]), ...meta(2, [["rank_math_primary_category", "11"]]), ...meta(3, [["_yoast_wpseo_primary_category", "12"], ["bad", 'a:1:{i:0;s:9:"short";}']]), ...meta(99, [["orphan", "1"]])])}
${insert("terms", [{ term_id: 10, name: "Νέα", slug: "news" }, { term_id: 11, name: "Κόσμος", slug: "world" }, { term_id: 12, name: "Αλλού", slug: "else" }])}
${insert("term_taxonomy", [{ term_taxonomy_id: 110, term_id: 10, taxonomy: "category", description: "" }, { term_taxonomy_id: 111, term_id: 11, taxonomy: "category", description: "", parent: 10 }, { term_taxonomy_id: 112, term_id: 12, taxonomy: "category", description: "" }])}
${insert("term_relationships", [[1, 110], [1, 111], [2, 110], [2, 111], [3, 110], [99, 110]].map(([object_id, term_taxonomy_id]) => ({ object_id, term_taxonomy_id })))}
${insert("comments", [{ comment_ID: 1, comment_post_ID: 1, comment_author: "A", comment_content: "Μπράβο", comment_date: "2026-07-11 12:00:00", comment_date_gmt: "2026-07-11 09:00:00", comment_approved: "1", comment_type: "" }, { comment_ID: 2, comment_post_ID: 1, comment_author: "B", comment_content: "x", comment_date: "2026-07-11 12:00:00", comment_date_gmt: "2026-07-11 09:00:00", comment_approved: "0", comment_type: "comment" }])}
${insert("recipes", [{ post_id: 1, minutes: 30 }, { post_id: 2, minutes: 40 }])}
`;
}

// The parts that need no database.
assert.equal(phpToJson(php({ a: [1, 2.5, true, null], β: "ψ" })), '{"a":[1,2.5,true,null],"β":"ψ"}');
assert.equal(phpToJson("plain"), null);
assert.throws(() => phpToJson('a:1:{i:0;s:9:"short";}'));
assert.equal(slugBase("%ce%b1".repeat(40), 1).length % 6, 0);
assert.deepEqual(zoneOffsets("", 2, 0, 10), [[0, 7200]]);
assert.deepEqual(pluginTables(" recipes:id , events"), [["recipes", "id"], ["events", "post_id"]]);
assert.throws(() => pluginTables("a b"));

const root = new Mysql({ "mysql-container": args["mysql-container"], "mysql-db": "mysql", "mysql-user": "root" });
const maker = new Pg({ "pg-container": args["pg-container"], "pg-db": "postgres" });
const my = new Mysql({ "mysql-container": args["mysql-container"], "mysql-db": DB, "mysql-user": "root" });
const pg = new Pg({ "pg-container": args["pg-container"], "pg-db": DB });
const tool = (name, ...more) => {
  const r = spawnSync("node", [fileURLToPath(new URL(name, import.meta.url)), "--mysql-container", args["mysql-container"], "--mysql-db", DB, "--pg-container", args["pg-container"], "--pg-db", DB, ...more], { encoding: "utf8" });
  return { ok: r.status === 0, text: r.stdout + r.stderr };
};

try {
  await root.run(`CREATE DATABASE ${DB} CHARACTER SET utf8mb4;`);
  await maker.run(`CREATE DATABASE ${DB};`);
  await my.run(siteSql());

  const first = tool("import-wp-mysql.mjs", "--site-url", "https://new.example");
  assert.ok(first.ok, first.text);
  // What has no place in BloodPress is named.
  assert.match(first.text, new RegExp(`Tables without a counterpart, with their rows: ${P}recipes \\(2\\)`));
  assert.match(first.text, /1 serialized values did not parse/);
  const [row] = await pg.run("SELECT (SELECT string_agg(id::text || ':' || primary_category_id, ',' ORDER BY id) FROM bp_posts WHERE post_type = 'post'), (SELECT featured_media FROM bp_posts WHERE id = 1), (SELECT comment_count FROM bp_posts WHERE id = 1), (SELECT string_agg(id::text, ',') FROM bp_posts WHERE is_sticky), (SELECT count(*) FROM bp_post_revisions), (SELECT meta->'list'->0->>'name' FROM bp_posts WHERE id = 1), (SELECT string_agg(user_nicename, ',' ORDER BY id) FROM bp_users), (SELECT roles::text || extra_caps::text FROM bp_users WHERE id = 1), (SELECT count FROM bp_term_taxonomy WHERE term_taxonomy_id = 110), (SELECT count(*) FROM bp_options WHERE option_value = 'https://new.example'), (SELECT to_char(post_date_gmt AT TIME ZONE 'UTC', 'HH24:MI') FROM bp_posts WHERE id = 5);");
  assert.deepEqual(row, ["1:11,2:11,3:0,5:0", "6", "1", "2", "2", "αλάτι", "maria,maria-dup2", '{editor}{"fly": true}', "3", "2", "09:00"]);
  assert.match(tool("import-wp-mysql.mjs").text, /already has content; add --replace/);

  // A plugin's table goes along when both databases have it.
  await pg.run("CREATE TABLE recipes (post_id bigint PRIMARY KEY, minutes int); INSERT INTO recipes VALUES (1, 30), (2, 40);");
  assert.match(tool("scale-newsroom.mjs", "--target", "100", "--pg-tables", "nothing").text, /PostgreSQL has no table nothing/);
  assert.match(tool("scale-newsroom.mjs", "--target", "100", "--mysql-tables", "nothing").text, /MySQL has no table nothing/);
  // Neither attempt has changed anything.
  assert.equal((await my.all(["COUNT(*)"], `FROM ${P}posts`))[0][0], "9");
  for (const target of ["1000", args.target]) {
    const r = tool("scale-newsroom.mjs", "--target", target, "--mysql-tables", "recipes", "--pg-tables", "recipes:post_id");
    assert.ok(r.ok, r.text);
    assert.match(r.text, new RegExp(`Both databases hold the same ${target} articles`));
  }
  const [[mine]] = await my.all(["COUNT(*)"], `FROM ${P}recipes`);
  assert.equal(mine, (await pg.run("SELECT count(*) FROM recipes;"))[0][0]);
  assert.ok(Number(mine) > Number(args.target) / 2);
  console.log("ok: import and scale");
} finally {
  await root.run(`DROP DATABASE IF EXISTS ${DB};`);
  await maker.run(`DROP DATABASE IF EXISTS ${DB};`);
}
