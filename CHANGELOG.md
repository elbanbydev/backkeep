# Changelog

## Unreleased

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
