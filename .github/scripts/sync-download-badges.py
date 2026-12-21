"""Refresh the README download counters and table from GitHub Releases."""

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
update_name = re.compile(r"eolo-(?:web-)?(?:cms-)?update-[0-9][0-9.]*(?:-[a-z0-9-]+)?\.zip")
downloads_by_release = {}
for page in release_pages:
    for published in page:
        if published["draft"]:
            continue
        installer_downloads = sum(
            asset["download_count"]
            for asset in published["assets"]
            if installer_name.fullmatch(asset["name"])
        )
        update_downloads = [
            asset["download_count"]
            for asset in published["assets"]
            if update_name.fullmatch(asset["name"])
        ]
        downloads_by_release[published["tag_name"]] = (
            installer_downloads,
            sum(update_downloads) if update_downloads else None,
        )

installer_total = sum(installer for installer, _ in downloads_by_release.values())
update_total = sum(update for _, update in downloads_by_release.values() if update is not None)
history_label = "Descargas históricas de instaladores"
history_badge = (
    f"https://img.shields.io/badge/{quote(history_label, safe='')}-{installer_total}-blue"
)
badges.append(f"[![{history_label}]({history_badge})](https://github.com/{repository}/releases)")

readme = Path("README.md")
original = readme.read_text(encoding="utf-8")
start = "<!-- latest-download-badges:start -->"
end = "<!-- latest-download-badges:end -->"
table = [
    "| Versión | Descargas del instalador | Descargas de la actualización | Total por versión |",
    "| --- | ---: | ---: | ---: |",
]
for release_tag, (installer, update) in downloads_by_release.items():
    release_url = f"https://github.com/{repository}/releases/tag/{quote(release_tag, safe='')}"
    update_cell = "—" if update is None else str(update)
    version_total = installer + (update or 0)
    table.append(f"| [{release_tag}]({release_url}) | {installer} | {update_cell} | {version_total} |")
table.append(
    f"| **Total histórico** | **{installer_total}** | **{update_total}** | "
    f"**{installer_total + update_total}** |"
)
table.extend(["", "— indica que la versión no tiene un ZIP de actualización adjunto."])

replacement = "\n".join([start, *badges, "", *table, end])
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
