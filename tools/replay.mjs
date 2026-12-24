// Runs captured MySQL queries on MySQL, and their translations on PostgreSQL, and compares each result.
// usage: node replay.mjs MODULES_DIR BLOODPRESS_BINARY QUERIES.b64 mysql/compat.sql MYSQL_URL POSTGRES_URL
// Both servers must be throwaway ones: it drops and creates a database named bloodpress_replay.
import { execFileSync } from "node:child_process";
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { createRequire } from "node:module";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";

const [modules, binary, queriesFile, compatFile, mysqlUrl, pgUrl] = process.argv.slice(2);
const require = createRequire(join(resolve(modules), "package.json"));
const mysql = require("mysql2/promise");
const pg = require("pg");
const NAME = "bloodpress_replay";

// Each line is a connection number and a query. Connections ran side by side, and FOUND_ROWS()
// belongs to one of them, so each gets its own connection here too.
const lines = readFileSync(queriesFile, "utf8").split("\n").filter(Boolean).map((l) => l.split("\t"));
const threads = lines.map((l) => l[0]);
const queries = lines.map((l) => Buffer.from(l[1], "base64").toString())
  .map((q) => (/information_schema/i.test(q) ? q.replaceAll("'wordpress'", `'${NAME}'`) : q));

// The keys an upsert can collide with come from the tables themselves.
const keys = {};
for (const q of queries) {
  const table = /^\s*CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?/i.exec(q)?.[1];
  if (!table) continue;
  keys[table] = [...q.matchAll(/(?:PRIMARY KEY|UNIQUE KEY \w+)\s*\(((?:[^()]|\(\d+\))*)\)/gi)].map((m) =>
    m[1].split(",").map((c) => c.replace(/\(\d+\)/, "").replaceAll("`", "").trim()));
}
for (const q of queries) {
  const [, table, columns] = /^\s*ALTER TABLE `?(\w+)`? ADD UNIQUE KEY \w+ \(([^()]*)\)/i.exec(q) ?? [];
  if (table) keys[table].push(columns.split(",").map((c) => c.trim()));
}
const work = mkdtempSync(join(tmpdir(), "bloodpress-replay-"));
writeFileSync(join(work, "queries.json"), JSON.stringify(queries));
writeFileSync(join(work, "keys.json"), JSON.stringify(keys));
const translated = JSON.parse(execFileSync(binary, ["sql", join(work, "queries.json"), join(work, "keys.json")], { maxBuffer: 1 << 28 }));
rmSync(work, { recursive: true });

let my = await mysql.createConnection({ uri: mysqlUrl, charset: "utf8mb4_unicode_520_ci", flags: ["-FOUND_ROWS"] });
await my.query(`DROP DATABASE IF EXISTS ${NAME}`);
await my.query(`CREATE DATABASE ${NAME} DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci`);
await my.query(`USE ${NAME}`);
const connections = new Map();
const lastUse = new Map(threads.map((t, i) => [t, i]));
const useThread = async (t) => {
  if (!connections.has(t)) {
    const c = await mysql.createConnection({ uri: mysqlUrl, database: NAME, charset: "utf8mb4_unicode_520_ci", flags: ["-FOUND_ROWS"] });
    await c.query("SET SESSION sql_mode = ''");
    connections.set(t, c);
  }
  return connections.get(t);
};

const admin = new pg.Client({ connectionString: pgUrl });
await admin.connect();
await admin.query(`DROP DATABASE IF EXISTS ${NAME}`);
await admin.query(`CREATE DATABASE ${NAME} TEMPLATE template0`);
await admin.end();
const target = new URL(pgUrl);
target.pathname = `/${NAME}`;
// Every value stays the text the server sent, as wpdb sees it.
const post = new pg.Client({ connectionString: target.href, types: { getTypeParser: (oid) => (v) => (oid === 16 ? (v === "t" ? "1" : "0") : v.replaceAll("\uFDD0", "\0")) } });
post.on("notice", () => {});
await post.connect();
await post.query(readFileSync(compatFile, "utf8"));
await post.query("SET search_path = public, mysql, pg_catalog");

const typeCast = (field) => field.string();
const onMySql = async (q) => {
  try {
    const [rows, fields] = await my.query({ sql: q, rowsAsArray: true, typeCast });
    if (!fields) return { changed: rows.affectedRows, id: rows.insertId, info: rows.info };
    return { names: fields.map((f) => f.name), rows };
  } catch (e) {
    return { error: e.message };
  }
};
let inTransaction = false;
const onPostgres = async (q) => {
  // The server does the same: a query that fails must not end the transaction it is in.
  const word = q.trim().split(/\W/)[0].toUpperCase();
  const guarded = inTransaction && !["COMMIT", "ROLLBACK", "SAVEPOINT", "RELEASE", "BEGIN"].includes(word);
  try {
    if (guarded) await post.query("SAVEPOINT replay_query");
    const r = await post.query({ text: q, rowMode: "array" });
    if (guarded) await post.query("RELEASE replay_query");
    if (word === "BEGIN") inTransaction = true;
    if (word === "COMMIT" || (word === "ROLLBACK" && !/^\s*ROLLBACK\s+TO/i.test(q))) inTransaction = false;
    if (Array.isArray(r)) return {};
    if (r.command !== "SELECT") return { changed: r.rowCount };
    return { names: r.fields.map((f) => f.name), rows: r.rows };
  } catch (e) {
    if (guarded) await post.query("ROLLBACK TO replay_query; RELEASE replay_query");
    return { error: e.message };
  }
};

const problems = new Map();
const note = (kind, i, detail) => {
  if (!problems.has(kind)) problems.set(kind, []);
  problems.get(kind).push({ i, detail });
};
const counts = { same: 0, skipped: 0, reordered: 0, varies: 0 };
const found = new Map();
const setup = my;
const show = (v) => JSON.stringify(v)?.slice(0, 300);

for (const [i, q] of queries.entries()) {
  const t = translated[i];
  const thread = threads[i];
  my = await useThread(thread);
  if (i > 0 && lastUse.get(threads[i - 1]) === i - 1) await connections.get(threads[i - 1]).end();
  const a = await onMySql(q);
  if (/^\s*SET /i.test(q)) { counts.skipped++; continue; }
  if (t.error) { note(t.error, i, ""); continue; }
  if (t.sql === "") {
    // FOUND_ROWS()
    if (a.rows?.[0]?.[0] === found.get(thread)) counts.same++;
    else note("different FOUND_ROWS()", i, `mysql ${a.rows?.[0]?.[0]}, postgres ${found.get(thread)}`);
    continue;
  }
  const b = await onPostgres(t.sql);
  if (t.count) found.set(thread, (await onPostgres(t.count)).rows?.[0]?.[0]);
  if (a.error && b.error) { counts.same++; continue; }
  if (a.error || b.error) { note(b.error ? `postgres error: ${b.error.replace(/"[^"]*"/g, '".."')}` : "only mysql fails", i, `${a.error ?? ""}\n${t.sql.slice(0, 500)}`); continue; }
  if (/^\s*(SHOW|DESCRIBE)/i.test(q)) {
    // Compare the columns WordPress reads. MySQL prints more, such as index statistics.
    const pick = (r) => r.rows.map((row) => Object.fromEntries(row.map((v, k) => [r.names[k], v]).filter(([n]) => !/^Tables|Collation|Sub_part|Privileges/.test(n) && b.names.includes(n))));
    if (a.rows.length === b.rows.length && show(pick(a)) === show(pick(b)) && JSON.stringify(pick(a)) === JSON.stringify(pick(b))) counts.same++;
    else {
      const [x, y] = [pick(a), pick(b)];
      const at = x.findIndex((r, k) => JSON.stringify(r) !== JSON.stringify(y[k]));
      note("different SHOW", i, `mysql    ${show(x[at] ?? a.rows)}\npostgres ${show(y[at] ?? b.rows)}`);
    }
    continue;
  }
  if (a.rows) {
    if (show(a.names) !== show(b.names)) { note("different column names", i, `mysql ${show(a.names)}\npostgres ${show(b.names)}`); continue; }
    if (JSON.stringify(a.rows) === JSON.stringify(b.rows)) { counts.same++; continue; }
    const sorted = (r) => JSON.stringify(r.map((x) => JSON.stringify(x)).sort());
    if (sorted(a.rows) === sorted(b.rows)) {
      // Without ORDER BY, or with ties in it, neither server promises an order.
      if (/ORDER BY/i.test(q)) note("same rows, other order", i, `mysql ${show(a.rows)}\npostgres ${show(b.rows)}`);
      else counts.reordered++;
      continue;
    }
    // These answer differently on every run or server.
    if (/RAND\(\)|VERSION\(\)|TABLE_ROWS|TABLE STATUS/i.test(q)) { counts.varies++; continue; }
    note("different rows", i, `mysql ${a.rows.length}: ${show(a.rows)}\npostgres ${b.rows.length}: ${show(b.rows)}\n${t.sql.slice(0, 600)}`);
    continue;
  }
  if (/^\s*INSERT/i.test(q) && a.id && !/ON DUPLICATE|IGNORE/i.test(q)) {
    const id = (await onPostgres("SELECT mysql.last_insert_id()")).rows?.[0]?.[0];
    if (String(a.id) !== id) { note("different insert id", i, `mysql ${a.id}, postgres ${id}`); continue; }
  }
  // MySQL reports 2 for an upsert that updates.
  if (a.changed !== undefined && b.changed !== undefined && b.changed !== null && a.changed !== b.changed && !/ON DUPLICATE/i.test(q)) {
    note("different row count", i, `mysql ${a.changed}, postgres ${b.changed}`);
    continue;
  }
  counts.same++;
}

await my.end();
my = setup;
// Whatever each query answered, the two databases must now hold the same data.
for (const table of Object.keys(keys)) {
  const [a, b] = [await onMySql(`SELECT * FROM ${table}`), await onPostgres(`SELECT * FROM "${table}"`)];
  const sorted = (r) => (r.rows ?? []).map((x) => JSON.stringify(x)).sort();
  const [x, y] = [sorted(a), sorted(b)];
  if (JSON.stringify(x) !== JSON.stringify(y)) {
    const at = x.findIndex((r, k) => r !== y[k]);
    note(`final contents of ${table} differ`, 0, `mysql ${x.length} rows: ${x[at]?.slice(0, 300)}\npostgres ${y.length} rows: ${y[at]?.slice(0, 300)}`);
  }
}

console.log(`${queries.length} queries: ${counts.same} same, ${counts.reordered} same without a promised order, ${counts.varies} that vary by nature, ${counts.skipped} SET skipped`);
for (const [kind, list] of [...problems].sort((x, y) => y[1].length - x[1].length)) {
  console.log(`\n${list.length} x ${kind}`);
  for (const { i, detail } of list.slice(0, Number(process.env.SHOW ?? 2))) console.log(`  #${i} ${queries[i].replace(/\s+/g, " ").slice(0, 260)}\n    ${detail.replaceAll("\n", "\n    ")}`);
}
await my.end();
await post.end();
process.exit(problems.size ? 1 : 0);
