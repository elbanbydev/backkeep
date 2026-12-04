# Branches to review

The base package on `main` is the backup package as asked: database, files and
full backups, two places to store them, retention, encryption, a schedule,
mail, restore, a log per backup, and eight Artisan commands. Nothing extra is
merged into it.

Everything below is a proposal. Each one lives on its own branch, built on top
of `main`, and none of it is in `main` until you say so.

| Branch | What it adds | Why it might matter | Risk if merged |
| --- | --- | --- | --- |
| `feature/cloud-destinations` | Any number of named disks (S3, R2, B2, a NAS), tried in the order you list, with per-destination retries and `hifz:destinations` to prove each one works | The setups people actually run have more than one copy | Low. Additive config, no change to existing behaviour |
| `feature/integrity-verification` | SHA-256 of every backup, `hifz:verify`, and a restore that refuses a file that changed | Turns "the file is there" into "the file is the backup" | Low. One migration, one extra hash per run |
| `feature/health-monitoring` | `hifz:doctor` (is it still running?), Slack/Discord/Telegram webhooks | The failure that hurts is the silent one: backups that stopped weeks ago | Low. Read-only checks, webhooks that never fail a backup |
| `feature/safe-restore` | One restore at a time (cache lock), maintenance mode during it, `--dry-run` preview | A restore is the moment a mistake is unrecoverable | Medium. Maintenance mode is a visible behaviour change; the lock can block a legitimate concurrent run |
| `feature/incremental-backups` | Manifests, changed-files-only archives, `base_backup_id` chain | A 20 GB nightly full backup is 20 GB every night | High, and unfinished: chain restore is not written yet, so the branch refuses to restore an increment alone. Read its doc before deciding |

## What each branch passes

Every branch was checked the way CI checks it: Pint, PHPStan level 8, and the
Pest suite, all green.

| Branch | Tests passing |
| --- | --- |
| `main` | 24 |
| `feature/cloud-destinations` | 25 |
| `feature/integrity-verification` | 25 |
| `feature/health-monitoring` | 27 |
| `feature/safe-restore` | 26 |
| `feature/incremental-backups` | 26 |

## How to look at one

```bash
git fetch origin
git checkout feature/cloud-destinations
git diff main...feature/cloud-destinations
```

Each branch carries its own `docs/branches/<name>.md`: what it does, what
changes, what it deliberately does not do, and the cost of merging it.

## My own order of value

1. **health-monitoring**, because a backup that stopped running is the story
   behind most data losses, and it is the smallest change here.
2. **integrity-verification**, because a corrupt backup is discovered at the
   worst possible moment otherwise.
3. **cloud-destinations**, when a second copy somewhere else is wanted.
4. **safe-restore**, once the restore path has been run once on real data.
5. **incremental-backups**, last, and only with chain restore finished and the
   retention rule for a base decided.
