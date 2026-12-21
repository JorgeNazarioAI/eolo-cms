"""Refresh the README badge targets from GitHub's latest stable release."""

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
