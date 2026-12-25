// Copies a WordPress site from a live MySQL or MariaDB container into BloodPress on PostgreSQL 18.
//
// usage: node tools/import-wp-mysql.mjs --mysql-container NAME --mysql-db DB [--mysql-user root] [--mysql-pass PASS]
//          --pg-container NAME --pg-db DB [--pg-user USER] [--pg-pass PASS]
//          [--prefix auto] [--site-url http://127.0.0.1:8480] [--replace]
//
// To import a dump, load it into a throwaway container first:
//   gunzip -c SITE.sql.gz | docker exec -i CONTAINER mariadb --binary-mode -uroot -pPASS DB
// Without --binary-mode the client turns \r\n in the dump into \n, which breaks serialized options before they get here.
//
// The import is one transaction: it either replaces the whole target or changes nothing. A target that already holds
// more than the installer's two sample posts is refused without --replace.
//
// WordPress stores lists and maps as serialized PHP. BloodPress stores them as JSON, so every such value in options and
// meta is converted. A value that does not parse (a wrong length, a PHP class) is copied unchanged and counted.
//
// Tables of plugins are not part of WordPress. The summary lists those that hold rows, so that a site with a plugin of
// its own (`SitePlugins.extra_schemas`) knows what to copy into its tables.
import { execFileSync, spawn } from "node:child_process";
import { once } from "node:events";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

const SCHEMA_FILE = new URL("../schema/001_core.sql", import.meta.url);
const schemaSql = () => readFileSync(SCHEMA_FILE, "utf8");
const schemaTables = () => [...schemaSql().matchAll(/CREATE TABLE IF NOT EXISTS (\w+)/g)].map((m) => m[1]);

// ---------------------------------------------------------------------------------------------------------------------
// Command line
// ---------------------------------------------------------------------------------------------------------------------

/** Parses `--name value` and `--name=value`. `spec` maps each name to its default; `false` marks a switch. */
export function parseArgs(argv, spec, required) {
  const out = { ...spec };
  for (let i = 0; i < argv.length; i++) {
    const m = /^--([a-z-]+)(?:=(.*))?$/s.exec(argv[i]);
    if (!m || !(m[1] in spec)) throw new Error(`unknown argument: ${argv[i]}`);
    if (spec[m[1]] === false) out[m[1]] = true;
    else if (m[2] !== undefined) out[m[1]] = m[2];
    else if (++i < argv.length) out[m[1]] = argv[i];
    else throw new Error(`--${m[1]} needs a value`);
  }
  const missing = required.filter((k) => !out[k]);
  if (missing.length) throw new Error(`missing ${missing.map((k) => `--${k}`).join(", ")}`);
  return out;
}

export const CONNECTION_ARGS = {
  "mysql-container": undefined, "mysql-db": undefined, "mysql-user": "root", "mysql-pass": undefined,
  "pg-container": undefined, "pg-db": undefined, "pg-user": undefined, "pg-pass": undefined, prefix: "auto",
};
export const CONNECTION_REQUIRED = ["mysql-container", "mysql-db", "pg-container", "pg-db"];

const containerEnv = (container, ...names) => {
  for (const name of names) {
    try {
      return execFileSync("docker", ["exec", container, "printenv", name], { encoding: "utf8", stdio: ["ignore", "pipe", "ignore"] }).trimEnd();
    } catch { /* not set */ }
  }
  return undefined;
};

/** Runs a client in a container. Secrets travel in the environment, not in the argument list. */
function dockerExec(container, secrets, args) {
  const names = Object.keys(secrets).filter((k) => secrets[k]);
  const env = { ...process.env, ...Object.fromEntries(names.map((k) => [k, secrets[k]])) };
  return spawn("docker", ["exec", "-i", ...names.flatMap((k) => ["-e", k]), container, ...args], { env, stdio: "pipe" });
}

/** Watches a child process: resolves with its output, or fails with what it wrote to stderr. */
function finished(child, what) {
  let stderr = "";
  child.stderr.setEncoding("utf8").on("data", (d) => { stderr = (stderr + d).slice(-8000); });
  // The exit code tells about a broken pipe; the event itself must not end this process.
  child.stdin.on("error", () => {});
  const done = new Promise((resolve, reject) => {
    child.on("error", reject);
    child.on("close", (code) => (code === 0 ? resolve() : reject(new Error(`${what} failed (exit ${code}): ${stderr.trim()}`))));
  });
  done.catch(() => {});
  return done;
}

/**
 * Cuts output into lines. `step` sends one piece of a script and waits until the server is through with it. Without that
 * the client in the container holds the whole script, and goes on with it after this process was stopped.
 */
function lineReader(child, done, onLine) {
  const MARK = "#next";
  let tail = "", passed = () => {};
  child.stdout.setEncoding("utf8").on("data", (d) => {
    const lines = (tail + d).split("\n");
    tail = lines.pop();
    for (const line of lines) if (line === MARK) passed(); else onLine(line);
  });
  return async function step(sql) {
    const next = new Promise((resolve) => { passed = resolve; });
    await feed(child, done, `${sql}\nSELECT '${MARK}';\n`);
    await Promise.race([next, done]);
  };
}

async function feed(child, done, text) {
  if (child.exitCode !== null || child.stdin.destroyed) await done;
  if (!child.stdin.write(text)) await Promise.race([once(child.stdin, "drain"), done]);
}

// ---------------------------------------------------------------------------------------------------------------------
// MySQL
// ---------------------------------------------------------------------------------------------------------------------

export const myIdent = (s) => `\`${s.replaceAll("`", "``")}\``;
export const myStr = (s) => (s === null ? "NULL" : `'${String(s).replace(/[\\'\0\n\r\x1a]/g, (c) => ({ "\\": "\\\\", "'": "\\'", "\0": "\\0", "\n": "\\n", "\r": "\\r", "\x1a": "\\Z" })[c])}'`);

const UNESCAPE = { n: "\n", t: "\t", 0: "\0", "\\": "\\" };

export class Mysql {
  constructor(args) {
    this.container = args["mysql-container"];
    this.db = args["mysql-db"];
    this.user = args["mysql-user"];
    this.pass = args["mysql-pass"] ?? (this.user === "root" ? containerEnv(this.container, "MYSQL_ROOT_PASSWORD", "MARIADB_ROOT_PASSWORD") : undefined);
  }

  spawn(...more) {
    // MariaDB images from version 11 on have no `mysql` command.
    const pick = 'c=$(command -v mysql || command -v mariadb) || { echo "no mysql client in this container" >&2; exit 127; }; exec "$c" "$@"';
    const args = [`-u${this.user}`, "-N", "-B", "--default-character-set=utf8mb4", ...more, this.db];
    return dockerExec(this.container, { MYSQL_PWD: this.pass }, ["sh", "-c", pick, "sh", ...args]);
  }

  /** Runs a script, or the pieces of one, in one session. `onLine` gets each line it prints, as it comes. */
  async run(script, onLine = () => {}) {
    const child = this.spawn("--unbuffered");
    const done = finished(child, "mysql");
    const step = lineReader(child, done, onLine);
    for (const piece of [script].flat()) await step(piece);
    child.stdin.end();
    await done;
  }

  /**
   * Streams the rows of a query in groups. Each value is marked with a first character, because the client prints NULL
   * and the text "NULL" alike. The long timeout keeps the server waiting while PostgreSQL works.
   */
  async *stream(exprs, from) {
    const sql = `SELECT ${exprs.map((e) => `IF(${e} IS NULL, '-', CONCAT('=', ${e}))`).join(", ")} ${from}`;
    const child = this.spawn("--quick", "--init-command=SET SESSION net_write_timeout = 7200");
    const done = finished(child, "mysql");
    child.stdin.end(sql);
    let head = [];
    for await (const chunk of child.stdout) {
      const rows = [];
      let from = 0;
      for (let nl; (nl = chunk.indexOf(10, from)) !== -1; from = nl + 1) {
        const piece = chunk.subarray(from, nl);
        const line = (head.length ? Buffer.concat([...head, piece]) : piece).toString("utf8");
        head = [];
        rows.push(line.split("\t").map((v) => {
          if (v[0] === "-") return null;
          if (v[0] !== "=") throw new Error("a value is larger than MySQL's max_allowed_packet; raise it and try again");
          return v.includes("\\") ? v.slice(1).replace(/\\(.)/gs, (all, c) => UNESCAPE[c] ?? all) : v.slice(1);
        }));
      }
      if (from < chunk.length) head.push(chunk.subarray(from));
      if (rows.length) yield rows;
    }
    await done;
  }

  async all(exprs, from) {
    const out = [];
    for await (const rows of this.stream(exprs, from)) out.push(...rows);
    return out;
  }

  /** Table name -> its columns in order, without generated ones, for the base tables of the database. */
  async tables() {
    const out = new Map();
    const from = "FROM information_schema.columns c JOIN information_schema.tables t ON t.table_schema = c.table_schema AND t.table_name = c.table_name WHERE c.table_schema = DATABASE() AND t.table_type = 'BASE TABLE' AND COALESCE(c.generation_expression, '') = '' ORDER BY c.table_name, c.ordinal_position";
    for (const [table, column] of await this.all(["c.table_name", "c.column_name"], from)) {
      if (!out.has(table)) out.set(table, []);
      out.get(table).push(column);
    }
    return out;
  }
}

/** The table prefix: what stands before `options` where the other WordPress tables are too. */
export function detectPrefix(tables, asked) {
  const complete = (p) => ["options", "posts", "postmeta", "users", "usermeta", "terms", "term_taxonomy", "term_relationships"].every((t) => tables.has(p + t));
  if (asked && asked !== "auto") {
    if (!complete(asked)) throw new Error(`no complete WordPress with the prefix "${asked}" in this database`);
    return asked;
  }
  const found = [...tables.keys()].filter((t) => t.endsWith("options")).map((t) => t.slice(0, -"options".length)).filter(complete);
  if (found.length !== 1) throw new Error(found.length ? `several WordPress sites here; choose one with --prefix: ${found.join(", ")}` : "no WordPress tables in this database");
  return found[0];
}

// ---------------------------------------------------------------------------------------------------------------------
// PostgreSQL
// ---------------------------------------------------------------------------------------------------------------------

const COPY_ESCAPE = { "\\": "\\\\", "\n": "\\n", "\r": "\\r", "\t": "\\t" };
const copyValue = (v) => (v === null || v === undefined ? "\\N" : typeof v === "string" ? v.replace(/[\\\n\r\t]/g, (c) => COPY_ESCAPE[c]) : String(v));
export const copyLine = (row) => `${row.map(copyValue).join("\t")}\n`;
export const pgStr = (s) => `'${s.replaceAll("'", "''")}'`;
/** A `text[]` literal. */
const pgArray = (items) => `{${items.map((s) => `"${s.replace(/["\\]/g, "\\$&")}"`).join(",")}}`;

export class Pg {
  constructor(args) {
    this.container = args["pg-container"];
    this.db = args["pg-db"];
    this.user = args["pg-user"] ?? containerEnv(this.container, "POSTGRES_USER") ?? "postgres";
    this.pass = args["pg-pass"];
  }

  /** A psql session fed piece by piece. It stops at the first error, which rolls an open transaction back. */
  session(onLine) {
    const child = dockerExec(this.container, { PGPASSWORD: this.pass }, ["psql", "-X", "-q", "-A", "-t", "-F", "\t", "-v", "ON_ERROR_STOP=1", "-U", this.user, "-d", this.db]);
    const done = finished(child, "psql");
    const lines = [];
    const step = lineReader(child, done, (line) => { lines.push(line); onLine?.(line); });
    // Without parallel workers: containers have 64 MB of shared memory unless told otherwise.
    child.stdin.write("SET client_min_messages = warning; SET timezone = 'UTC'; SET max_parallel_workers_per_gather = 0; SET max_parallel_maintenance_workers = 0; SET maintenance_work_mem = '256MB'; SET work_mem = '64MB';\n");
    return {
      write: (text) => feed(child, done, text),
      step,
      async close() {
        child.stdin.end();
        await done;
        return lines;
      },
      abort() { child.kill(); },
    };
  }

  /** Runs a script and returns the rows it prints, split into columns. */
  async run(sql, onLine) {
    const s = this.session(onLine);
    await s.write(`${sql}\n`);
    return (await s.close()).map((l) => l.split("\t"));
  }
}

/**
 * Rebuilds everything BloodPress derives from posts and links: term feed, term counts and the status, author and month
 * counters. Follows the rules of the write paths in packages/bp_db (see `drift` in db_tests.blood).
 */
export const REBUILD_SQL = `
TRUNCATE bp_term_feed, bp_post_status_counts, bp_post_author_counts, bp_post_month_counts;
INSERT INTO bp_term_feed (term_taxonomy_id, post_id, post_type, post_status, post_date)
  SELECT r.term_taxonomy_id, p.id, p.post_type, p.post_status, p.post_date
  FROM bp_term_relationships r JOIN bp_posts p ON p.id = r.object_id ORDER BY 1, 2;
UPDATE bp_term_taxonomy tt SET count = COALESCE(n.n, 0)
  FROM bp_term_taxonomy a LEFT JOIN (
    SELECT term_taxonomy_id, count(*) AS n FROM bp_term_feed
    WHERE post_status = 'publish' OR (post_type = 'attachment' AND post_status = 'inherit') GROUP BY 1
  ) n USING (term_taxonomy_id)
  WHERE tt.term_taxonomy_id = a.term_taxonomy_id AND tt.count <> COALESCE(n.n, 0);
INSERT INTO bp_post_status_counts (post_type, post_status, total) SELECT post_type, post_status, count(*) FROM bp_posts GROUP BY 1, 2;
INSERT INTO bp_post_author_counts (post_type, post_status, post_author, total) SELECT post_type, post_status, post_author, count(*) FROM bp_posts GROUP BY 1, 2, 3;
INSERT INTO bp_post_month_counts (post_type, year, month, total)
  SELECT post_type, EXTRACT(YEAR FROM post_date), EXTRACT(MONTH FROM post_date), count(*)
  FROM bp_posts WHERE post_status NOT IN ('trash', 'auto-draft') GROUP BY 1, 2, 3;
`;

/** Moves every identity sequence past the ids in use. Posts also stay clear of revision ids, as in WordPress. */
export const sequencesSql = () => `
DO $seq$
DECLARE r record; top bigint;
BEGIN
  FOR r IN SELECT table_name AS t, column_name AS c FROM information_schema.columns
           WHERE table_schema = current_schema() AND is_identity = 'YES' AND table_name = ANY('${pgArray(schemaTables())}'::text[]) LOOP
    EXECUTE format('SELECT COALESCE(max(%I), 0) FROM %I', r.c, r.t) INTO top;
    IF r.t = 'bp_posts' THEN top := GREATEST(top, (SELECT COALESCE(max(id), 0) FROM bp_post_revisions)); END IF;
    PERFORM setval(pg_get_serial_sequence(quote_ident(r.t), r.c), GREATEST(top, 1), top > 0);
  END LOOP;
END $seq$;
`;

/** Also sets the visibility map, without which index-only scans keep visiting the table. */
export const analyzeSql = () => `VACUUM (ANALYZE, PARALLEL 0) ${schemaTables().join(", ")};\n`;

// ---------------------------------------------------------------------------------------------------------------------
// Values
// ---------------------------------------------------------------------------------------------------------------------

const utf8 = new TextDecoder("utf-8", { fatal: true, ignoreBOM: true });
/** PostgreSQL text and jsonb hold no NUL, and jsonb no half of a surrogate pair. */
const clean = (s) => s.replaceAll("\0", "").toWellFormed();

/**
 * Serialized PHP to JSON text, or null when `text` is not an array or a plain object. The JSON is written directly,
 * since a JavaScript object would move integer-like keys to the front and round large integers.
 */
export function phpToJson(text) {
  const src = text.trim();
  if (!/^(a:\d+:\{|O:8:"stdClass":\d+:\{)/.test(src) || !src.endsWith("}")) return null;
  const b = Buffer.from(src);
  let at = 0;
  const bad = () => { throw new SyntaxError(`bad serialized value at byte ${at}`); };
  const expect = (s) => { for (const c of Buffer.from(s)) if (b[at++] !== c) bad(); };
  const until = (stop) => {
    const end = b.indexOf(stop, at);
    if (end === -1) bad();
    const s = b.latin1Slice(at, end);
    at = end + 1;
    return s;
  };
  const size = () => { const s = until(":"); return /^\d+$/.test(s) ? Number(s) : bad(); };
  const string = () => {
    const n = size();
    expect('"');
    if (at + n > b.length) bad();
    const s = utf8.decode(b.subarray(at, at + n));
    at += n;
    expect('"');
    return clean(s);
  };
  const members = (list) => {
    const n = size();
    expect("{");
    const keys = [], values = [];
    for (let i = 0; i < n; i++) {
      const type = b[at];
      at += 2;
      if (type === 0x69 /* i */) { const k = until(";"); if (k !== String(i)) list = false; keys.push(k); }
      else if (type === 0x73 /* s */) { keys.push(string()); expect(";"); list = false; }
      else bad();
      values.push(value());
    }
    expect("}");
    return list ? `[${values.join(",")}]` : `{${values.map((v, i) => `${JSON.stringify(keys[i])}:${v}`).join(",")}}`;
  };
  const value = () => {
    const type = String.fromCharCode(b[at]);
    at += 2;
    switch (type) {
      case "N": return "null";
      case "b": return until(";") === "1" ? "true" : "false";
      case "i": { const s = until(";"); return /^-?\d+$/.test(s) ? s : bad(); }
      case "d": { const s = until(";"); return /^-?\d+(\.\d+)?([eE][+-]?\d+)?$/.test(s) ? s : bad(); }
      case "s": { const s = string(); expect(";"); return JSON.stringify(s); }
      case "a": return members(true);
      case "O": if (string() !== "stdClass") bad(); expect(":"); return members(false);
      default: return bad();
    }
  };
  const out = value();
  if (at !== b.length) bad();
  return out;
}

/** A MySQL date, or null for `0000-00-00` and dates with a zero month or day. */
const mysqlDate = (s) => (s !== null && /^(?!0000)\d{4}-(?!00)\d\d-(?!00)\d\d/.test(s) ? s : null);

// ---------------------------------------------------------------------------------------------------------------------
// Staging: rows go into temporary tables first, so that links to missing rows can be left out and counted
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What to read of each table: staging table -> [MySQL table, {column: [kind, source column, ...]}]. The first source
 * column that exists is used, and the column's own name is always tried last. Kinds: t text, i integer,
 * d date, p text that may be serialized PHP (which adds a `<column>_json` flag).
 */
const STAGES = {
  s_users: ["users", { id: ["i", "ID"], user_login: ["t"], user_pass: ["t"], user_nicename: ["t"], user_email: ["t"], user_url: ["t"], user_registered: ["d"], user_activation_key: ["t"], user_status: ["i"], display_name: ["t"] }],
  s_usermeta: ["usermeta", { id: ["i", "umeta_id"], user_id: ["i"], k: ["t", "meta_key"], v: ["p", "meta_value"] }],
  s_posts: ["posts", {
    id: ["i", "ID"], post_author: ["i"], post_date: ["d"], post_date_gmt: ["d"], post_content: ["t"], post_title: ["t"], post_excerpt: ["t"], post_status: ["t"],
    comment_status: ["t"], ping_status: ["t"], post_password: ["t"], post_name: ["t"], to_ping: ["t"], pinged: ["t"], post_modified: ["d"], post_modified_gmt: ["d"],
    post_content_filtered: ["t"], post_parent: ["i"], guid: ["t"], menu_order: ["i"], post_type: ["t"], post_mime_type: ["t"],
  }],
  s_postmeta: ["postmeta", { id: ["i", "meta_id"], post_id: ["i"], k: ["t", "meta_key"], v: ["p", "meta_value"] }],
  s_terms: ["terms", { term_id: ["i"], name: ["t"], slug: ["t"], term_group: ["i"], term_order: ["i"] }],
  s_tt: ["term_taxonomy", { id: ["i", "term_taxonomy_id"], term_id: ["i"], taxonomy: ["t"], description: ["t"], parent: ["i"] }],
  s_termmeta: ["termmeta", { id: ["i", "meta_id"], term_id: ["i"], k: ["t", "meta_key"], v: ["p", "meta_value"] }],
  s_rel: ["term_relationships", { object_id: ["i"], tt: ["i", "term_taxonomy_id"], term_order: ["i"] }],
  s_comments: ["comments", {
    id: ["i", "comment_ID"], post_id: ["i", "comment_post_ID"], author: ["t", "comment_author"], email: ["t", "comment_author_email"], url: ["t", "comment_author_url"], ip: ["t", "comment_author_IP"],
    date: ["d", "comment_date"], date_gmt: ["d", "comment_date_gmt"], content: ["t", "comment_content"], karma: ["i", "comment_karma"], approved: ["t", "comment_approved"], agent: ["t", "comment_agent"],
    type: ["t", "comment_type"], parent: ["i", "comment_parent"], user_id: ["i"],
  }],
  s_commentmeta: ["commentmeta", { id: ["i", "meta_id"], comment_id: ["i"], k: ["t", "meta_key"], v: ["p", "meta_value"] }],
};
const PG_TYPES = { t: "text", i: "bigint", d: "timestamptz", p: "text" };
/** Bookkeeping that nobody misses, so it is not reported as left behind. */
const QUIET_COLUMNS = new Set(["id", "blog_id", "site_key", "created_at", "updated_at", "comment_count", "count"]);

/** Reads one table of `STAGES` into its staging table. A table the site does not have gives an empty one. */
async function stage(ctx, name) {
  const { my, pg, tables, prefix, stats } = ctx;
  const [source, spec] = STAGES[name];
  const table = [prefix + source].find((t) => tables.has(t));
  const columns = Object.entries(spec);
  await pg.write(`CREATE TEMP TABLE ${name} (${columns.map(([c, [kind]]) => `${c} ${PG_TYPES[kind]}${kind === "p" ? `, ${c}_json boolean` : ""}`).join(", ")}) ON COMMIT DROP;\n`);
  if (!table) return;
  ctx.used.add(table);
  const have = new Map(tables.get(table).map((c) => [c.toLowerCase(), c]));
  const picked = columns.map(([c, [, ...names]]) => [...names, c].map((n) => have.get(n.toLowerCase())).find(Boolean));
  const left = [...have.values()].filter((c) => !picked.includes(c) && !QUIET_COLUMNS.has(c.toLowerCase()));
  if (left.length) ctx.leftColumns.push([table, left]);

  await pg.write(`COPY ${name} FROM STDIN;\n`);
  let count = 0;
  for await (const rows of my.stream(picked.map((c) => (c ? myIdent(c) : "NULL")), `FROM ${myIdent(table)}`)) {
    let text = "";
    for (const row of rows) {
      const out = [];
      columns.forEach(([column, [kind]], i) => {
        let v = row[i];
        if (v !== null && v.includes("\0")) { v = v.replaceAll("\0", ""); stats.nul++; }
        if (kind === "d") out.push(mysqlDate(v));
        else if (kind === "p") out.push(...convertValue(ctx, row[i] ?? "", v));
        else out.push(v);
      });
      text += copyLine(out);
      ctx.onRow?.[name]?.(row);
    }
    count += rows.length;
    await pg.write(text);
  }
  await pg.write("\\.\n");
  await pg.write(`ANALYZE ${name};\n`);
  stats.read[name] = count;
}

/** [value to store, whether it is JSON made from serialized PHP]. `raw` still has the NULs that lengths count. */
function convertValue(ctx, raw, plain) {
  try {
    const json = phpToJson(raw);
    if (json !== null) { ctx.stats.converted++; return [json, true]; }
  } catch {
    ctx.stats.unparsed++;
  }
  return [plain ?? "", false];
}

// ---------------------------------------------------------------------------------------------------------------------
// Options and roles
// ---------------------------------------------------------------------------------------------------------------------

/** WordPress's own caches and schedules, which mean nothing to BloodPress. */
const SKIPPED_OPTION = /^(_transient_|_site_transient_|rewrite_rules$|cron$)/;
const BUILTIN_ROLES = ["administrator", "editor", "author", "contributor", "subscriber"];

async function copyOptions(ctx) {
  const { my, pg, prefix, stats, args } = ctx;
  const url = args["site-url"]?.replace(/\/+$/, "");
  const options = new Map();
  ctx.roles = new Set(BUILTIN_ROLES);
  ctx.used.add(`${prefix}options`);
  for await (const rows of my.stream(["option_name", "option_value", "autoload"], `FROM ${myIdent(`${prefix}options`)} ORDER BY option_id`)) {
    for (let [name, raw, autoload] of rows) {
      name = clean(name);
      raw ??= "";
      stats.options++;
      if (SKIPPED_OPTION.test(name)) { stats.skippedOptions++; continue; }
      let [value] = convertValue(ctx, raw, clean(raw));
      if (url && (name === "siteurl" || name === "home")) value = url;
      if (name === `${prefix}user_roles`) {
        try { Object.keys(JSON.parse(value)).forEach((r) => ctx.roles.add(r)); } catch { /* reported as unparsed */ }
        name = "wp_user_roles";
      }
      options.set(name, [name, value, ["yes", "on", "auto", "auto-on"].includes(autoload)]);
    }
  }
  stats.imported.bp_options = options.size;
  // Without this, `bloodpress init-db` takes the database for a new site and adds its sample content.
  options.set("bp_schema_version", ["bp_schema_version", "1", true]);
  await pg.write(`COPY bp_options (option_name, option_value, autoload) FROM STDIN;\n${[...options.values()].map(copyLine).join("")}\\.\n`);
}

/** `{"editor": true, "edit_x": true}` holds roles and single capabilities side by side. */
function readCapabilities(ctx, [, userId, key, value]) {
  if (key !== `${ctx.prefix}capabilities`) return;
  let caps;
  try { caps = JSON.parse(phpToJson(value ?? "") ?? "{}"); } catch { return; }
  const on = (v) => v === true || v === 1 || v === "1";
  const roles = Object.keys(caps).filter((k) => ctx.roles.has(k) && on(caps[k]));
  const extra = Object.fromEntries(Object.entries(caps).filter(([k]) => !ctx.roles.has(k)).map(([k, v]) => [k, on(v)]));
  roles.filter((r) => !BUILTIN_ROLES.includes(r)).forEach((r) => ctx.customRoles.add(r));
  ctx.caps.push([userId, pgArray(roles), JSON.stringify(extra)]);
}

// ---------------------------------------------------------------------------------------------------------------------
// From staging into the schema
// ---------------------------------------------------------------------------------------------------------------------

/** Post meta that lives in columns or tables of its own, or is too big to repeat in the row every listing reads. */
const NOT_FOLDED = ["_edit_lock", "_edit_last", "_thumbnail_id", "_wp_page_template", "_wp_attachment_metadata"];
const list = (items) => items.map((s) => `'${s}'`).join(", ");
/** The first value of a key per post, as `get_post_meta(…, true)` returns it. */
const firstMeta = (keys) => `(SELECT DISTINCT ON (post_id, k) post_id, k, v, v_json FROM s_postmeta WHERE k IN (${list(keys)}) ORDER BY post_id, k, id)`;
const whole = (v) => `(CASE WHEN ${v} ~ '^[0-9]{1,18}$' THEN ${v}::bigint END)`;

const transformSql = (prefix) => `
-- The site's time zone, to complete a date that WordPress has only in local time (drafts) or only in UTC.
CREATE TEMP TABLE s_zone ON COMMIT DROP AS SELECT
  COALESCE((SELECT name FROM pg_timezone_names WHERE name = (SELECT option_value FROM bp_options WHERE option_name = 'timezone_string')), '') AS tz,
  COALESCE((SELECT option_value::float8 FROM bp_options WHERE option_name = 'gmt_offset' AND option_value ~ '^-?[0-9]{1,2}([.][0-9]+)?$'), 0) * interval '1 hour' AS off;
-- Local times are stored as if they were UTC, which is how packages/bp_db reads them.
CREATE FUNCTION pg_temp.local_of(x timestamptz) RETURNS timestamptz LANGUAGE sql STABLE AS
  $$ SELECT CASE WHEN tz <> '' THEN (x AT TIME ZONE tz) AT TIME ZONE 'UTC' ELSE x + off END FROM pg_temp.s_zone $$;
CREATE FUNCTION pg_temp.gmt_of(x timestamptz) RETURNS timestamptz LANGUAGE sql STABLE AS
  $$ SELECT CASE WHEN tz <> '' THEN (x AT TIME ZONE 'UTC') AT TIME ZONE tz ELSE x - off END FROM pg_temp.s_zone $$;

-- Users. WordPress does not enforce unique logins and slugs; a second one gets -dup<id> appended;
-- a plain -<id> can be the real slug of someone else.
INSERT INTO bp_users (id, user_login, user_pass, user_nicename, user_email, user_url, user_registered, user_activation_key, user_status, display_name,
    first_name, last_name, nickname, description, locale, roles, extra_caps, admin_color, rich_editing, syntax_highlighting, show_admin_bar_front)
  SELECT u.id, CASE WHEN u.nl > 1 THEN u.user_login || '-dup' || u.id ELSE u.user_login END, COALESCE(u.user_pass, ''),
    CASE WHEN u.ns > 1 OR u.user_nicename = '' THEN COALESCE(NULLIF(u.user_nicename, ''), 'user') || '-dup' || u.id ELSE u.user_nicename END, COALESCE(u.user_email, ''), COALESCE(u.user_url, ''),
    COALESCE(u.user_registered, now()), COALESCE(u.user_activation_key, ''), COALESCE(u.user_status, 0), COALESCE(u.display_name, ''),
    COALESCE(m.first_name, ''), COALESCE(m.last_name, ''), COALESCE(m.nickname, ''), COALESCE(m.description, ''), COALESCE(m.locale, ''),
    COALESCE(c.roles, '{}'), COALESCE(c.extra, '{}'), COALESCE(NULLIF(m.admin_color, ''), 'modern'),
    COALESCE(m.rich_editing, 'true') <> 'false', COALESCE(m.syntax_highlighting, 'true') <> 'false', COALESCE(m.admin_bar, 'true') <> 'false'
  FROM (SELECT *, row_number() OVER (PARTITION BY user_login ORDER BY id) AS nl, row_number() OVER (PARTITION BY user_nicename ORDER BY id) AS ns FROM s_users) u
  LEFT JOIN (
    SELECT user_id, max(v) FILTER (WHERE k = 'first_name') AS first_name, max(v) FILTER (WHERE k = 'last_name') AS last_name, max(v) FILTER (WHERE k = 'nickname') AS nickname,
      max(v) FILTER (WHERE k = 'description') AS description, max(v) FILTER (WHERE k = 'locale') AS locale, max(v) FILTER (WHERE k = 'admin_color') AS admin_color,
      max(v) FILTER (WHERE k = 'rich_editing') AS rich_editing, max(v) FILTER (WHERE k = 'syntax_highlighting') AS syntax_highlighting, max(v) FILTER (WHERE k = 'show_admin_bar_front') AS admin_bar
    FROM s_usermeta GROUP BY user_id
  ) m ON m.user_id = u.id
  LEFT JOIN (SELECT DISTINCT ON (user_id) * FROM s_caps) c ON c.user_id = u.id;
-- BloodPress always uses the prefix wp_ in the names of such keys. Login sessions stay behind.
INSERT INTO bp_usermeta (umeta_id, user_id, meta_key, meta_value)
  SELECT m.id, m.user_id, CASE WHEN starts_with(m.k, ${pgStr(prefix)}) THEN 'wp_' || substr(m.k, ${prefix.length + 1}) ELSE m.k END, m.v
  FROM s_usermeta m JOIN bp_users u ON u.id = m.user_id WHERE COALESCE(m.k, '') NOT IN ('', 'session_tokens');

-- Terms
INSERT INTO bp_terms (term_id, name, slug, term_group, term_order) SELECT term_id, name, slug, COALESCE(term_group, 0), COALESCE(term_order, 0) FROM s_terms;
INSERT INTO bp_term_taxonomy (term_taxonomy_id, term_id, taxonomy, description, parent)
  SELECT s.id, s.term_id, s.taxonomy, COALESCE(s.description, ''), COALESCE(s.parent, 0) FROM s_tt s JOIN bp_terms t ON t.term_id = s.term_id ON CONFLICT DO NOTHING;
INSERT INTO bp_termmeta (meta_id, term_id, meta_key, meta_value) SELECT m.id, m.term_id, m.k, m.v FROM s_termmeta m JOIN bp_terms t USING (term_id) WHERE COALESCE(m.k, '') <> '';

-- Posts, with their hot meta in columns. Keys with one value are also folded into the meta document.
CREATE TEMP TABLE s_fold ON COMMIT DROP AS
  SELECT post_id, jsonb_object_agg(k, CASE WHEN j THEN v::jsonb ELSE to_jsonb(v) END) AS meta
  FROM (SELECT post_id, k, any_value(v) AS v, any_value(v_json) AS j FROM s_postmeta WHERE k <> '' AND k NOT IN (${list(NOT_FOLDED)}) GROUP BY 1, 2 HAVING count(*) = 1) one GROUP BY 1;
CREATE UNIQUE INDEX ON s_fold (post_id);
CREATE TEMP TABLE s_sticky ON COMMIT DROP AS
  SELECT DISTINCT x::bigint AS id FROM bp_options, jsonb_array_elements_text(CASE WHEN option_value LIKE '[%' THEN option_value::jsonb ELSE '[]' END) AS x WHERE option_name = 'sticky_posts' AND x ~ '^[0-9]{1,18}$';
-- The editor's main category, as Yoast SEO or Rank Math keep it. One the post no longer has does not count.
CREATE TEMP TABLE s_main ON COMMIT DROP AS
  SELECT DISTINCT ON (c.post_id) c.post_id, c.term_id FROM (
    SELECT post_id, ${whole("v")} AS term_id, CASE k WHEN '_yoast_wpseo_primary_category' THEN 0 ELSE 1 END AS rank FROM ${firstMeta(["_yoast_wpseo_primary_category", "rank_math_primary_category"])} y
  ) c JOIN bp_term_taxonomy tt ON tt.term_id = c.term_id AND tt.taxonomy = 'category' JOIN s_rel r ON r.object_id = c.post_id AND r.tt = tt.term_taxonomy_id
  ORDER BY c.post_id, c.rank;
CREATE TEMP TABLE s_format ON COMMIT DROP AS
  SELECT r.object_id AS post_id, min(regexp_replace(t.slug, '^post-format-', '')) AS format
  FROM s_rel r JOIN bp_term_taxonomy tt ON tt.term_taxonomy_id = r.tt AND tt.taxonomy = 'post_format' JOIN bp_terms t ON t.term_id = tt.term_id GROUP BY 1;
ANALYZE s_fold, s_main, s_format, s_sticky;
INSERT INTO bp_posts (id, post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_password, post_name, to_ping, pinged,
    post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, menu_order, post_type, post_mime_type, featured_media, is_sticky, post_format, page_template, primary_category_id, meta)
  SELECT p.id, COALESCE(p.post_author, 0),
    COALESCE(p.post_date, pg_temp.local_of(COALESCE(p.post_date_gmt, p.post_modified_gmt, now()))), COALESCE(p.post_date_gmt, pg_temp.gmt_of(p.post_date), p.post_modified_gmt, now()),
    COALESCE(p.post_content, ''), COALESCE(p.post_title, ''), COALESCE(p.post_excerpt, ''), p.post_status, p.comment_status, p.ping_status, COALESCE(p.post_password, ''), COALESCE(p.post_name, ''),
    COALESCE(p.to_ping, ''), COALESCE(p.pinged, ''),
    COALESCE(p.post_modified, pg_temp.local_of(p.post_modified_gmt), p.post_date, now()), COALESCE(p.post_modified_gmt, pg_temp.gmt_of(p.post_modified), p.post_date_gmt, now()),
    COALESCE(p.post_content_filtered, ''), COALESCE(p.post_parent, 0), COALESCE(p.guid, ''), COALESCE(p.menu_order, 0), p.post_type, COALESCE(p.post_mime_type, ''),
    COALESCE(${whole("h.thumb")}, 0), st.id IS NOT NULL, COALESCE(NULLIF(f.format, ''), 'standard'), COALESCE(NULLIF(h.template, 'default'), ''), COALESCE(mc.term_id, 0), COALESCE(m.meta, '{}')
  FROM s_posts p
  LEFT JOIN s_fold m ON m.post_id = p.id LEFT JOIN s_sticky st ON st.id = p.id LEFT JOIN s_main mc ON mc.post_id = p.id LEFT JOIN s_format f ON f.post_id = p.id
  LEFT JOIN (SELECT post_id, max(v) FILTER (WHERE k = '_thumbnail_id') AS thumb, max(v) FILTER (WHERE k = '_wp_page_template') AS template FROM ${firstMeta(["_thumbnail_id", "_wp_page_template"])} x GROUP BY 1) h ON h.post_id = p.id
  WHERE p.post_type <> 'revision' ORDER BY p.id;

-- Revisions. There can be one autosave per post and author; older ones stay as plain revisions.
INSERT INTO bp_post_revisions (id, post_id, author_id, is_autosave, post_title, post_content, post_excerpt, post_name, meta, created_at)
  SELECT r.id, r.post_parent, r.post_author, r.auto AND row_number() OVER (PARTITION BY r.post_parent, r.post_author, r.auto ORDER BY r.post_modified_gmt DESC NULLS LAST, r.id DESC) = 1,
    COALESCE(r.post_title, ''), COALESCE(r.post_content, ''), COALESCE(r.post_excerpt, ''), COALESCE(r.post_name, ''), COALESCE(m.meta, '{}'),
    COALESCE(r.post_date_gmt, r.post_modified_gmt, pg_temp.gmt_of(r.post_date), now())
  FROM (SELECT *, post_name LIKE '%-autosave-v%' AS auto FROM s_posts WHERE post_type = 'revision') r JOIN bp_posts p ON p.id = r.post_parent LEFT JOIN s_fold m ON m.post_id = r.id;

INSERT INTO bp_postmeta (meta_id, post_id, meta_key, meta_value)
  SELECT m.id, m.post_id, m.k, m.v FROM s_postmeta m JOIN bp_posts p ON p.id = m.post_id WHERE COALESCE(m.k, '') NOT IN ('', '_edit_lock', '_edit_last') ORDER BY m.post_id, m.id;
-- _edit_lock is "<unix time>:<user>". A post that was only saved gets a lock from 1970, which has expired.
INSERT INTO bp_post_locks (post_id, user_id, locked_at, last_user_id)
  SELECT l.post_id, COALESCE(${whole("split_part(l.held, ':', 2)")}, ${whole("l.last")}, 0), COALESCE(${whole("split_part(l.held, ':', 1)")}, 0), COALESCE(${whole("l.last")}, 0)
  FROM (SELECT post_id, max(v) FILTER (WHERE k = '_edit_lock') AS held, max(v) FILTER (WHERE k = '_edit_last') AS last FROM ${firstMeta(["_edit_lock", "_edit_last"])} x GROUP BY 1) l JOIN bp_posts p ON p.id = l.post_id;

INSERT INTO bp_term_relationships (object_id, term_taxonomy_id, term_order)
  SELECT r.object_id, r.tt, COALESCE(r.term_order, 0) FROM s_rel r JOIN bp_posts p ON p.id = r.object_id JOIN bp_term_taxonomy tt ON tt.term_taxonomy_id = r.tt;

INSERT INTO bp_comments (comment_id, comment_post_id, comment_author, comment_author_email, comment_author_url, comment_author_ip, comment_date, comment_date_gmt, comment_content, comment_karma,
    comment_approved, comment_agent, comment_type, comment_parent, user_id, meta)
  SELECT c.id, c.post_id, COALESCE(c.author, ''), COALESCE(c.email, ''), COALESCE(c.url, ''), COALESCE(c.ip, ''),
    COALESCE(c.date, pg_temp.local_of(c.date_gmt), now()), COALESCE(c.date_gmt, pg_temp.gmt_of(c.date), now()),
    COALESCE(c.content, ''), COALESCE(c.karma, 0), c.approved, COALESCE(c.agent, ''), COALESCE(NULLIF(c.type, ''), 'comment'), COALESCE(c.parent, 0), COALESCE(c.user_id, 0), COALESCE(m.meta, '{}')
  FROM s_comments c JOIN bp_posts p ON p.id = c.post_id
  LEFT JOIN (
    SELECT comment_id, jsonb_object_agg(k, CASE WHEN v_json THEN v::jsonb ELSE to_jsonb(v) END) AS meta
    FROM (SELECT DISTINCT ON (comment_id, k) * FROM s_commentmeta WHERE k <> '' ORDER BY comment_id, k, id) one GROUP BY 1
  ) m ON m.comment_id = c.id;
UPDATE bp_posts p SET comment_count = n.n
  FROM (SELECT comment_post_id, count(*) AS n FROM bp_comments WHERE comment_approved = '1' AND comment_type NOT IN ('note', 'reaction') GROUP BY 1) n WHERE n.comment_post_id = p.id;
`;

// ---------------------------------------------------------------------------------------------------------------------
// The import
// ---------------------------------------------------------------------------------------------------------------------

/** Rows read -> where they went, for the summary. */
const SUMMARY = [
  ["users", "s_users", "bp_users"], ["usermeta", "s_usermeta", "bp_usermeta"], ["terms", "s_terms", "bp_terms"], ["term_taxonomy", "s_tt", "bp_term_taxonomy"], ["termmeta", "s_termmeta", "bp_termmeta"],
  ["posts (not revisions)", "s_posts WHERE post_type <> 'revision'", "bp_posts"], ["posts (revisions)", "s_posts WHERE post_type = 'revision'", "bp_post_revisions"],
  ["postmeta", "s_postmeta WHERE k NOT IN ('_edit_lock', '_edit_last')", "bp_postmeta"], ["postmeta (locks, posts)", "(SELECT DISTINCT post_id FROM s_postmeta WHERE k IN ('_edit_lock', '_edit_last')) x", "bp_post_locks"],
  ["term_relationships", "s_rel", "bp_term_relationships"], ["comments", "s_comments", "bp_comments"],
];

export async function importSite(args, log = console.log) {
  const started = Date.now();
  const my = new Mysql(args), target = new Pg(args);
  const tables = await my.tables();
  const prefix = detectPrefix(tables, args.prefix);
  log(`Importing "${prefix}*" from ${my.container}/${my.db} into ${target.container}/${target.db}`);

  const [[found]] = await target.run(`${schemaSql()}\nSELECT count(*) FROM (SELECT 1 FROM bp_posts WHERE post_name NOT IN ('hello-world', 'sample-page') LIMIT 1) x;`);
  if (found !== "0" && !args.replace) throw new Error(`${target.db} already has content; add --replace to delete it and import again`);

  const pg = target.session();
  const ctx = {
    args, my, pg, tables, prefix, used: new Set(), leftColumns: [], caps: [], customRoles: new Set(),
    stats: { read: {}, imported: {}, nul: 0, converted: 0, unparsed: 0, options: 0, skippedOptions: 0 },
  };
  ctx.onRow = { s_usermeta: (row) => readCapabilities(ctx, row) };
  let lines;
  try {
    await pg.write(`BEGIN;\nTRUNCATE ${schemaTables().join(", ")} RESTART IDENTITY;\n`);
    await copyOptions(ctx);
    for (const name of Object.keys(STAGES)) await stage(ctx, name);
    await pg.write(`CREATE TEMP TABLE s_caps (user_id bigint, roles text[], extra jsonb) ON COMMIT DROP;\nCOPY s_caps FROM STDIN;\n${ctx.caps.map(copyLine).join("")}\\.\n`);
    await pg.step(`${transformSql(prefix)}${REBUILD_SQL}${sequencesSql()}`);
    await pg.write(SUMMARY.map(([label, from, to]) => `SELECT '${label}', (SELECT count(*) FROM ${from}), '${to}', (SELECT count(*) FROM ${to});\n`).join(""));
    await pg.write("COMMIT;\n");
    lines = await pg.close();
  } catch (e) {
    pg.abort();
    throw e;
  }
  await target.run(analyzeSql());

  const { stats } = ctx;
  log("\n| WordPress | Read | BloodPress | Stored |\n| --- | ---: | --- | ---: |");
  for (const line of lines) {
    const [label, read, to, stored] = line.split("\t");
    stats.imported[to] = Number(stored);
    if (read !== "0" || stored !== "0") log(`| ${label} | ${read} | ${to} | ${stored}${read === stored ? "" : " (*)"} |`);
  }
  log(`| options | ${stats.options} | bp_options | ${stats.imported.bp_options} |`);
  log("\n(*) The rest points to a post, term or user that is gone, repeats a unique key, or is of a kind BloodPress has no place for.");
  log(`${stats.skippedOptions} options were transients, cron or rewrite rules and were left out. ${stats.converted} serialized PHP values became JSON.`);
  if (stats.unparsed) log(`${stats.unparsed} serialized values did not parse and were copied unchanged.`);
  if (stats.nul) log(`${stats.nul} values held NUL characters, which PostgreSQL cannot store; those characters were dropped.`);
  if (ctx.customRoles.size) log(`BloodPress has no such roles, so users with only these have no rights yet: ${[...ctx.customRoles].join(", ")}`);
  await reportLeftovers(ctx, log);
  log(`Done in ${((Date.now() - started) / 1000).toFixed(1)} s.`);
  return stats;
}

/** Lists what stayed in MySQL, so that nothing goes missing silently. */
async function reportLeftovers(ctx, log) {
  const { my, tables, used, leftColumns } = ctx;
  const filled = [];
  for (const [table, columns] of leftColumns) {
    const counts = await my.all(columns.map((c) => `COALESCE(SUM(CONCAT(${myIdent(c)}) NOT IN ('', '0')), 0)`), `FROM ${myIdent(table)}`);
    columns.forEach((c, i) => { if (counts[0][i] !== "0") filled.push(`${table}.${c} (${counts[0][i]})`); });
  }
  if (filled.length) log(`Columns without a counterpart, with their filled rows: ${filled.join(", ")}`);
  const rest = [...tables.keys()].filter((t) => !used.has(t));
  if (!rest.length) return;
  const [counts] = await my.all(rest.map((t) => `(SELECT COUNT(*) FROM ${myIdent(t)})`), "");
  const held = rest.map((t, i) => [t, counts[i]]).filter(([, n]) => n !== "0");
  if (held.length) log(`Tables without a counterpart, with their rows: ${held.map(([t, n]) => `${t} (${n})`).join(", ")}`);
}

/** Runs a command line tool: prints errors without a stack trace. */
export async function runTool(meta, usage, fn) {
  if (process.argv[1] !== fileURLToPath(meta.url)) return;
  const argv = process.argv.slice(2);
  if (!argv.length || argv.includes("--help")) { console.error(usage); process.exit(argv.length ? 0 : 2); }
  try { await fn(argv); } catch (e) { console.error(`error: ${e.message}`); process.exit(1); }
}

await runTool(
  import.meta,
  "usage: node tools/import-wp-mysql.mjs --mysql-container NAME --mysql-db DB [--mysql-user root] [--mysql-pass PASS] --pg-container NAME --pg-db DB [--pg-user USER] [--pg-pass PASS] [--prefix auto] [--site-url URL] [--replace]",
  (argv) => importSite(parseArgs(argv, { ...CONNECTION_ARGS, "site-url": undefined, replace: false }, CONNECTION_REQUIRED)),
);
