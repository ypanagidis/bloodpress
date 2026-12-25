#!/usr/bin/env python3
"""Turns the output of dump_routes.php into data/specs/rest_routes.json and data/specs/core_data.json.

    python3 packages/bp_rest/tools/gen_specs.py routes.json data/specs
"""
import json
import sys
from pathlib import Path

ROOT = "http://127.0.0.1:8472/wp-json"
HOME = "http://127.0.0.1:8472"

RULES = {
    "check_meta_is_array": "skip", "sanitize_slug": "slug", "check_username": "username",
    "check_user_password": "password", "sanitize_post_statuses": "poststatus", "check_status": "status",
    "check_template": "template", "check_comment_author_email": "email", "check_reassign": "reassign",
    "sanitize_text_field": "text", "sanitize_key": "key", "absint": "abs", "sanitize_subtypes": "subtype",
    "sanitize_comment_statuses": "commentstatus", "validate_font_family_settings": "skip",
    "validate_create_font_face_settings": "skip", "_sanitize_template_id": "template_id",
}


def dump(x):
    s = json.dumps(x, ensure_ascii=False, separators=(",", ":"))
    return s.replace(ROOT, "{root}").replace(HOME, "{home}")


def rule(cb, name):
    v, s = cb.get(name, ("-", "-"))
    if v == "null" and s == "null" or name in ("attributes", "input") and "closure" in (v, s) or s == "null" and v == "-":
        return "skip"
    return RULES.get(v) or RULES.get(s) or ""


def batch_flag(e):
    b = e.get("allow_batch")
    return "-" if not b else "b" if b.get("v1") else "n"


def contexts(schema, prefix="", outer=7):
    out = []
    props = schema.get("properties") or {}
    for name, p in (props.items() if isinstance(props, dict) else []):
        c = p.get("context")
        mask = outer if c is None else outer & sum({"view": 1, "edit": 2, "embed": 4}.get(x, 0) for x in c)
        out.append(f"{prefix}{name}:{mask}")
        t = p.get("type")
        if t == "object" or isinstance(t, list) and "object" in t:
            out += contexts(p, f"{prefix}{name}.", mask)
    return out


def main():
    src, dest = Path(sys.argv[1]), Path(sys.argv[2])
    dest.mkdir(parents=True, exist_ok=True)
    data = json.load(open(src))
    schemas, args = [], []

    def intern(table, s):
        if s not in table:
            table.append(s)
        return table.index(s)

    routes = []
    for pattern, r in data["routes"].items():
        eps = []
        for e in r["endpoints"]:
            a = {}
            for name, spec in (e.get("args") or {}).items():
                mark = rule(e["callbacks"], name)
                a[name] = ({"!": mark} if mark else {}) | spec
            eps.append(f'{",".join(e["methods"])}:{batch_flag(e)}:{intern(args, dump(a))}')
        sch = r.get("schema")
        idx = -1 if sch is None else intern(schemas, dump(sch) + "\0" + " ".join(contexts(sch)))
        routes.append({"pattern": pattern, "namespace": r["namespace"], "schema": idx, "endpoints": " ".join(eps)})

    schema_objs = [{"json": s.split("\0")[0], "contexts": s.split("\0")[1]} for s in schemas]
    (dest / "rest_routes.json").write_text(json.dumps({"routes": routes, "schemas": schema_objs, "args": args}, ensure_ascii=False, separators=(",", ":")))

    x = data["extra"]

    def unlinked(v):
        return {k: w for k, w in v.items() if k != "_links"}

    theme = x["theme"][0]
    core = {
        "core_types": [[k, dump(unlinked(v))] for k, v in x["types"].items()],
        "core_taxonomies": [[k, dump(unlinked(v))] for k, v in x["taxonomies"].items()],
        "widget_types": [[w["id"], dump(unlinked(w))] for w in x["widgets"]],
        "default_template_types": dump(theme["default_template_types"]),
        "template_part_areas": dump(theme["default_template_part_areas"]),
        "pattern_categories": dump(x["pattern_categories"]),
        "abilities": [[a["name"], dump(unlinked(a))] for a in x["abilities"]],
        "ability_categories": dump([unlinked(c) for c in x["ability_categories"]]),
        "view_configs": [[k, dump(v)] for k, v in x["view-config"].items()],
        "entity_actions": [[k, dump(v)] for k, v in x["entity-actions"].items()],
        "entity_fields": [[k, dump(v)] for k, v in x["entity-fields"].items()],
    }
    (dest / "core_data.json").write_text(json.dumps(core, ensure_ascii=False, separators=(",", ":")))


if __name__ == "__main__":
    main()
