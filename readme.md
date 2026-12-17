
# HPS Calendar Utrecht


This is the calendar for extracurricular events at HPS: https://hps-calendar.vjbe.net

Every event is its own JSON file in `events/`, added manually (or by Mistral from
incoming e-mails, see below). The file name, without `.json`, is the event's ID and
is used in its URL, e.g. `events/2026-10-20-descartes-colloquium.json` is shown at
`event.php?id=2026-10-20-descartes-colloquium`. A broken file is skipped and listed
at the bottom of the overview instead of taking the calendar down.

Example:

```json
{
    "date": "2026-10-20",
    "time-start": "15:30",
    "time-end": "17:00",
    "title": "Descartes Colloquium",
    "speaker": "Jane Doe",
    "location": "Drift 21, room 0.07",
    "city": "Utrecht",
    "tags": ["Philosophy of Physics"],
    "description": "Free text.",
    "abstract": "The talk's abstract, verbatim from the organisers."
}
```

Only `date` (YYYY-MM-DD) and `title` are required. Optional: `date-end` for multi-day
events, `time-start`/`time-end`, `speaker`, `location`, `city` (a badge is shown if it
isn't Utrecht), `reading`, `description`, `abstract` and `tags`.

Pages: `index.php` (overview), `event.php` (one event), `calendar.php` (iCalendar feed),
`subscribe.php` (how to subscribe), shared bootstrap in `lib.php`.
The modules in `lib/` handle event loading, formatting, rendering, page layout
and iCalendar export. Browser scripts live in `js/`.
`./dev.sh` runs it locally, `./deploy.sh` uploads it.


## Set up the desktop updater

Use a dedicated checkout on the always-on desktop. The job runs locally and
calls Mistral over HTTPS. It does not need the Mac, Claude Code or a local model.

Install Bash, Git, Make, Python 3.9+ with time zone data, PHP CLI 8+ with
mbstring, Poppler (`pdftotext`), OpenSSH, rsync and cron. For example, on
Debian 12 or Ubuntu 24.04 run the following as the desktop user.

```sh
sudo apt install bash git make python3 tzdata ca-certificates php-cli php-mbstring poppler-utils openssh-client rsync cron
git clone git@github.com:veazmanov/hps-calendar.git "$HOME/hps-calendar"
cd "$HOME/hps-calendar"
make test validate
cp .env.example .env
chmod 600 .env
```

### Credentials and access

| Service | What the desktop needs | Where to configure it |
| --- | --- | --- |
| Fastmail | Actual login address, IMAP app password and the correct mail folder | `.env` keys `IMAP_USER`, `IMAP_PASSWORD` and `IMAP_FOLDER`. Check the folder before fetching, especially for a shared inbox. |
| Mistral | API key for the organization with funded pay-as-you-go access | `MISTRAL_API_KEY` in `.env`. The template sets `MISTRAL_MODEL=mistral-small-2603`. |
| GitHub | SSH key with read and push access to `veazmanov/hps-calendar` on `main` | Configure SSH for `github.com` before cloning. Set Git's `user.name` and `user.email` for commits. |
| Hetzner | SSH login with rsync and write access to `/home/elgersmav/html/hps-calendar/` | Define `Host hetzner` in `~/.ssh/config` with the server's `HostName`, `User` and `IdentityFile`. See `deploy.sh`. |

Use the account that will run cron. Keep private keys outside the repository.
Verify both SSH host fingerprints on first connection. Cron needs authentication
that works without an interactive prompt or a desktop login session. Test with
`git push --dry-run origin main` and
`ssh -o BatchMode=yes hetzner 'command -v rsync && test -w /home/elgersmav/html/hps-calendar/'`.

### Move the job from an existing machine

1. Stop other scheduled copies. Run `git pull --ff-only` on the desktop before
   starting the job and after pushing changes from another computer.
2. **Before the first run**, privately copy these two files from the old checkout
   to the same paths on the desktop. Use them only for the same mailbox and folder.

   - `inbox/.state.json` tracks which emails have already been downloaded.
   - `inbox/.processed` tracks which emails Mistral has already processed.

   Include any unprocessed mail directories, or transfer the entire `inbox/`
   including hidden files. Without this state the first run can download the
   entire folder and send old mail to Mistral again. Never commit these files.
3. Run `./update.sh` manually once. This is a live run. It fetches mail, spends
   API credits and, if there are event changes, commits and pushes them and
   deploys the site. Keep this checkout free of manual event edits. If a push
   or deployment fails after the commit, resolve the error and retry
   `git push` and `make deploy` before resuming the schedule.
4. On Linux, enable cron and use `crontab -e` to schedule a daily run at
   08:00 desktop time. Adjust the checkout path and PATH if needed.

```cron
PATH=/usr/local/bin:/usr/bin:/bin
0 8 * * * umask 077 && flock -n "$HOME/.hps-calendar.lock" "$HOME/hps-calendar/update.sh" >> "$HOME/hps-calendar.log" 2>&1
```

The example uses `flock` from util-linux to avoid overlapping runs. Keep the
log private and check it for failures. The updater does not install its own
schedule. For a first-time mailbox setup see the Fastmail and Mistral sections below.

## Local checks

Use PHP 8+ with mbstring, Python 3.9+. Run commands from the project root.

- `make validate` checks all JSON files with the same parser as the website.
  It fails on invalid events or an empty calendar. The website still shows
  valid entries alongside a list of file problems.
- `make test` runs the PHP regression checks and exercises population and
  deployment with a temporary inbox and local stand-ins for Mistral and rsync.

Use local Amsterdam times in 24-hour `HH:MM` format. Omit unknown times.
An end time requires a start time. The last day of a multi-day event is
inclusive. Calendar apps receive multi-day events as all-day entries and
timed talks without an end time as 90-minute entries.

## Sources to check

Besides the e-mails (see below), these pages are always consulted when updating the calendar:

- UPAC colloquia (Utrecht Philosophy of Astronomy & Cosmology): https://www.uu.nl/en/research/utrecht-philosophy-of-astronomy-cosmology/events/upac-colloquium
- SAS-UUS activities: https://sasuus.nl/activities/
- SUUS agenda feed (has events the activities page doesn't show yet): https://calendar.google.com/calendar/ical/ayuhpssecsa%40gmail.com/public/basic.ics


## Downloading incoming e-mails

Organisers send their announcements to **hps-calendar@vjbe.net** (hosted at Fastmail).
`fetchmail.py` downloads them into `inbox/`, so `populate.py` can read them and
update the files in `events/`. It uses only the Python 3 standard library, so there is nothing to install.

### One-time setup

1. **Create an app password** in Fastmail: Settings → Privacy & Security → Integrations → New app password.
   Give it access to **Mail (IMAP)**.
2. **Create `.env`** in the repo root (copy `.env.example`):

   ```
   IMAP_HOST=imap.fastmail.com
   IMAP_USER=hps-calendar@vjbe.net
   IMAP_PASSWORD=<the app password>
   ```

   Note that `smtp.fastmail.com` is for *sending* mail; downloading needs `imap.fastmail.com`.
   If `hps-calendar@vjbe.net` is an alias of your main account rather than its own login,
   set `IMAP_USER` to your main account's address. Optionally add `IMAP_FOLDER=<folder>`
   (default `INBOX`) if a Fastmail rule files these mails into their own folder.
3. **Make sure `.env` and `inbox/` are in `.gitignore`.** The repo is public, and the mails contain personal details.

### Usage

```
python3 fetchmail.py          # download new mails only
python3 fetchmail.py --all    # re-download everything
```

Each mail ends up in its own folder:

```
inbox/2026-10-14_1530_sender_subject_uid42/
    message.eml      raw mail
    message.txt      headers + plain-text body (used by populate.py)
    attachments/     posters, PDFs, ...
```

- The mailbox is opened read-only: nothing is marked as read, moved or deleted.
- Which mails were already downloaded is remembered in `inbox/.state.json`.
  Delete that file (or use `--all`) to fetch everything again.
- `deploy.sh` only uploads a fixed list of files, so `.env`, `inbox/` and the script never go to the server.

### Mistral setup

1. Sign in to [Mistral Studio](https://console.mistral.ai/) and use Free mode.
   Buy prepaid credits under Billing, then enable pay-as-you-go under Subscription.
   Leave auto-recharge off and set a spending limit. No paid subscription is needed.
   See [billing and usage](https://docs.mistral.ai/admin/billing-usage).
2. Create a dedicated API key under API Keys. Add `MISTRAL_API_KEY=...` to your
   existing local `.env` or export it in your shell. Keep it private.
3. The default is Mistral Small 4 (`mistral-small-2603`). Override it with `MISTRAL_MODEL` if needed.
   Each run makes one chat completion, including when there is no new mail.
   Input and output tokens are printed. A rejected proposal can still cost tokens.

### Typical workflow

Run `make fetch`, then `make populate`. Review `git diff -- events/` and new files
in `git status`, check the result with `./dev.sh`, then run `make deploy`.

`populate.py` fetches the sources above and sends their text, upcoming events,
known tags, and new mail subjects, dates and bodies to Mistral. Bodies may include
personal information. When a message mentions attachments or programmes, the script
also sends text from PDF, TXT and ICS attachments. PDF extraction requires
`pdftotext` (Poppler). Check image-only posters and unsupported formats manually.

Mistral returns JSON proposals using `populate.md`. The script validates staged
changes before replacing event files and records mail in `inbox/.processed` after
validation. It never commits or deploys. Both population and deployment read the
README source list through `scripts/sources.py`.
