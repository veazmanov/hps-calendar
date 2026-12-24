# HPS Calendar Utrecht


This is the calendar for extracurricular events at HPS: https://hps-calendar.vjbe.net

**Running the updater on a new computer?** Start with [desktop setup](#set-up-the-desktop-updater).
For a local preview only, install PHP 8+ with mbstring, run `./dev.sh` in the
checkout and open http://localhost:3003. No credentials are needed for a preview.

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
mbstring, Poppler (`pdftotext`), OpenSSH, rsync, flock and either systemd or cron. For example, on
Debian 12 or Ubuntu 24.04 run the following as the desktop user.
Set up GitHub SSH access first. If you already cloned the repo, skip the clone
command and use your existing checkout path throughout.

```sh
sudo apt install bash git make python3 tzdata ca-certificates php-cli php-mbstring poppler-utils openssh-client rsync cron util-linux
git clone git@github.com:veazmanov/hps-calendar.git "$HOME/hps-calendar"
cd "$HOME/hps-calendar"
make test validate
cp -n .env.example .env
chmod 600 .env
```

On Fedora, install the same tools with dnf instead of the `apt` line:

```sh
sudo dnf install bash git make python3 tzdata ca-certificates php-cli php-mbstring poppler-utils openssh-clients rsync util-linux
```

For cron on Fedora, also install `cronie` with `sudo dnf install cronie`.

### Credentials and access

Edit `.env` in the repository root. Replace the sample login if necessary,
fill both blank values and uncomment `IMAP_FOLDER` if you use a dedicated
folder. Keep the actual credentials out of `.env.example`. See the
[Fastmail](#one-time-setup) and [Mistral](#mistral-setup) instructions below.

| Service | What the desktop needs | Where to configure it |
| --- | --- | --- |
| Fastmail | Actual login address, IMAP app password and the correct mail folder | `.env` keys `IMAP_USER`, `IMAP_PASSWORD` and `IMAP_FOLDER`. Check the folder before fetching, especially for a shared inbox. |
| Mistral | API key for the organization with funded pay-as-you-go access | `MISTRAL_API_KEY` in `.env`. The template sets `MISTRAL_MODEL=mistral-small-2603`. |
| GitHub | SSH key with read and push access to `veazmanov/hps-calendar` on `main` | Configure SSH for `github.com` before cloning. Set Git's `user.name` and `user.email` for commits. |
| Hetzner | SSH login with rsync and write access to `/home/elgersmav/html/hps-calendar/` | Define `Host hetzner` in `~/.ssh/config` with the server's `HostName`, `User` and `IdentityFile`. See `deploy.sh`. |

Use the account that will run cron. Keep private keys outside the repository.
For example, add this block to `~/.ssh/config`, replacing the placeholders
with the hosting account details and the path to your authorized key.

```sshconfig
Host hetzner
    HostName <server-hostname>
    User <ssh-user>
    IdentityFile ~/.ssh/<deployment-key>
    IdentitiesOnly yes
```

Set your commit identity if needed. Replace both example values.

```sh
git config user.name "Your Name"
git config user.email "your-address@example.org"
PATH=/usr/local/bin:/usr/bin:/bin ./update.sh --check
```

Use the same PATH as the scheduler. PHP from a shell profile (such as Herd)
may work interactively but be missing from cron or systemd. Install the system
PHP CLI and mbstring packages above if necessary.

The check is offline. It verifies dependencies, required settings, Git identity,
upstream and event files without downloading mail or using credits. Verify both
SSH host fingerprints on first connection. Then check access without pushing or
deploying. Cron needs authentication that works without a desktop login session.

```sh
env -u SSH_AUTH_SOCK GIT_SSH_COMMAND='ssh -o BatchMode=yes' git push --dry-run origin main
env -u SSH_AUTH_SOCK ssh -o BatchMode=yes hetzner 'command -v rsync && test -w /home/elgersmav/html/hps-calendar/'
```

### Move the job from an existing machine

On the old machine, remove the updater line with `crontab -e` or run
`systemctl --user disable --now hps-calendar.timer`. Wait for any running
update to finish before copying state. The lock only protects one machine.

**Before the first run**, choose one mailbox setup.

- **Continue from the old computer.** Privately copy the entire `inbox/`
  directory, including hidden files, into the new checkout for the same mailbox
  and folder. If all mail has been processed, you only need two files.
  - `inbox/.state.json` tracks which emails have already been downloaded.
  - `inbox/.processed` tracks which emails Mistral has already processed.
- **Start with future mail only.** With no previous state and an empty or
  absent `inbox/`, run `python3 fetchmail.py --start-now`. This reads message
  identifiers from Fastmail and skips all messages already in the folder.
  Choose this if you have the credentials but no files from the old computer.
- **Import the full folder.** Skip initialization only if you intend to
  download the entire folder and send its contents to Mistral. A large
  archive may exceed the model's context limit.

For a migration with all mail processed, run these commands from the **new**
repository root. Replace the SSH alias and path with the old machine’s details.
Transfer `.env` separately if needed and keep its permissions at 600.

```sh
mkdir -p inbox
chmod 700 inbox
scp old-host:dev/hps-calendar/inbox/.state.json old-host:dev/hps-calendar/inbox/.processed inbox/
python3 -m json.tool inbox/.state.json >/dev/null
wc -l inbox/.processed
```

Compare the count with the old machine. Empty placeholder files can break
JSON parsing or cause mail to be processed again. The offline check does
not verify mailbox state or credentials.

### Run and schedule updates

Use a dedicated checkout with no manual event edits. Run these commands
from the repository root for the first live update.

```sh
git pull --ff-only
(umask 077 && env -u SSH_AUTH_SOCK PATH=/usr/local/bin:/usr/bin:/bin flock -n "$HOME/.hps-calendar.lock" ./update.sh)
```

The job fetches mail and calls Mistral using prepaid credits. With no event
changes it exits successfully without deploying. Otherwise it commits and
pushes changes under `events/` and runs `make deploy`. Verify the result on
[the calendar](https://hps-calendar.vjbe.net/). If a push or deployment fails
after the commit, resolve the error and retry `git push` and `make deploy`
before resuming the schedule. Each run starts with `git pull --ff-only`, so
changes pushed from another computer are picked up automatically.

Check that the new event actually appears on the public calendar before
enabling **one** scheduler. With `umask 077`, new JSON files can be mode 600.
Plain `rsync -a` preserves that mode and can succeed even when the web server
reports “cannot read file”. Keep the `--chmod` option in `deploy.sh` so only
the public copies gain read access. To repair an older deployment, run
`make deploy` from the updated checkout and check the page again. A run
without event changes skips deployment.

#### Schedule with systemd (Fedora and other systemd desktops)

`systemd/` holds a user service and timer that run `update.sh` daily at 08:00.
Unlike cron, the timer catches up on a missed run at the next boot if the
computer was off. They assume the checkout is at `~/hps-calendar`; edit
`WorkingDirectory` and `ExecStart` in the service otherwise.

```sh
mkdir -p ~/.config/systemd/user
cp systemd/hps-calendar.service systemd/hps-calendar.timer ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now hps-calendar.timer
sudo loginctl enable-linger "$USER"   # run even when you are not logged in
```

Check the schedule with `systemctl --user list-timers hps-calendar.timer`.
Start a run by hand with `systemctl --user start hps-calendar.service`, and
read the output with `journalctl --user -u hps-calendar.service -n 50`.

The service runs without your desktop session, so it has no SSH agent: the
keys for GitHub and `hetzner` must work without a passphrase prompt (for
example a dedicated key without a passphrase, used only for this job).

#### Schedule with cron

Start the cron service with `sudo systemctl enable --now cron` on Debian or
Ubuntu, or `sudo systemctl enable --now crond` on Fedora. Run `crontab -e` as
the user who tested the update. This example runs daily at 08:00 in the
machine’s local time. If the repository is in `~/dev/hps-calendar`, change
the script path below to `"$HOME/dev/hps-calendar/update.sh"`.

```cron
PATH=/usr/local/bin:/usr/bin:/bin
0 8 * * * umask 077 && flock -n "$HOME/.hps-calendar.lock" "$HOME/hps-calendar/update.sh" >> "$HOME/hps-calendar.log" 2>&1
```

Check the installed schedule with `crontab -l`. After the first scheduled run,
inspect `tail -n 40 "$HOME/hps-calendar.log"` for the result.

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
