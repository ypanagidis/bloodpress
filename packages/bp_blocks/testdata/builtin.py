#!/usr/bin/env python3
"""Writes data/specs/builtin_blocks.json: the core block definitions used when WordPress's files are absent.
usage: python3 -I packages/bp_blocks/testdata/builtin.py WORDPRESS_DIR > data/specs/builtin_blocks.json"""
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
    rows[php.exists()].append({"json": text, "dynamic": dynamic})
print(json.dumps(rows[True] + rows[False], separators=(",", ":"), ensure_ascii=False))
