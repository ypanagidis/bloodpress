#!/usr/bin/env python3
"""Writes builtin_blocks.blood: the core block definitions that are used when WordPress's files are not there.
usage: python3 -I packages/bp_blocks/testdata/builtin.py WORDPRESS_DIR > packages/bp_blocks/builtin_blocks.blood"""
import json, pathlib, sys

root = pathlib.Path(sys.argv[1]) / "wp-includes" / "blocks"
rows = {True: [], False: []}
for f in sorted(root.glob("*/block.json"), key=lambda f: f.parent.name):
    d = json.loads(f.read_text())
    for k in ("$schema", "example", "textdomain"):
        d.pop(k, None)
    php = root / f"{f.parent.name}.php"
    dynamic = php.exists() and "'render_callback'" in php.read_text()
    text = json.dumps(d, separators=(",", ":"), ensure_ascii=False)
    rows[php.exists()].append(f'    (r###"{text}"###, {"true" if dynamic else "false"}),')
lines = rows[True] + rows[False]
print("namespace bp.blocks\n\n// Written by testdata/builtin.py from WordPress's block.json files. Do not edit.\n")
print("/// Each block's block.json, and whether it is rendered on the server.")
print(f"const BUILTIN_BLOCKS: [(str, bool); {len(lines)}] = [")
print("\n".join(lines))
print("]")
