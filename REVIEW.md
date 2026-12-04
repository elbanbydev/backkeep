# Branches to review

The base package on `main` is the backup package as asked: database, files and
full backups, two places to store them, retention, encryption, a schedule,
mail, restore, a log per backup, and eight Artisan commands.

## Merged into main

Approved on 4 Dec 2026, and now part of `main`:

| Branch | What it adds |
| --- | --- |
| `feature/health-monitoring` | `backkeep:doctor` (is it still running?) and Slack/Discord/Telegram webhooks, so a backup that silently stopped is noticed |
| `feature/integrity-verification` | SHA-256 of every backup, `backkeep:verify`, and a restore that refuses a file that changed |
| `feature/cloud-destinations` | Any number of named disks (S3, R2, B2, a NAS), tried in the order you list, with per-destination retries and `backkeep:destinations` to prove each one works |

Their history is still on the branch and in the merge commits, and each one's
`docs/branches/<name>.md` is on `main` too.

## Waiting on a decision

| Branch | What it adds | Why it might matter | Risk if merged |
| --- | --- | --- | --- |
| `feature/safe-restore` | One restore at a time (cache lock), maintenance mode during it, `--dry-run` preview | A restore is the moment a mistake is unrecoverable | Medium. Maintenance mode is a visible behaviour change; the lock can block a legitimate concurrent run |
| `feature/incremental-backups` | Manifests, changed-files-only archives, `base_backup_id` chain | A 20 GB nightly full backup is 20 GB every night | High, and unfinished: chain restore is not written yet, so the branch refuses to restore an increment alone. Read its doc before deciding |

## How to look at one

```bash
git fetch origin
git checkout feature/safe-restore
git diff main...feature/safe-restore
```

Each branch carries its own `docs/branches/<name>.md`: what it does, what
changes, what it deliberately does not do, and the cost of merging it.

## What each branch passes

Every branch was checked the way CI checks it: Pint, PHPStan level 8, and the
Pest suite, all green. `main` with the three merges is 29 tests.

| Branch | Tests passing |
| --- | --- |
| `main` | 29 |
| `feature/safe-restore` | 26 |
| `feature/incremental-backups` | 26 |
