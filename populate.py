"""Collect sources locally and apply validated Mistral event proposals."""

import json
from datetime import datetime
from pathlib import Path
import re
import subprocess
import tempfile
from urllib.error import HTTPError
from urllib.request import Request, urlopen
from zoneinfo import ZoneInfo

from fetchmail import html_to_text, load_env
from scripts.sources import read_sources

EVENTS = Path("events")
INBOX = Path("inbox")
PROCESSED = INBOX / ".processed"
FIELDS = set("date date-end time-start time-end title speaker location city reading description abstract tags".split())


def fetch_source(source, today):
    request = Request(source["url"], headers={"User-Agent": "HPS-Calendar/1.0"})
    with urlopen(request, timeout=30) as response:
        body = response.read().decode(response.headers.get_content_charset() or "utf-8")
    if "BEGIN:VCALENDAR" in body:
        # Keep future and recurring entries, omitting historical calendar bulk.
        entries = re.findall(r"BEGIN:VEVENT(.*?)END:VEVENT", body, re.S)
        records = []
        for entry in entries:
            start = re.search(r"^DTSTART[^:]*:(\d{8})", entry, re.M)
            if start and start[1] < today.replace("-", "") and "RRULE" not in entry:
                continue
            entry = re.sub(r"\r?\n[ \t]", "", entry)
            records.append([line for line in entry.splitlines() if line.startswith(
                ("DTSTART", "DTEND", "SUMMARY", "DESCRIPTION", "LOCATION", "RRULE", "EXDATE", "STATUS")
            )])
        return records
    text = html_to_text(body)
    if not text:
        raise ValueError(f"No content from {source['name']}")
    return text


def mail_text(folder):
    text = (folder / "message.txt").read_text(encoding="utf-8")
    headers, _, body = text.partition("\n\n")
    # Omit addressing headers and local folder names.
    content = [h for h in headers.splitlines() if h.startswith(("Date:", "Subject:"))]
    content.append(body)
    if re.search(r"attach|bijlage|poster|programme|programma|newsletter|nieuwsbrief", body, re.I):
        for path in sorted((folder / "attachments").glob("*")):
            if path.is_symlink() or not path.is_file():
                continue
            if path.suffix.lower() == ".pdf":
                content.append(subprocess.check_output(["pdftotext", str(path), "-"], text=True))
            elif path.suffix.lower() in {".txt", ".ics"}:
                content.append(path.read_text(encoding="utf-8"))
            else:
                print(f"Review unsupported attachment locally: {path}")
    return "\n".join(content)


def propose(env, data):
    payload = {
        "model": env.get("MISTRAL_MODEL") or "mistral-small-2603",
        "temperature": 0,
        "max_tokens": 8192,
        "response_format": {"type": "json_object"},
        "messages": [
            {"role": "system", "content": Path("populate.md").read_text(encoding="utf-8")},
            {"role": "user", "content": json.dumps(data, ensure_ascii=False)},
        ],
    }
    request = Request("https://api.mistral.ai/v1/chat/completions",
                      data=json.dumps(payload).encode(),
                      headers={"Authorization": "Bearer " + env["MISTRAL_API_KEY"],
                               "Content-Type": "application/json"})
    try:
        with urlopen(request, timeout=180) as response:
            result = json.load(response)
    except HTTPError as exc:
        if exc.code == 402:
            raise SystemExit(
                "Mistral returned 402 Payment Required. Check the key's organization, "
                "prepaid balance, pay-as-you-go setting and spending limits. Mail remains pending."
            ) from None
        raise
    usage = result["usage"]
    print(f"{result['model']}: {usage['prompt_tokens']} input, {usage['completion_tokens']} output tokens")
    choice = result["choices"][0]
    if choice["finish_reason"] != "stop":
        raise ValueError("Incomplete Mistral response. Mail remains pending.")
    return json.loads(choice["message"]["content"])


def validate(directory):
    subprocess.run(["php", "scripts/validate.php", str(directory)], check=True)


def apply_changes(result, existing, today):
    changes, skipped = result["changes"], result["skipped"]
    if not isinstance(changes, list) or not isinstance(skipped, list):
        raise ValueError("Expected lists of changes and skipped events")
    updated = {}
    for change in changes:
        event_id, fields = change["id"], change["fields"]
        if not re.fullmatch(r"\d{4}-\d{2}-\d{2}-[a-z0-9-]+", event_id) or event_id in updated:
            raise ValueError(f"Invalid or repeated id: {event_id!r}")
        if not isinstance(fields, dict) or not fields or not fields.keys() <= FIELDS:
            raise ValueError(f"Invalid fields for {event_id}")
        original = existing.get(event_id, {})
        if not original and (EVENTS / (event_id + ".json")).exists():
            raise ValueError(f"Cannot overwrite historical event {event_id}")
        event = {**original, **fields}
        if event["date"] < today or (not original and not event_id.startswith(event["date"] + "-")):
            raise ValueError(f"Unexpected date for {event_id}")
        if event != original:
            updated[event_id] = event

    # Stage on the same filesystem so each replacement is atomic.
    if updated:
        with tempfile.TemporaryDirectory(dir=EVENTS) as tmp:
            for event_id, event in updated.items():
                path = Path(tmp) / (event_id + ".json")
                path.write_text(json.dumps(event, indent=4, ensure_ascii=False) + "\n", encoding="utf-8")
            validate(tmp)
            for path in Path(tmp).glob("*.json"):
                path.replace(EVENTS / path.name)
                print("Updated" if path.stem in existing else "Added", path.name)
    for reason in skipped:
        print("Skipped:", reason)


def main():
    env = load_env()
    if not env.get("MISTRAL_API_KEY"):
        raise SystemExit("Set MISTRAL_API_KEY in .env or your environment before running make populate.")
    if any(EVENTS.glob("*.json")):
        validate(EVENTS)
    today = datetime.now(ZoneInfo("Europe/Amsterdam")).date().isoformat()
    INBOX.mkdir(exist_ok=True)
    processed = PROCESSED.read_text().splitlines() if PROCESSED.exists() else []
    pending = sorted(p for p in INBOX.iterdir() if p.is_dir() and not p.is_symlink() and p.name not in processed and not p.name.startswith("."))
    events = {p.stem: json.loads(p.read_text(encoding="utf-8")) for p in EVENTS.glob("*.json")}
    existing = {key: event for key, event in events.items() if event["date"] >= today}
    data = {
        "today": today,
        "existing": existing,
        "tags": sorted({tag for event in events.values() for tag in (event.get("tags") or [])}),
        "mail": [mail_text(p) for p in pending],
        "sources": {s["name"]: fetch_source(s, today) for s in read_sources()},
    }
    print(f"Sending {len(pending)} new mails and {len(data['sources'])} sources to Mistral.", flush=True)
    apply_changes(propose(env, data), existing, today)
    validate(EVENTS)
    if pending:
        with PROCESSED.open("a", encoding="utf-8") as log:
            for folder in pending:
                print(folder.name, file=log)


if __name__ == "__main__":
    main()
