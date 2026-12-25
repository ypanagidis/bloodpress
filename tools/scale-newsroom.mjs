// Grows an imported newsroom to any number of articles, identically in WordPress's MySQL and in BloodPress's PostgreSQL.
//
// usage: node tools/scale-newsroom.mjs --target 500000 --mysql-container NAME --mysql-db DB [--mysql-user root] [--mysql-pass PASS]
//          --pg-container NAME --pg-db DB [--pg-user USER] [--pg-pass PASS] [--prefix auto] [--type post]
//          [--mysql-tables recipes:post_id,...] [--pg-tables recipes:post_id,...]
//
// Run tools/import-wp-mysql.mjs first: both databases must hold the same published articles. Article number n is a copy
// of one of them, with its text, meta and terms, and its rows in the tables of plugins that --mysql-tables and
// --pg-tables name. Its id, slug (`<slug>-s<n>`), headline and date follow from
// n alone, so both databases get the same article. The dates cover the past eight years evenly.
//
// It can be run again with a higher target and continues where it stopped, also after an interruption: MySQL keeps every
// finished batch, PostgreSQL takes all or nothing. In the end it compares both databases and fails if they differ. Both databases are changed for good: use copies.
import { CONNECTION_ARGS, CONNECTION_REQUIRED, Mysql, Pg, REBUILD_SQL, analyzeSql, copyLine, detectPrefix, myIdent, myStr, parseArgs, pgStr, runTool, sequencesSql } from "./import-wp-mysql.mjs";

/** The option that remembers, in each database, which articles were made here. */
const STATE = "bp_newsroom_scale";
const DAY = 86400;
/** Eight years, in seconds. */
const SPAN = 2922 * DAY;
/** Stepping by the golden section spreads any number of articles evenly. It shares no factor with SPAN: no date repeats. */
const STEP = 156029357;
const MYSQL_BATCH = 2000;
const PG_BATCH = 50000;
/** From this many new articles on, it is faster to build the indexes again than to keep them up to date. */
const PG_REINDEX = 20000;

/** Held while a run writes, so that two runs never work on the same database. */
const MYSQL_LOCK = "CONCAT('bp_scale_', MD5(DATABASE()))";
const PG_LOCK = "hashtextextended('bp_scale', 0)";

/** Meta about one article's own past, which a copy does not share. */
const OWN_META = ["", "_edit_lock", "_edit_last", "_wp_old_slug", "_wp_old_date", "_wp_trash_meta_status", "_wp_trash_meta_time", "_wp_desired_post_slug", "_pingme", "_encloseme"];

/** `recipes:post_id,events:post`: tables of plugins with rows per article, each with the column that names it. */
export const pluginTables = (text) => (text ?? "").split(",").map((x) => x.trim()).filter(Boolean).map((x) => {
  const m = /^(\w+)(?::(\w+))?$/.exec(x);
  if (!m) throw new Error(`a plugin table is written as name:column, not "${x}"`);
  return [m[1], m[2] ?? "post_id"];
});

const HEADLINES = ["", "Ανάλυση: ", "Ρεπορτάζ: ", "Παρασκήνιο: ", "Αποκλειστικό: ", "Εξελίξεις: ", "Στο προσκήνιο: ", "Νέα στοιχεία: "]
  .flatMap((before) => ["", " – Τι αλλάζει", " – Όλα όσα ξέρουμε", " – Οι αντιδράσεις", " – Τα επόμενα βήματα", " – Τι λένε οι ειδικοί", " – Τα βασικά σημεία", " – Πώς φτάσαμε ως εδώ", " – Οι λεπτομέρειες", " – Το χρονικό", " – Ερωτήσεις και απαντήσεις", " – Τι δείχνουν τα στοιχεία"].map((after) => [before, after]))
  .filter(([before, after]) => before || after);

/** The part of a slug that is kept. WordPress allows 200 characters; a percent-encoded letter is never cut in half. */
export function slugBase(slug, id) {
  if (slug.length <= 190) return slug || String(id);
  let s = slug.slice(0, 190).replace(/%[0-9a-f]?$/i, "");
  for (let i = 0; i < 3; i++) {
    try { decodeURIComponent(s); break; } catch { s = s.replace(/%[0-9a-f]{2}$/i, ""); }
  }
  return s.replace(/-+$/, "");
}

/** Offsets of a zone from UTC as [[from second, offset], ...], so that both databases use the same daylight saving time. */
export function zoneOffsets(zone, fixedHours, from, to) {
  if (!zone) return [[0, Math.round(fixedHours * 3600)]];
  const format = new Intl.DateTimeFormat("en-US", { timeZone: zone, hourCycle: "h23", year: "numeric", month: "numeric", day: "numeric", hour: "numeric", minute: "numeric", second: "numeric" });
  const at = (s) => {
    const p = Object.fromEntries(format.formatToParts(s * 1000).map((x) => [x.type, Number(x.value)]));
    return Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second) / 1000 - s;
  };
  const out = [[0, at(from)]];
  for (let s = from; s < to; s += DAY) {
    const now = out.at(-1)[1];
    if (at(s + DAY) === now) continue;
    let same = s, changed = s + DAY;
    while (changed - same > 1) { const mid = Math.floor((same + changed) / 2); if (at(mid) === now) same = mid; else changed = mid; }
    out.push([changed, at(changed)]);
  }
  return out;
}

// What article n is, in SQL that means the same to both servers: `n` is a column, DIV and MOD of positive integers.
const secondsOf = (plan) => `(${plan.anchor} - MOD(n * ${STEP}, ${SPAN}))`;
const sampleOf = (plan) => `(MOD(n - 1, ${plan.samples.length}) + 1)`;
const headlineOf = (plan, round) => `MOD(${round} + MOD(n - 1, ${plan.samples.length}) * 7, ${HEADLINES.length})`;
const idOf = (plan) => `(${plan.firstId - 1} + b.n)`;
const metaIdOf = (plan) => `(${plan.firstMetaId - 1} + (b.n - 1) * ${plan.metaStride} + m.r)`;
const quoted = (items) => items.map((s) => `'${s}'`).join(", ");
const stateJson = (plan, clones) => JSON.stringify({ type: plan.type, first_id: plan.firstId, first_meta_id: plan.firstMetaId, meta_stride: plan.metaStride, anchor: plan.anchor, clones });

// ---------------------------------------------------------------------------------------------------------------------
// Looking at both databases
// ---------------------------------------------------------------------------------------------------------------------

/** The published articles that were not made here, and the state, of either database. */
async function survey(side, type) {
  if (!(await side.free())) throw new Error(`another run is still writing to ${side.name}; try again when it has ended`);
  const state = JSON.parse((await side.option(STATE)) ?? "null");
  if (state && state.type !== type) throw new Error(`${side.name} was scaled with --type ${state.type}`);
  const first = state?.first_id ?? null;
  const real = await side.articles(type, first === null ? null : [first, first + state.clones - 1]);
  return { state, real, samples: real.filter(([id]) => first === null || Number(id) < first) };
}

function mysqlSide(my, prefix, tables, more = []) {
  const posts = myIdent(`${prefix}posts`);
  const typed = (type) => `post_type = ${myStr(type)} AND post_status = 'publish'`;
  return {
    name: "MySQL",
    free: async () => (await my.all([`IS_FREE_LOCK(${MYSQL_LOCK})`], ""))[0][0] === "1",
    option: async (name) => (await my.all(["option_value"], `FROM ${myIdent(`${prefix}options`)} WHERE option_name = ${myStr(name)}`))[0]?.[0],
    articles: (type, made) => my.all(["ID", "post_name"], `FROM ${posts} WHERE ${typed(type)}${made ? ` AND ID NOT BETWEEN ${made[0]} AND ${made[1]}` : ""} ORDER BY ID`),
    // Rows of deleted posts often stay behind. A copy must not get such an id, or it would inherit them.
    async top() {
      const owners = [["posts", "ID"], ["posts", "post_parent"], ["postmeta", "post_id"], ["term_relationships", "object_id"], ["comments", "comment_post_ID"], ...more]
        .flatMap(([name, column]) => [prefix + name, name].filter((t) => tables.has(t)).map((t) => `(SELECT COALESCE(MAX(${column}), 0) FROM ${myIdent(t)})`));
      const [ids] = await my.all([`(SELECT COALESCE(MAX(meta_id), 0) FROM ${myIdent(`${prefix}postmeta`)})`, ...owners], "");
      return [Math.max(...ids.slice(1).map(Number)), Number(ids[0])];
    },
    slugs: async (made) => (await my.all(["post_name"], `FROM ${posts} WHERE post_name REGEXP '-s[0-9]+$' AND ID NOT BETWEEN ${made[0]} AND ${made[1]}`)).map(([s]) => s),
    // Everything a reader sees of the articles, reduced to one number, and the sizes of what hangs on them.
    async totals(plan, clones) {
      const range = `BETWEEN ${plan.firstId} AND ${plan.firstId + clones - 1}`;
      const [facts] = await my.all(["COUNT(*)", "COUNT(DISTINCT post_name)", "SUM(CRC32(CONCAT_WS('|', ID, post_author, DATE_FORMAT(post_date, '%Y-%m-%d %H:%i:%s'), post_name, post_title, post_excerpt, post_content)))"], `FROM ${posts} WHERE ${typed(plan.type)}`);
      const [sizes] = await my.all([`(SELECT COUNT(*) FROM ${myIdent(`${prefix}postmeta`)} WHERE post_id ${range})`, `(SELECT COUNT(*) FROM ${myIdent(`${prefix}term_relationships`)} WHERE object_id ${range})`], "");
      return [...facts, ...sizes];
    },
    // Without rows whose term is gone: WordPress never shows them and the importer leaves them out.
    terms: () => my.all(["tt.term_taxonomy_id", "tt.count"], `FROM ${myIdent(`${prefix}term_taxonomy`)} tt JOIN ${myIdent(`${prefix}terms`)} t ON t.term_id = tt.term_id WHERE tt.count > 0 AND tt.taxonomy <> 'link_category' ORDER BY tt.term_taxonomy_id`),
  };
}

function pgSide(pg) {
  const typed = (type) => `post_type = ${pgStr(type)} AND post_status = 'publish'`;
  return {
    name: "PostgreSQL",
    free: async () => (await pg.run(`SELECT pg_try_advisory_lock(${PG_LOCK});`))[0][0] === "t",
    option: async (name) => (await pg.run(`SELECT option_value FROM bp_options WHERE option_name = ${pgStr(name)};`))[0]?.[0],
    articles: (type, made) => pg.run(`SELECT id, post_name FROM bp_posts WHERE ${typed(type)}${made ? ` AND id NOT BETWEEN ${made[0]} AND ${made[1]}` : ""} ORDER BY id;`),
    top: async () => (await pg.run("SELECT GREATEST((SELECT COALESCE(max(id), 0) FROM bp_posts), (SELECT COALESCE(max(id), 0) FROM bp_post_revisions)), (SELECT COALESCE(max(meta_id), 0) FROM bp_postmeta);"))[0].map(Number),
    slugs: async (made) => (await pg.run(`SELECT post_name FROM bp_posts WHERE post_name ~ '-s[0-9]+$' AND id NOT BETWEEN ${made[0]} AND ${made[1]};`)).map(([s]) => s),
    async totals(plan, clones) {
      const range = `BETWEEN ${plan.firstId} AND ${plan.firstId + clones - 1}`;
      const facts = `SELECT count(*), count(DISTINCT post_name), sum(crc32(convert_to(concat_ws('|', id, post_author, to_char(post_date, 'YYYY-MM-DD HH24:MI:SS'), post_name, post_title, post_excerpt, post_content), 'UTF8'))) FROM bp_posts WHERE ${typed(plan.type)}`;
      return (await pg.run(`SELECT x.*, (SELECT count(*) FROM bp_postmeta WHERE post_id ${range}), (SELECT count(*) FROM bp_term_relationships WHERE object_id ${range}) FROM (${facts}) x;`))[0];
    },
    terms: () => pg.run("SELECT term_taxonomy_id, count FROM bp_term_taxonomy WHERE count > 0 AND taxonomy <> 'link_category' ORDER BY 1;"),
  };
}

// ---------------------------------------------------------------------------------------------------------------------
// MySQL: one transaction per batch, which also records how far it got
// ---------------------------------------------------------------------------------------------------------------------

async function scaleMysql(my, tables, prefix, more, plan, done, progress) {
  const t = (name) => myIdent(prefix + name);
  const home = ((await mysqlSide(my, prefix, tables).option("home")) ?? "").replace(/\/+$/, "");
  const setup = [
    // Two rows where one is expected: the plainest way to stop a script when the lock is taken.
    `SELECT IF(GET_LOCK(${MYSQL_LOCK}, 0) = 1, 'locked', (SELECT 1 UNION SELECT 2))`,
    // Real articles may hold dates that a strict server refuses to write again.
    "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION', SESSION foreign_key_checks = 0, SESSION unique_checks = 0",
    "SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED",
    "CREATE TEMPORARY TABLE bps_seq (i INT PRIMARY KEY)",
    `INSERT INTO bps_seq VALUES ${Array.from({ length: MYSQL_BATCH }, (_, i) => `(${i})`).join(",")}`,
    "CREATE TEMPORARY TABLE bps_zone (from_s BIGINT PRIMARY KEY, off INT)",
    `INSERT INTO bps_zone VALUES ${plan.zone.map(([from, off]) => `(${from}, ${off})`).join(",")}`,
    "CREATE TEMPORARY TABLE bps_headline (v INT PRIMARY KEY, before_it VARCHAR(100), after_it VARCHAR(100)) CHARACTER SET utf8mb4",
    `INSERT INTO bps_headline VALUES ${HEADLINES.map(([a, b], v) => `(${v}, ${myStr(a)}, ${myStr(b)})`).join(",")}`,
    "CREATE TEMPORARY TABLE bps_sample (k INT PRIMARY KEY, id BIGINT UNSIGNED, slug VARCHAR(200), KEY (id)) CHARACTER SET utf8mb4",
    `INSERT INTO bps_sample VALUES ${plan.samples.map(([id, slug], i) => `(${i + 1}, ${id}, ${myStr(slugBase(slug, id))})`).join(",")}`,
    `CREATE TEMPORARY TABLE bps_post (PRIMARY KEY (k)) AS SELECT s.k, s.slug AS new_slug, p.* FROM bps_sample s JOIN ${t("posts")} p ON p.ID = s.id`,
    `CREATE TEMPORARY TABLE bps_meta (PRIMARY KEY (k, r)) AS SELECT s.k, ROW_NUMBER() OVER (PARTITION BY s.k ORDER BY m.meta_id) AS r, m.meta_key, m.meta_value FROM bps_sample s JOIN ${t("postmeta")} m ON m.post_id = s.id WHERE m.meta_key NOT IN (${quoted(OWN_META)})`,
    `CREATE TEMPORARY TABLE bps_term (PRIMARY KEY (k, term_taxonomy_id)) AS SELECT s.k, r.term_taxonomy_id, r.term_order FROM bps_sample s JOIN ${t("term_relationships")} r ON r.object_id = s.id JOIN ${t("term_taxonomy")} tt ON tt.term_taxonomy_id = r.term_taxonomy_id JOIN ${t("terms")} t ON t.term_id = tt.term_id`,
    "CREATE TEMPORARY TABLE bps_new (n BIGINT PRIMARY KEY, k INT, v INT, gmt BIGINT, off INT)",
  ];

  const time = (expr) => `(TIMESTAMP('1970-01-01 00:00:00') + INTERVAL ${expr} SECOND)`;
  const special = {
    id: idOf(plan), post_date: time("b.gmt + b.off"), post_date_gmt: time("b.gmt"), post_modified: time("b.gmt + b.off"), post_modified_gmt: time("b.gmt"),
    post_title: "CONCAT(h.before_it, p.post_title, h.after_it)", post_name: "CONCAT(p.new_slug, '-s', b.n)", guid: `CONCAT(${myStr(`${home}/?p=`)}, ${idOf(plan)})`, to_ping: "''", pinged: "''", comment_count: "0",
  };
  const columns = tables.get(`${prefix}posts`);
  const steps = [
    `INSERT INTO ${t("posts")} (${columns.map(myIdent).join(", ")}) SELECT ${columns.map((c) => special[c.toLowerCase()] ?? `p.${myIdent(c)}`).join(", ")} FROM bps_new b STRAIGHT_JOIN bps_post p ON p.k = b.k STRAIGHT_JOIN bps_headline h ON h.v = b.v`,
    `INSERT INTO ${t("postmeta")} (meta_id, post_id, meta_key, meta_value) SELECT ${metaIdOf(plan)}, ${idOf(plan)}, m.meta_key, m.meta_value FROM bps_new b STRAIGHT_JOIN bps_meta m ON m.k = b.k`,
    `INSERT INTO ${t("term_relationships")} (object_id, term_taxonomy_id, term_order) SELECT ${idOf(plan)}, m.term_taxonomy_id, m.term_order FROM bps_new b STRAIGHT_JOIN bps_term m ON m.k = b.k`,
  ];
  const touched = ["posts", "postmeta", "term_relationships", "term_taxonomy", "options"].map((x) => prefix + x);
  for (const [name, owner] of more) {
    const table = [prefix + name, name].find((x) => tables.has(x));
    const source = `bps_${name}`;
    // The row's own id, where it has one, is left to the server.
    const copied = tables.get(table).filter((c) => c.toLowerCase() !== owner.toLowerCase() && c.toLowerCase() !== "id");
    setup.push(`CREATE TEMPORARY TABLE ${source} (KEY (k)) AS SELECT s.k, x.* FROM bps_sample s JOIN ${myIdent(table)} x ON x.${owner} = s.id`);
    steps.push(`INSERT INTO ${myIdent(table)} (${[owner, ...copied].map(myIdent).join(", ")}) SELECT ${[idOf(plan), ...copied.map((c) => `m.${myIdent(c)}`)].join(", ")} FROM bps_new b STRAIGHT_JOIN ${source} m ON m.k = b.k`);
    touched.push(table);
  }

  const pieces = [setup];
  for (let from = done + 1; from <= plan.clones; from += MYSQL_BATCH) {
    const to = Math.min(from + MYSQL_BATCH - 1, plan.clones);
    pieces.push([
      "START TRANSACTION",
      "DELETE FROM bps_new",
      `INSERT INTO bps_new SELECT n, ${sampleOf(plan)}, ${headlineOf(plan, `((n - 1) DIV ${plan.samples.length})`)}, ${secondsOf(plan)}, (SELECT z.off FROM bps_zone z WHERE z.from_s <= ${secondsOf(plan)} ORDER BY z.from_s DESC LIMIT 1) FROM (SELECT ${from} + i AS n FROM bps_seq WHERE i <= ${to - from}) x`,
      ...steps,
      `INSERT INTO ${t("options")} (option_name, option_value, autoload) VALUES ('${STATE}', ${myStr(stateJson(plan, to))}, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)`,
      "COMMIT",
      `SELECT ${to}`,
    ]);
  }
  pieces.push([
    `UPDATE ${t("term_taxonomy")} tt LEFT JOIN (SELECT r.term_taxonomy_id AS id, COUNT(*) AS n FROM ${t("term_relationships")} r JOIN ${t("posts")} p ON p.ID = r.object_id WHERE p.post_status = 'publish' OR (p.post_type = 'attachment' AND p.post_status = 'inherit') GROUP BY r.term_taxonomy_id) c ON c.id = tt.term_taxonomy_id SET tt.count = COALESCE(c.n, 0) WHERE tt.taxonomy <> 'link_category'`,
    `ANALYZE TABLE ${touched.map(myIdent).join(", ")}`,
  ]);
  // ANALYZE TABLE reports a failure as a row, not as an error.
  const problems = [];
  await my.run(pieces.map((p) => `${p.join(";\n")};`), (line) => {
    if (/^\d+$/.test(line)) progress("MySQL", Number(line));
    else if (/\tError\t/i.test(line)) problems.push(line);
  });
  if (problems.length) throw new Error(`ANALYZE TABLE: ${problems.join("; ")}`);
}

// ---------------------------------------------------------------------------------------------------------------------
// PostgreSQL: one transaction for everything
// ---------------------------------------------------------------------------------------------------------------------

async function scalePg(pg, more, plan, done, progress) {
  const count = plan.clones - done;
  const columns = new Map();
  for (const [table, column] of await pg.run("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = current_schema() AND is_generated = 'NEVER' ORDER BY table_name, ordinal_position;")) {
    if (!columns.has(table)) columns.set(table, []);
    columns.get(table).push(column);
  }
  const home = ((await pgSide(pg).option("home")) ?? "").replace(/\/+$/, "");
  const [[superuser]] = await pg.run("SELECT current_setting('is_superuser');");
  const copy = (table, rows) => `COPY ${table} FROM STDIN;\n${rows.map(copyLine).join("")}\\.\n`;

  const special = {
    id: idOf(plan), post_date: "to_timestamp(b.gmt + b.off)", post_date_gmt: "to_timestamp(b.gmt)", post_modified: "to_timestamp(b.gmt + b.off)", post_modified_gmt: "to_timestamp(b.gmt)",
    post_title: "h.before_it || p.post_title || h.after_it", post_name: "s.slug || '-s' || b.n", guid: `${pgStr(`${home}/?p=`)} || ${idOf(plan)}`, to_ping: "''", pinged: "''", comment_count: "0",
    is_sticky: "false", meta: `p.meta - ARRAY[${quoted(OWN_META)}]`,
  };
  const insert = (table, owner, from) => {
    const copied = columns.get(table).filter((c) => c !== owner && c !== "id");
    return `INSERT INTO ${table} (${[owner, ...copied].join(", ")}) SELECT ${[idOf(plan), ...copied.map((c) => `m.${c}`)].join(", ")} FROM ${from};\n`;
  };

  const s = pg.session((line) => { if (/^\d+$/.test(line)) progress("PostgreSQL", Number(line)); });
  try {
    if (count > 0) {
      await s.step(`BEGIN;
SELECT pg_advisory_xact_lock(${PG_LOCK});
LOCK TABLE bp_posts, bp_terms, bp_term_taxonomy IN SHARE ROW EXCLUSIVE MODE;
${superuser === "on" ? "-- Every copy points where its original points, so the foreign keys need no check per row.\nSET LOCAL session_replication_role = replica;" : ""}
CREATE TEMP TABLE bps_zone (from_s bigint PRIMARY KEY, off int) ON COMMIT DROP;
CREATE TEMP TABLE bps_headline (v int PRIMARY KEY, before_it text, after_it text) ON COMMIT DROP;
CREATE TEMP TABLE bps_sample (k int PRIMARY KEY, id bigint, slug text) ON COMMIT DROP;
${copy("bps_zone", plan.zone)}${copy("bps_headline", HEADLINES.map((h, v) => [v, ...h]))}${copy("bps_sample", plan.samples.map(([id, slug], i) => [i + 1, id, slugBase(slug, id)]))}
CREATE TEMP TABLE bps_meta ON COMMIT DROP AS SELECT s.k, row_number() OVER (PARTITION BY s.k ORDER BY m.meta_id) AS r, m.meta_key, m.meta_value
  FROM bps_sample s JOIN bp_postmeta m ON m.post_id = s.id WHERE m.meta_key NOT IN (${quoted(OWN_META)});
CREATE TEMP TABLE bps_term ON COMMIT DROP AS SELECT s.k, r.term_taxonomy_id, r.term_order FROM bps_sample s JOIN bp_term_relationships r ON r.object_id = s.id;
CREATE TEMP TABLE bps_new ON COMMIT DROP AS SELECT n, ${sampleOf(plan)}::int AS k, ${headlineOf(plan, `((n - 1) / ${plan.samples.length})`)}::int AS v, ${secondsOf(plan)} AS gmt, 0 AS off
  FROM generate_series(${done + 1}::bigint, ${plan.clones}) AS n;
UPDATE bps_new SET off = (SELECT z.off FROM bps_zone z WHERE z.from_s <= bps_new.gmt ORDER BY z.from_s DESC LIMIT 1);
CREATE INDEX ON bps_new (n);
ANALYZE bps_sample, bps_meta, bps_term, bps_new;
CREATE TEMP TABLE bps_index ON COMMIT DROP AS SELECT i.indexrelid::regclass::text AS name, pg_get_indexdef(i.indexrelid) AS def FROM pg_index i
  WHERE ${count >= PG_REINDEX} AND i.indrelid = ANY(ARRAY['bp_posts', 'bp_postmeta', 'bp_term_relationships', 'bp_term_feed']::regclass[])
    AND NOT i.indisprimary AND NOT EXISTS (SELECT 1 FROM pg_constraint c WHERE c.conindid = i.indexrelid);
DO $$ DECLARE x text; BEGIN FOR x IN SELECT name FROM bps_index LOOP EXECUTE 'DROP INDEX ' || x; END LOOP; END $$;
`);
      const fields = columns.get("bp_posts");
      for (let from = done + 1; from <= plan.clones; from += PG_BATCH) {
        const to = Math.min(from + PG_BATCH - 1, plan.clones);
        const batch = `(SELECT * FROM bps_new WHERE n BETWEEN ${from} AND ${to} ORDER BY n) b`;
        let sql = `INSERT INTO bp_posts (${fields.join(", ")}) SELECT ${fields.map((c) => special[c] ?? `p.${c}`).join(", ")} FROM ${batch} JOIN bps_sample s ON s.k = b.k JOIN bp_posts p ON p.id = s.id JOIN bps_headline h ON h.v = b.v;\n`;
        sql += `INSERT INTO bp_postmeta (meta_id, post_id, meta_key, meta_value) SELECT ${metaIdOf(plan)}, ${idOf(plan)}, m.meta_key, m.meta_value FROM ${batch} JOIN bps_meta m ON m.k = b.k;\n`;
        sql += `INSERT INTO bp_term_relationships (object_id, term_taxonomy_id, term_order) SELECT ${idOf(plan)}, m.term_taxonomy_id, m.term_order FROM ${batch} JOIN bps_term m ON m.k = b.k;\n`;
        for (const [table, owner] of more) sql += insert(table, owner, `${batch} JOIN bps_sample s ON s.k = b.k JOIN ${table} m ON m.${owner} = s.id`);
        await s.step(`${sql}SELECT ${to};`);
      }
      await s.step(`DO $$ DECLARE x text; BEGIN FOR x IN SELECT def FROM bps_index LOOP EXECUTE x; END LOOP; END $$;
${REBUILD_SQL}${sequencesSql()}
INSERT INTO bp_options (option_name, option_value, autoload) VALUES ('${STATE}', ${pgStr(stateJson(plan, plan.clones))}, false) ON CONFLICT (option_name) DO UPDATE SET option_value = EXCLUDED.option_value, updated_at = now();`);
      await s.write("COMMIT;\n");
    } else {
      await s.write(`BEGIN;\n${REBUILD_SQL}${sequencesSql()}COMMIT;\n`);
    }
    await s.write(analyzeSql());
    await s.close();
  } catch (e) {
    s.abort();
    throw e;
  }
}

// ---------------------------------------------------------------------------------------------------------------------

/** Fails unless both databases hold the same thing; `what` names it. */
function mustMatch(what, a, b) {
  if (a.length === b.length && a.every((x, i) => String(x) === String(b[i]))) return;
  const i = a.findIndex((x, j) => String(x) !== String(b[j]));
  throw new Error(`${what} differ: MySQL has ${a.length}, PostgreSQL ${b.length}; the first difference is ${JSON.stringify(a[i] ?? null)} against ${JSON.stringify(b[i === -1 ? a.length : i] ?? null)}`);
}

export async function scaleSite(args, log = console.log) {
  const target = Number(args.target);
  if (!Number.isSafeInteger(target) || target < 1 || target > 50_000_000) throw new Error("--target needs a number of articles, up to 50 million");
  const started = Date.now();
  const my = new Mysql(args), pg = new Pg(args);
  const tables = await my.tables();
  const prefix = detectPrefix(tables, args.prefix);
  const mine = pluginTables(args["mysql-tables"]), theirs = pluginTables(args["pg-tables"]);
  const sides = [mysqlSide(my, prefix, tables, mine), pgSide(pg)];
  // Before anything is written to either.
  for (const [name] of mine) if (![prefix + name, name].some((t) => tables.has(t))) throw new Error(`MySQL has no table ${name}`);
  for (const [name] of theirs) if ((await pg.run(`SELECT to_regclass(${pgStr(name)}) IS NULL;`))[0][0] === "t") throw new Error(`PostgreSQL has no table ${name}`);

  const [m, p] = await Promise.all(sides.map((side) => survey(side, args.type)));
  mustMatch("the articles to copy", m.real, p.real);
  if (!m.samples.length) throw new Error(`no published articles of type "${args.type}" to copy`);
  const state = m.state ?? p.state;
  for (const key of ["first_id", "first_meta_id", "meta_stride", "anchor"]) {
    if (m.state && p.state && m.state[key] !== p.state[key]) throw new Error("the two databases were scaled separately; import again and scale both together");
  }

  const [tops, [[most]], [[zone, hours]]] = await Promise.all([
    Promise.all(sides.map((side) => side.top())),
    my.all(["COALESCE(MAX(n), 0)"], `FROM (SELECT COUNT(*) AS n FROM ${myIdent(`${prefix}postmeta`)} WHERE post_id IN (${m.samples.map(([id]) => id).join(",")}) GROUP BY post_id) x`),
    my.all([`(SELECT option_value FROM ${myIdent(`${prefix}options`)} WHERE option_name = 'timezone_string')`, `(SELECT option_value FROM ${myIdent(`${prefix}options`)} WHERE option_name = 'gmt_offset')`], ""),
  ]);
  const anchor = state?.anchor ?? Math.floor(Date.now() / 1000) - 60;
  const plan = {
    type: args.type, samples: m.samples, anchor, clones: target - m.real.length,
    firstId: state?.first_id ?? Math.max(tops[0][0], tops[1][0]) + 1,
    firstMetaId: state?.first_meta_id ?? Math.max(tops[0][1], tops[1][1]) + 1,
    metaStride: state?.meta_stride ?? Math.max(1, Number(most)),
    zone: zoneOffsets(zone, Number(hours) || 0, anchor - SPAN - DAY, anchor),
  };
  if (Number(most) > plan.metaStride) throw new Error("an article to copy got more meta since the first run; import again");
  const done = [m.state?.clones ?? 0, p.state?.clones ?? 0];
  if (plan.clones < Math.max(...done)) throw new Error(`there are already ${m.real.length + Math.max(...done)} articles; this tool does not remove any`);

  // A real article may already be called "name-s12".
  const made = [plan.firstId, plan.firstId + Math.max(...done, 1) - 1];
  for (const side of sides) {
    for (const slug of await side.slugs(made)) {
      const n = Number(/\d+$/.exec(slug)[0]);
      const of = plan.samples[(n - 1) % plan.samples.length];
      if (n >= 1 && n <= plan.clones && slug === `${slugBase(of[1], of[0])}-s${n}`) throw new Error(`the slug ${slug} is taken by a real article`);
    }
  }

  log(`${m.real.length} real articles, ${plan.clones} copies wanted; MySQL has ${done[0]} of them, PostgreSQL ${done[1]}.`);
  const shown = {};
  const progress = (name, n) => {
    const tenth = Math.floor((n / plan.clones) * 10);
    if (shown[name] === tenth) return;
    shown[name] = tenth;
    log(`  ${name}: ${n} copies after ${((Date.now() - started) / 1000).toFixed(0)} s`);
  };
  const timed = async (name, work) => { await work; log(`  ${name}: finished after ${((Date.now() - started) / 1000).toFixed(0)} s`); };
  // Both are awaited even if one fails, so that nothing is left running.
  const results = await Promise.allSettled([timed("MySQL", scaleMysql(my, tables, prefix, mine, plan, done[0], progress)), timed("PostgreSQL", scalePg(pg, theirs, plan, done[1], progress))]);
  const failed = results.filter((r) => r.status === "rejected").map((r) => r.reason.message);
  if (failed.length) throw new Error(failed.join("\n"));

  const [a, b] = await Promise.all(sides.map((side) => side.totals(plan, plan.clones)));
  mustMatch("the totals [articles, slugs, fingerprint, meta rows of copies, term links of copies]", a, b);
  if (a[0] !== String(target)) throw new Error(`expected ${target} articles, found ${a[0]}`);
  const [ta, tb] = await Promise.all(sides.map((side) => side.terms()));
  mustMatch("the term counts", ta, tb);
  log(`Both databases hold the same ${a[0]} articles (fingerprint ${a[2]}), ${a[3]} meta rows and ${a[4]} term links of copies, and ${ta.length} terms in use with equal counts.`);
  log(`Done in ${((Date.now() - started) / 1000).toFixed(1)} s.`);
}

await runTool(
  import.meta,
  "usage: node tools/scale-newsroom.mjs --target 500000 --mysql-container NAME --mysql-db DB [--mysql-user root] [--mysql-pass PASS] --pg-container NAME --pg-db DB [--pg-user USER] [--pg-pass PASS] [--prefix auto] [--type post] [--mysql-tables NAME:COLUMN,...] [--pg-tables NAME:COLUMN,...]",
  (argv) => scaleSite(parseArgs(argv, { ...CONNECTION_ARGS, target: undefined, type: "post", "mysql-tables": undefined, "pg-tables": undefined }, [...CONNECTION_REQUIRED, "target"])),
);
