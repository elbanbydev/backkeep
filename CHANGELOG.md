# Changelog

## 0.6.1 - 2026-12-12

### Fixed

- **An empty read in the middle of a source was treated as the end of the file.** `Encrypter::encrypt()` stopped at the first empty `fread()`, which a wrapper or a network mount can return while more data is still coming. The result was a valid-looking encrypted backup that simply ended early: every frame decrypts, nothing reports an error, and the missing tail is only discovered when someone restores it. The loop now retries an empty read and refuses to finish an archive whose source stopped producing data.

`tests/Unit/EncrypterTest.php` covers it with a source that hands back part of the file, an empty read, then the rest: the old code produced a truncated archive and the new one round-trips byte for byte.

## 0.6.0 - 2026-12-04

**Hifz is now Backkeep.** Nothing else changed: same behaviour, same options.
Entries below this one were written under the old name and use the new one
where they name a command or a setting.

What breaks for anyone on `elbanbydev/hifz` 0.5.x or older, and what to do:

- **Composer name.** `elbanbydev/hifz` becomes `elbanbydev/backkeep`. Run
  `composer remove elbanbydev/hifz && composer require elbanbydev/backkeep`.
- **Namespace and facade.** `Hifz\...` becomes `Backkeep\...`; the facade
  `Hifz` becomes `Backkeep`; `HifzException` becomes `BackkeepException`.
- **Config file.** `config/hifz.php` becomes `config/backkeep.php`, and every
  key moves from `hifz.*` to `backkeep.*`. Re-publish the config and carry your
  values over.
- **Environment variables.** Every `HIFZ_*` becomes `BACKKEEP_*`
  (for example `HIFZ_ENCRYPTION_KEY` becomes `BACKKEEP_ENCRYPTION_KEY`).
  Rename them in `.env` **before** the first run: an encrypted backup cannot be
  decrypted if the key variable is not read.
- **Artisan commands.** `hifz:*` becomes `backkeep:*`. Update cron entries and
  scripts.
- **Database tables.** `hifz_backups` and `hifz_backup_logs` become
  `backkeep_backups` and `backkeep_backup_logs`. Rename them before running
  `php artisan migrate`, otherwise new empty tables are created and the old
  history is left behind:
  `RENAME TABLE hifz_backups TO backkeep_backups, hifz_backup_logs TO backkeep_backup_logs;`
  (MySQL/MariaDB; use `ALTER TABLE ... RENAME TO ...` on PostgreSQL and SQLite).
  Also mark the three old migrations as run or delete their rows from
  `migrations`.
- **Routes and views.** Route names `hifz.*` become `backkeep.*`; the default
  UI prefix and published view or migration tags change the same way.
- **Stored files.** Backups already written keep their file names. The default
  protected-copy folder `storage/hifz-protected` becomes
  `storage/backkeep-protected`; move the old folder or point
  `backkeep.restore.safety_path` at it, so existing protected copies are still
  found. The UI settings file is renamed likewise.
- The GitHub repository moves to `elbanbydev/backkeep`; the old address
  redirects.

## 0.5.0 - 2026-12-04

- **Laravel 10, 11, 12 and 13 are supported again.** The package works for
  whatever version a project runs. PHP 8.1 is now enough (Laravel 10's floor).
  CI runs the suite on every one of the four. Laravel 10 and 11 are past their
  security support: that is the framework's status, not Backkeep's, and Composer
  needs `audit.block-insecure` off to install them.
- `guzzlehttp/guzzle` is now a real requirement. Laravel 10 only suggests it, so
  webhook alerts failed there without it.

## 0.4.2 - 2026-12-04

- **Laravel 11 is no longer supported.** It is past its security support and
  every one of its releases carries advisories that Composer refuses to
  install without an override. Backkeep now requires Laravel 12 or 13, and the CI
  matrix no longer spends a job proving compatibility with a framework nobody
  should be running.

## 0.4.1 - 2026-12-04

Hardening round: every item below was found by testing against real servers
and then fixed, not by reading the code.

- **MySQL and MariaDB dumps keep views, triggers, procedures, functions and
  events.** They were left out entirely, so a restore over a live database
  dropped every trigger with the table it belonged to, and a restore onto a
  fresh server lost all five. The dump strips `DEFINER` and wraps each body in
  the mysql client's `DELIMITER` command; the splitter understands `DELIMITER`
  now, which also makes restoring a mysqldump that contains routines work.
- **A restore checks the artifact's checksum before it touches anything**, not
  only in the preview. A changed file is refused before the protected copy,
  before the maintenance window and before the first statement. The artifact is
  pulled and checked first, so a destination that is down or a file that changed
  costs nothing. Protected copies record a checksum and recovery checks it.
- **Dumps are taken and restored in UTC with `sql_mode='NO_AUTO_VALUE_ON_ZERO'`.**
  A database with a `0000-00-00` date could not be restored at all under MySQL's
  default strict mode, and `TIMESTAMP` values no longer shift between servers in
  different time zones. Both session settings are put back afterwards.
- **A local destination writes durably.** The artifact is copied to a temporary
  name, flushed with `fsync` and renamed, so a name that exists is a file that
  is on the disk; a process killed mid-copy no longer leaves something that
  looks like a backup.
- **Backups are no longer world readable.** Artifacts and protected copies are
  0640 in 0750 directories, a restore's working directory is 0700, and the
  settings file is 0640.
- **Extraction refuses to start when the disk cannot hold the unpacked
  archive**, instead of filling the disk halfway through a restore.
- **A SQLite dump is opened and checked before it replaces the live database.**
  A SQLite backup is the database file itself, so restoring one was a file
  copy: nothing inside it was read on the way in, and a file that was already
  broken when it was taken was copied over the live database while the restore
  reported success. It is now opened with `PRAGMA quick_check` first, and the
  copy is renamed into place so a full disk cannot leave half a database
  behind.
- **A view whose table no longer exists is left out of the dump.** MySQL keeps
  such a view in the catalogue and only complains when something selects from
  it, so the dump wrote it out and the restore stopped on it: one broken view
  made the whole backup unusable.
- **`backkeep:unlock`** drops the lock a process that died is still holding, so a
  machine that lost power does not block every backup for an hour.
- Tests: the UI is tested the way an outsider meets it (every page and action
  against a guest, signed download links that are tampered with, expired or
  unsigned, settings that try to smuggle a secret or a boot setting), the
  splitter is fuzzed against 300 random inputs and every chunk size, and CI runs
  the suite on Laravel 12 and 13 as well as PHP 8.2 to 8.5.

## 0.4.0 - 2026-12-04

Tested against real servers rather than mocks, which found the bugs below.

- **PostgreSQL restore over a live database works.** The dump is written with
  `--clean --if-exists` and the restore runs in one transaction, so restoring
  onto a database that already has the schema no longer stops with "relation
  already exists".
- **A PostgreSQL dump written by a newer `pg_dump` restores.** Settings the
  target server does not have (such as `transaction_timeout` from `pg_dump` 17
  into PostgreSQL 16) are dropped from a temporary copy before `psql` runs. The
  stored dump is never changed and data is never scanned.
- **Restore streams the dump.** A 15 MB dump used to exhaust 256 MB of PHP
  memory; a 3,000,000 row MySQL database now restores with 44 MB peak. Same for
  reading the dump to list unknown tables.
- **FTP to a real server works.** The root is now empty with the configured
  folder as a path prefix, instead of a doubled path.
- **A backup that reached some destinations but not all is no longer silent.**
  It is `completed` with an error note naming the missing destinations, shown by
  `backkeep:run`, in the alert, in the webhook message and in the UI, and
  `backkeep:doctor` gains "Last backup reached every destination".
- **Restore and verify use every destination.** The artifact is pulled from the
  recorded destination and falls back to the others; `backkeep:verify` checks every
  copy and prints a `Destination` column.
- **Delete does not lose the record of a backup that still has a copy.**
  `Backkeep::delete()` throws and keeps the row when a destination refuses the
  delete; `backkeep:delete {id} --forget` drops it anyway, and the UI shows the
  error instead of a success.
- **Webhooks are configurable without editing code.** `BACKKEEP_WEBHOOK_URL`,
  `BACKKEEP_WEBHOOK_DRIVER` and `BACKKEEP_WEBHOOK_CHAT_ID`; `backkeep:notify-test` tests the
  webhooks as well as mail; Discord messages are cut at 1,900 characters and
  Telegram at 4,000; a failure is logged with the webhook URL scrubbed.
- The README was rewritten: install, every config option with its env var,
  destinations, safe restore, recovery, verify, doctor, webhooks, the UI, what
  was tested on real servers, and what is not tested.
- Real-database tests (`tests/Integration`) run when `BACKKEEP_IT_DRIVER` is set,
  and CI now starts MySQL 8.4, MariaDB 10.11 and PostgreSQL 16 and restores a
  live database on each.
- The config comment, the UI hints and the docs now say that the dump and
  restore binary options and the timeouts are PostgreSQL only.

## 0.3.1 - 2026-12-04

- New Health page in the admin UI: the monitoring and setup checks (what `backkeep:doctor` runs) on every visit, plus a button that writes a probe file to every enabled destination, reads it back and deletes it, with a clear ok or FAILED row for each. `backkeep:destinations` now shares the same code.

## 0.3.0 - 2026-12-04

- Every option in `config/backkeep.php` can now be seen and changed in the admin UI, apart from secrets (FTP login, encryption key, webhook URLs, named disks) and values fixed at boot (routes, middleware, table names), which stay in config and show read only. New Restore tab (including `drop_unknown_tables`) and an Advanced tab for rarely needed options (queue, lock, binaries, timeouts, temp path). Destinations are editable. Defaults are unchanged.
- Saved values are validated (ranges, allowed words, include paths must exist, encryption needs a key in config). Saving one tab no longer drops values saved on another.

## 0.2.1 - 2026-12-04

- `backkeep.restore.drop_unknown_tables` (off by default, MySQL/MariaDB): a restore or rollback can also drop tables created after the backup, so the database ends up exactly as it was. `--dry-run` lists them.

- Database dumps leave out `sessions`, `cache` and `cache_locks` by default (MySQL/MariaDB), so a restore no longer signs everyone out. Existing published configs keep their own `exclude_tables`.

## 0.2.0 - 2026-12-04

- Safe restore: before any restore, a full protected copy of the live state
  (files and database) is taken into `backkeep.restore.safety_path`, outside every
  destination, so retention, `backkeep:clean` and restore never touch it. If the
  copy cannot be taken, the restore does not start. A restore runs behind the
  maintenance lock and leaves a marker if the process dies. `backkeep:recover
  --restore-safety --force` restores from a throwaway working copy, retries
  from a fresh copy, and brings the site back up. `backkeep:protected` lists and
  deletes copies; nothing deletes one automatically.
- The web UI has a Protected copies page: keep, roll back or delete, each
  behind a typed confirmation. The UI middleware now defaults to
  `['web', 'auth']`.
- A database restore no longer wipes Backkeep's own backup list, and no longer
  brings back a held lock when the cache store is the database.
- Laravel 13 support.

- Optional web UI, off by default: a backup list with counters and filters,
  a detail page with the operation log, restore behind a typed confirmation,
  delete, download, taking a backup from the page, and a settings page in six
  tabs whose saved values live in a JSON file over the config rather than
  rewriting your .env.
- Health monitoring: `backkeep:doctor` reports whether backups are still running,
  the last one's age and the state of every destination; optional Slack,
  Discord and Telegram webhooks announce a completed or failed backup.
- Integrity verification: every backup records a SHA-256 of its artifact,
  `backkeep:verify` checks it on demand, and a restore refuses an artifact whose
  hash no longer matches.
- Cloud destinations: any number of named filesystem disks, tried in the
  configured order, with per-destination retries, and `backkeep:destinations` to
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
- Artisan commands: `backkeep:run`, `backkeep:list`, `backkeep:stats`, `backkeep:restore`,
  `backkeep:delete`, `backkeep:clean`, `backkeep:test`, `backkeep:notify-test`.
