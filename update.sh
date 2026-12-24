#!/usr/bin/env bash
# One-shot update: make fetch → make populate → commit & push events/ → make deploy.
# Stops at the first step that fails. If populate changed nothing, it stops
# before committing or deploying.
set -euo pipefail

cd "$(dirname "$0")"
export GIT_TERMINAL_PROMPT=0
if [[ $# -gt 1 || ($# -eq 1 && "$1" != --check) ]]; then
    echo "Usage: ./update.sh [--check]" >&2
    exit 2
fi

# Fail before fetching mail or spending credits if cron lacks its configuration.
for tool in git make python3 php pdftotext ssh rsync; do
    command -v "$tool" >/dev/null || { echo "Missing from PATH: $tool" >&2; exit 1; }
done
python3 - <<'PY'
from fetchmail import load_env
from zoneinfo import ZoneInfo

ZoneInfo("Europe/Amsterdam")
env = load_env()
missing = [key for key in ("IMAP_HOST", "IMAP_USER", "IMAP_PASSWORD", "MISTRAL_API_KEY") if not env.get(key)]
if missing:
    raise SystemExit("Missing settings: " + ", ".join(missing) + ". See .env.example.")
PY
git var GIT_AUTHOR_IDENT >/dev/null
git var GIT_COMMITTER_IDENT >/dev/null
git rev-parse --verify '@{upstream}' >/dev/null
php -r 'exit(extension_loaded("mbstring") ? 0 : 1);' || { echo "Install PHP mbstring" >&2; exit 1; }
make validate
if [[ ${1:-} == --check ]]; then
    echo "Local checks passed. Credentials and remote access were not tested."
    exit 0
fi

echo "==> Pulling changes pushed from elsewhere"
git pull -q --ff-only

echo "==> Fetching mail"
make fetch

echo "==> Populating events"
make populate

# Anything new, changed or removed in events/?
changes=$(git status --porcelain -- events/)
if [ -z "$changes" ]; then
    echo "==> No changes in events/. Nothing to commit or deploy."
    exit 0
fi

echo "==> Changes:"
echo "$changes" | sed 's/^/  /'

echo "==> Committing and pushing"
git add -A -- events/
git commit -q -m "Update events $(date '+%Y-%m-%d')" -m "$changes" -- events/
git push -q

echo "==> Deploying"
make deploy
