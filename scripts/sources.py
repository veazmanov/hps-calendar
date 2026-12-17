"""Read the README's source list for both event collection and the site header."""

import json
import re
from datetime import datetime
from pathlib import Path
from urllib.parse import urlsplit
from zoneinfo import ZoneInfo


def read_sources():
    text = Path("readme.md").read_text(encoding="utf-8")
    section = text.split("## Sources to check\n", 1)[1].split("\n## ", 1)[0]
    sources = []
    for line in section.splitlines():
        if not line.startswith("- "):
            continue
        label, _, url = line[2:].partition(": ")
        parsed = urlsplit(url)
        if parsed.scheme not in ("http", "https") or not parsed.hostname:
            raise ValueError(f"Invalid source: {line}")
        sources.append({"name": re.sub(r"\s*\(.*?\)", "", label).strip(), "url": url})
    if not sources:
        raise ValueError("No sources found in readme.md")
    return sources


def site_info(sources):
    processed = Path("inbox/.processed")
    mails = processed.read_text().splitlines() if processed.exists() else []
    return {
        "updated": datetime.now(ZoneInfo("Europe/Amsterdam")).strftime("%Y-%m-%d %H:%M"),
        "emails": len({mail.strip() for mail in mails if mail.strip()}),
        "sources": sources,
    }


if __name__ == "__main__":
    print(json.dumps(site_info(read_sources()), ensure_ascii=False, indent=1))
