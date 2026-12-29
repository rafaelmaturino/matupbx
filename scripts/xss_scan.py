#!/usr/bin/env python3
"""
XSS scan/fixer for SNEP view templates.

Reports unescaped PHP output in *.phtml templates and, with --apply,
escapes two conservative classes of output using Snep_Html::escape():

  A) simple data access inside a safe HTML attribute (value, title, ...)
  B) simple data access with array indexing in HTML text context

Expressions that may contain HTML fragments (messages, menus, generated
option lists, helpers) are never touched. Echoes inside <script>/<style>
blocks are ignored.

Usage:
    scripts/xss_scan.py            # report only
    scripts/xss_scan.py --apply    # rewrite templates
"""
import argparse
import collections
import glob
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, "source", "snep-3")

ECHO_RE = re.compile(
    r"<\?php\s+echo\s+(\$.*?)\s*;?\s*\?>|<\?=\s*(\$.*?)\s*;?\s*\?>", re.S)
SIMPLE_RE = re.compile(
    r"^\$[A-Za-z_][A-Za-z0-9_]*(?:->[A-Za-z_][A-Za-z0-9_]*)?(?:\[[^\]]+\])*$")
INDEXED_RE = re.compile(
    r"^\$[A-Za-z_][A-Za-z0-9_]*(?:->[A-Za-z_][A-Za-z0-9_]*)?(?:\[[^\]]+\])+$")
# Values that are known to carry HTML or helper output.
HTML_LIKE = re.compile(
    r"message|musiconhold|strategy|codec|->sip$|->iax2$|\bform\b|\bmenu\b|"
    r"breadcrumb|pagination|->url$|baseUrl|options|html|error", re.I)
SKIP_ATTRS = {"href", "src", "action", "onclick", "onchange", "onsubmit", "onload"}


def in_script_or_style(before):
    last_open = max(before.rfind("<script"), before.rfind("<style"))
    if last_open < 0:
        return False
    last_close = max(before.rfind("</script>"), before.rfind("</style>"))
    return last_open > last_close


def attribute_context(before):
    lt = before.rfind("<")
    gt = before.rfind(">")
    if lt <= gt:
        return None
    seg = before[lt:]
    quotes = re.findall(r"=\s*([\"'])", seg)
    if not quotes:
        return None
    quote = quotes[-1]
    if seg.count(quote) % 2 == 0:
        return None
    attr = re.search(r"([A-Za-z0-9_:-]+)\s*=\s*[\"'][^\"']*$", seg)
    return attr.group(1).lower() if attr else ""


def classify(path, text):
    results = []
    for m in ECHO_RE.finditer(text):
        expr = (m.group(1) or m.group(2) or "").strip()
        if not expr.startswith("$"):
            continue
        if "escape(" in expr or "translate(" in expr:
            results.append((m.start(), m.end(), expr, "safe", None))
            continue
        if (HTML_LIKE.search(expr) and '[' not in expr) or not SIMPLE_RE.match(expr):
            results.append((m.start(), m.end(), expr, "other", None))
            continue
        before = text[:m.start()]
        if in_script_or_style(before):
            results.append((m.start(), m.end(), expr, "other", None))
            continue
        attr = attribute_context(before)
        if attr is not None:
            if attr in SKIP_ATTRS or attr.startswith("on"):
                results.append((m.start(), m.end(), expr, "other", None))
            else:
                results.append((m.start(), m.end(), expr, "attr", attr))
        elif INDEXED_RE.match(expr):
            results.append((m.start(), m.end(), expr, "text", None))
        else:
            results.append((m.start(), m.end(), expr, "other", None))
    return results


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--apply", action="store_true")
    parser.add_argument("--limit", type=int, default=20)
    args = parser.parse_args()

    files = sorted(glob.glob(os.path.join(SRC, "modules", "**", "*.phtml"), recursive=True))
    stats = collections.Counter()
    per_file = collections.Counter()
    changed_files = 0

    for path in files:
        text = open(path, encoding="utf-8", errors="replace").read()
        items = classify(path, text)
        for _, _, _, kind, _ in items:
            stats[kind] += 1
            if kind in ("attr", "text"):
                per_file[os.path.relpath(path, SRC)] += 1

        if args.apply and any(k in ("attr", "text") for _, _, _, k, _ in items):
            out = []
            last = 0
            for start, end, expr, kind, _ in items:
                if kind not in ("attr", "text"):
                    continue
                out.append(text[last:start])
                out.append("<?php echo Snep_Html::escape(%s); ?>" % expr)
                last = end
            out.append(text[last:])
            new_text = "".join(out)
            if new_text != text:
                open(path, "w", encoding="utf-8").write(new_text)
                changed_files += 1

    print("views scanned: %d" % len(files))
    print("echo expressions: %d" % sum(stats.values()))
    print("  already safe : %d" % stats["safe"])
    print("  attribute fix: %d" % stats["attr"])
    print("  text fix     : %d" % stats["text"])
    print("  remaining    : %d" % stats["other"])
    if args.apply:
        print("files rewritten: %d" % changed_files)
    else:
        print("top files to fix:")
        for f, c in per_file.most_common(args.limit):
            print("  %4d  %s" % (c, f))
    return 0


if __name__ == "__main__":
    sys.exit(main())
