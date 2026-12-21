"""Refresh the README badges from GitHub Releases."""

import json
import os
from pathlib import Path
import re
import sys
from urllib.parse import quote

repository = os.environ["GITHUB_REPOSITORY"]
release = json.load(sys.stdin)
tag = release["tag_name"]
assets = {asset["name"] for asset in release["assets"]}
latest_url = f"https://github.com/{repository}/releases/latest"

badges = []
for prefix, label in (
    ("eolo-cms-", "Descargas del instalador"),
    ("eolo-update-", "Descargas de la actualización"),
):
    asset = f"{prefix}{tag.removeprefix('v')}.zip"
    if asset in assets:
        badge = (
            f"https://img.shields.io/github/downloads/{repository}/"
            f"{quote(tag, safe='')}/{quote(asset, safe='')}?"
            f"displayAssetName=false&label={quote(label, safe='')}"
        )
    else:
        badge = f"https://img.shields.io/badge/{quote(label, safe='')}-sin%20ZIP-lightgrey"
    badges.append(f"[![{label}]({badge})]({latest_url})")

release_pages = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
installer_name = re.compile(r"eolo-(?:web-)?cms-[0-9][0-9.]*(?:-[a-z0-9-]+)?\.zip")
total = sum(
    asset["download_count"]
    for page in release_pages
    for published in page
    if not published["draft"]
    for asset in published["assets"]
    if installer_name.fullmatch(asset["name"])
)
history_label = "Descargas históricas de instaladores"
history_badge = (
    f"https://img.shields.io/badge/{quote(history_label, safe='')}-{total}-blue"
)
badges.append(f"[![{history_label}]({history_badge})](https://github.com/{repository}/releases)")

readme = Path("README.md")
original = readme.read_text(encoding="utf-8")
start = "<!-- latest-download-badges:start -->"
end = "<!-- latest-download-badges:end -->"
replacement = "\n".join([start, *badges, end])
updated, count = re.subn(
    rf"{re.escape(start)}.*?{re.escape(end)}",
    lambda _: replacement,
    original,
    flags=re.DOTALL,
)
if count != 1:
    sys.exit("README.md must contain exactly one download badge block")
if updated != original:
    readme.write_text(updated, encoding="utf-8")
