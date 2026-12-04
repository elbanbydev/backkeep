# Changelog

## 0.3.1 - 2026-12-04

- New Health page in the admin UI: the monitoring and setup checks (what `hifz:doctor` runs) on every visit, plus a button that writes a probe file to every enabled destination, reads it back and deletes it, with a clear ok or FAILED row for each. `hifz:destinations` now shares the same code.

## 0.3.0 - 2026-12-04

- Every option in `config/hifz.php` can now be seen and changed in the admin UI, apart from secrets (FTP login, encryption key, webhook URLs, named disks) and values fixed at boot (routes, middleware, table names), which stay in config and show read only. New Restore tab (including `drop_unknown_tables`) and an Advanced tab for rarely needed options (queue, lock, binaries, timeouts, temp path). Destinations are editable. Defaults are unchanged.
- Saved values are validated (ranges, allowed words, include paths must exist, encryption needs a key in config). Saving one tab no longer drops values saved on another.

## 0.2.1 - 2026-12-04

- `hifz.restore.drop_unknown_tables` (off by default, MySQL/MariaDB): a restore or rollback can also drop tables created after the backup, so the database ends up exactly as it was. `--dry-run` lists them.

- Database dumps leave out `sessions`, `cache` and `cache_locks` by default (MySQL/MariaDB), so a restore no longer signs everyone out. Existing published configs keep their own `exclude_tables`.

## 0.2.0 - 2026-12-04

- Safe restore: before any restore, a full protected copy of the live state
  (files and database) is taken into `hifz.restore.safety_path`, outside every
  destination, so retention, `hifz:clean` and restore never touch it. If the
  copy cannot be taken, the restore does not start. A restore runs behind the
  maintenance lock and leaves a marker if the process dies. `hifz:recover
  --restore-safety --force` restores from a throwaway working copy, retries
  from a fresh copy, and brings the site back up. `hifz:protected` lists and
  deletes copies; nothing deletes one automatically.
- The web UI has a Protected copies page: keep, roll back or delete, each
  behind a typed confirmation. The UI middleware now defaults to
  `['web', 'auth']`.
- A database restore no longer wipes Hifz's own backup list, and no longer
  brings back a held lock when the cache store is the database.
- Laravel 13 support.

- Optional web UI, off by default: a backup list with counters and filters,
  a detail page with the operation log, restore behind a typed confirmation,
  delete, download, taking a backup from the page, and a settings page in six
  tabs whose saved values live in a JSON file over the config rather than
  rewriting your .env.
- Health monitoring: `hifz:doctor` reports whether backups are still running,
  the last one's age and the state of every destination; optional Slack,
  Discord and Telegram webhooks announce a completed or failed backup.
- Integrity verification: every backup records a SHA-256 of its artifact,
  `hifz:verify` checks it on demand, and a restore refuses an artifact whose
  hash no longer matches.
- Cloud destinations: any number of named filesystem disks, tried in the
  configured order, with per-destination retries, and `hifz:destinations` to
  prove each one can be written to.

## 0.1.0 - 2026-12-04

First release, experimental.

- Backup types: database only, files only, and full (database + files in one
  archive).
- Environments: every backup is tagged, so a production backup is never
  restored over staging by accident.
- Database dumps written in pure PHP over PDO for MySQL/MariaDB and SQLite, so
  shared hosting with no shell works. PostgreSQL uses the official `pg_dump`
  and `psql` binaries and says so when they are missing.
- File backups as zip archives with include paths and path-segment exclusions.
- Destinations: a local folder with an optional automatic second copy, FTP,
  and any Laravel filesystem disk. Every enabled destination gets a copy, and
  one failing destination does not lose the backup.
- Optional AES-256-GCM encryption of the finished artifact, in 1 MiB chunks.
- Retention: keep the newest N, clean up automatically or on demand.
- Config-driven schedule (daily, weekly, monthly at an hour and minute).
- Mail notifications on success and failure, with signed download links.
- Restore for the database, the files, or both, behind an explicit
  confirmation.
- Per-backup operation log, statistics, and a system self-test.
- Artisan commands: `hifz:run`, `hifz:list`, `hifz:stats`, `hifz:restore`,
  `hifz:delete`, `hifz:clean`, `hifz:test`, `hifz:notify-test`.
