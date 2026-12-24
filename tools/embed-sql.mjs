// Writes mysql/compat.blood, which holds mysql/compat.sql so that a server can carry it.
// usage: node tools/embed-sql.mjs   (after every change to compat.sql)
import { createHash } from "node:crypto";
import { readFileSync, writeFileSync } from "node:fs";

const folder = new URL("../mysql/", import.meta.url);
const sql = readFileSync(new URL("compat.sql", folder), "utf8");
const lines = sql.split("\n").map((l) => "    " + JSON.stringify(l + "\n").replaceAll("$", "$$$$"));
const mark = createHash("sha256").update(sql).digest("hex").slice(0, 16);
writeFileSync(new URL("compat.blood", folder), `namespace bloodpress.mysql

// Written by tools/embed-sql.mjs from compat.sql. Do not edit.

/// Tells one version of the script from another.
pub const COMPAT_MARK: str = "${mark}"

const COMPAT_LINES: [str; ${lines.length}] = [
${lines.join(",\n")}
]

/// What a database needs before translated queries work on it
pub fn compat_sql() -> str {
    let out = ""
    for line in COMPAT_LINES { out.push(line) }
    out
}
`);
