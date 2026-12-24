// Writes runtime/builtin_table.blood: the number and the call of every built-in PHP function.
// A built-in is a function named `f_...` in the runtime package. usage: node tools/builtins.mjs
import { readdirSync, readFileSync, writeFileSync } from "node:fs";

const dir = new URL("../runtime/", import.meta.url);
const fails = new Set();
const names = readdirSync(dir)
  .filter((f) => f.endsWith(".blood") && f !== "builtin_table.blood")
  .flatMap((f) => [...readFileSync(new URL(f, dir), "utf8").matchAll(/^pub fn f_(\w+)\(([^\n]*)/gm)].map((m) => {
    if (/ fails \{/.test(m[2])) fails.add(m[1]);
    return m[1];
  }))
  .sort();
const twice = names.filter((n, i) => names[i - 1] === n);
if (twice.length) throw new Error(`defined twice: ${twice.join(", ")}`);
const NEEDS = "needs { Code, std.sys.Fs, std.sys.Clock, std.sys.Random } fails { Stop }";
const groups = [];
for (let i = 0; i < names.length; i += 100) groups.push(names.slice(i, i + 100));
writeFileSync(new URL("builtin_table.blood", dir), `namespace php

// Written by tools/builtins.mjs. Do not edit.

/// The name of each built-in, by number
pub const BUILTIN_NAMES: [str; ${names.length}] = [
${names.map((n) => `    "${n}"`).join(",\n")}
]

/// Whether a built-in can fail, so that a call to it needs a \`?\`
pub fn builtin_fails(name: str) -> bool {
    match name {
${names.filter((n) => !fails.has(n)).map((n) => `        "${n}" => false`).join("\n")}
        _ => true
    }
}

pub fn builtin_number(name: str) -> Option<u32> {
    match name {
${names.map((n, i) => `        "${n}" => .Some(${i})`).join("\n")}
        _ => .None
    }
}

${groups.map((g, k) => `fn builtin_group_${k}(mut r: Rt, id: u32, args: [Val]) -> Val ${NEEDS} {
    match id {
${g.map((n, i) => `        ${k * 100 + i} => f_${n}(mut r, args)${fails.has(n) ? "?" : ""}`).join("\n")}
        _ => .Null
    }
}
`).join("\n")}
pub fn call_builtin(mut r: Rt, id: u32, args: [Val]) -> Val ${NEEDS} {
    match id / 100 {
${groups.map((_, k) => `        ${k} => builtin_group_${k}(mut r, id, args)?`).join("\n")}
        _ => .Null
    }
}
`);
console.log(`${names.length} built-in functions`);
