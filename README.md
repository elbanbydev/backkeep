# Hifz (حفظ)

[![CI](https://github.com/elbanbydev/hifz/actions/workflows/ci.yml/badge.svg)](https://github.com/elbanbydev/hifz/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE.md)

Backups for Laravel that you can actually restore: database and files, kept in more than one place, checked after they are written, with a restore that takes a safety copy first.

بالعربي: [docs/ar/README.md](docs/ar/README.md)

## Why another backup package

Most backup tools stop at "the file was written". The interesting part is what comes after: did the second copy land, were the old ones cleaned up, is the stored file still the file you wrote, and does the restore work.

- **Database, files, or both**, in one archive, so a restore cannot half-succeed with the wrong two files.
- **Several destinations.** A local folder, an optional second folder, FTP, and any Laravel disk (S3, Spaces, R2, B2). One destination being down does not lose the backup, and the backup says so when it happens.
- **No shell needed** for MySQL, MariaDB and SQLite: the dump is written in PHP over PDO and streamed, so a large database does not fill PHP's memory. PostgreSQL uses `pg_dump` and `psql`.
- **Safe restore.** Before any restore, a full protected copy of what is live is taken, kept outside every destination. If it cannot be taken, the restore does not start. If the restore dies, `hifz:recover` puts the site back.
- **Verification.** Every backup stores a checksum. `hifz:verify` re-reads each stored copy on each destination and compares.
- **Health checks and alerts.** `hifz:doctor` and the Health page tell you when backups stopped running. Mail and Slack, Discord or Telegram webhooks tell you when one fails.
- **Retention that runs itself**, encryption (AES-256-GCM), a schedule, and an optional admin UI where every option is visible and editable.

## Requirements

- PHP 8.1 or newer
- Laravel 10, 11, 12 or 13
- `ext-zip` for file backups
- `ext-pdo` and the driver for your database
- PostgreSQL only: the `pg_dump` and `psql` binaries (same major version as the server or newer)
- FTP: `composer require league/flysystem-ftp`. S3 and other disks: the Flysystem adapter Laravel asks for (`league/flysystem-aws-s3-v3` for S3).

## Install

```bash
composer require elbanbydev/hifz
php artisan vendor:publish --tag=hifz-config
php artisan vendor:publish --tag=hifz-migrations
php artisan migrate
php artisan hifz:test
```

`hifz:test` checks that the backup folder is writable, the zip extension is there, the database is reachable and a key is set if you asked for encryption.

Then take a backup and prove you can restore it, on a copy of your data first:

```bash
php artisan hifz:run full
php artisan hifz:list
php artisan hifz:verify
php artisan hifz:restore 1 --type=database --dry-run   # shows what it would do
```

A five minute walkthrough is in [docs/quickstart.md](docs/quickstart.md).

## Configuration

Everything lives in `config/hifz.php`, and every option has an environment variable (`HIFZ_...`). Defaults are safe. Passwords, keys and webhook URLs are only ever set in config or `.env`, never in the UI.

The options you will touch first:

| What | Env var | Default |
| --- | --- | --- |
| Backup folder | `HIFZ_LOCAL_PATH` | `storage/hifz` |
| Automatic second copy | `HIFZ_LOCAL_SECONDARY_PATH` | none |
| Keep the newest N | `HIFZ_MAX_BACKUPS` | `3` |
| Run on a schedule | `HIFZ_SCHEDULE` (`_FREQUENCY`, `_HOUR`, `_MINUTE`, `_TYPE`) | off |
| Encrypt archives | `HIFZ_ENCRYPTION`, `HIFZ_ENCRYPTION_KEY` | off |
| Mail on success or failure | `HIFZ_MAIL`, `HIFZ_MAIL_TO` | off |
| One webhook | `HIFZ_WEBHOOK_URL`, `HIFZ_WEBHOOK_DRIVER` (`slack`, `discord`, `telegram`), `HIFZ_WEBHOOK_CHAT_ID` | none |
| Admin UI | `HIFZ_UI_ENABLED` | off |
| Hours before a backup counts as missing | `HIFZ_STALE_AFTER_HOURS` | `48` |

The config file is commented and lists the rest (queue, lock, timeouts, restore, tables).

## Take a backup

```bash
php artisan hifz:run              # full: database + files
php artisan hifz:run database
php artisan hifz:run files --environment=staging
php artisan hifz:run full --queue # hand it to the queue
```

From code:

```php
use Hifz\Facades\Hifz;

$backup = Hifz::run('full', 'production');
$backup->status;      // completed / failed
$backup->humanSize(); // "42.10 MB"
$backup->logs;        // every step, in order
```

A failed run does not throw into a request: the row is marked `failed` with the error, the log says which step gave up, and the alert goes out. `hifz:run` exits non-zero so cron or a deploy script notices. A run that stored the backup on some destinations but not all is `completed` with a warning, and `hifz:doctor` keeps flagging it until the next good run.

## Destinations

```php
'destinations' => [
    'local' => ['enabled' => true, 'path' => storage_path('hifz'), 'secondary_path' => '/mnt/drive/hifz'],
    'ftp'   => ['enabled' => true, 'host' => env('HIFZ_FTP_HOST'), 'path' => '/backups' /* , username, password */],
    'disk'  => ['enabled' => true, 'disk' => 's3', 'path' => 'hifz'],
    'disks' => [ // any number of named disks
        'r2' => ['disk' => 'r2', 'path' => 'hifz', 'attempts' => 3],
    ],
],
```

- The FTP folder is created on the first write. It is relative to the login directory.
- The `disk` destination works with anything in `config/filesystems.php`. For S3-compatible services (MinIO, R2, Spaces) set the endpoint and `use_path_style_endpoint` on the disk.
- Check them before you need them: `php artisan hifz:destinations` writes a tiny probe file to each one, reads it back and deletes it. The same test is a button on the Health page.
- Restore and verify use the destination a backup was recorded on first, and fall back to the others that hold a copy.

## Restore

```bash
php artisan hifz:restore 12 --type=full --force
```

The types are `database`, `files` and `full`. Without `--force` nothing happens, and `--dry-run` shows the steps without changing anything.

What a restore does, in order:

1. Takes the lock and (by default) puts the app in maintenance mode.
2. Takes a **protected copy** of the live database and files into `hifz.restore.safety_path`, outside every destination. If this fails, the restore does not start.
3. Pulls the backup, decrypts it, checks the checksum and the archive paths, runs the SQL and copies the files back.
4. Brings the app back up and keeps the protected copy until you delete it.

If the process dies midway, the app stays in maintenance mode and a marker is left. Then:

```bash
php artisan hifz:recover                          # what happened
php artisan hifz:recover --restore-safety --force # put the state back from the protected copy
php artisan hifz:recover --lift                   # just bring the app back up
php artisan hifz:protected list                   # protected copies and their sizes
```

Notes:

- A restore replaces the database contents. Tables created after the backup stay unless you set `HIFZ_RESTORE_DROP_UNKNOWN_TABLES=true` (MySQL and MariaDB only), which makes the database match the backup exactly.
- MySQL and MariaDB dumps leave out `sessions`, `cache` and `cache_locks` by default, so a restore does not log everyone out. Change `database.exclude_tables` if you want them.
- After restoring SQLite the connection is reopened for you.
- Protected copies are never deleted automatically.

## Health, verification and alerts

```bash
php artisan hifz:doctor     # last backup age, failures, destinations, disk space, schedule
php artisan hifz:verify     # re-read each stored copy on each destination and compare checksums
php artisan hifz:destinations
php artisan hifz:notify-test   # sends a test mail and a test message to every webhook
```

Webhooks post `{"text": ...}` (Slack), `{"content": ...}` (Discord) or `{"chat_id": ..., "text": ...}` (Telegram). For several webhooks list them under `monitoring.webhooks`. A webhook that fails does not fail the backup, but it is logged and `hifz:notify-test` shows it.

## Retention, schedule, encryption

```php
'retention' => ['max_count' => 3, 'auto_cleanup' => true, 'keep_failed' => true],
'schedule'  => ['enabled' => true, 'frequency' => 'daily', 'hour' => 22, 'minute' => 15, 'type' => 'full'],
'archive'   => ['encryption' => ['enabled' => true, 'key' => env('HIFZ_ENCRYPTION_KEY')]],
```

- `php artisan hifz:clean --dry-run` shows what retention would delete. A backup is only removed from the list once every stored copy was removed, so a destination that is down never leaves an orphan file behind. `hifz:delete {id} --forget` drops the record anyway.
- The schedule registers on Laravel's scheduler, so your usual `schedule:run` cron is enough.
- Encryption is AES-256-GCM in 1 MiB authenticated chunks. **Keep the key somewhere that is not the backup.** Lose the key and the backup is gone.

## Admin UI (optional)

```dotenv
HIFZ_UI_ENABLED=true
```

Off by default, mounted at `/hifz` behind `['web', 'auth']`. You get the backup list with a log per backup, restore behind a typed confirmation, the protected copies (keep, roll back, delete), a Health page (checks plus a button that tests every destination) and Settings in eight tabs. Every option in `config/hifz.php` is editable there except secrets (FTP login, encryption key, webhook URLs, named disks) and values fixed at boot (routes, middleware, table names), which show read only. Values saved in the UI go to `storage/app/hifz/settings.json` and are laid over the config; `.env` is never rewritten. Details: [docs/branches/admin-ui.md](docs/branches/admin-ui.md).

Put the UI behind your own authorization. A page that can restore a database is only as safe as the middleware in front of it.

## Programmatic API

```php
Hifz::run('database');
Hifz::queue('full');
Hifz::backups(['status' => 'completed'], 50);
Hifz::stats();
Hifz::restore(12, 'database', force: true);
Hifz::delete(12);
Hifz::clean(dryRun: true);
Hifz::check();
```

Events: `BackupStarted`, `BackupCompleted`, `BackupFailed`, `RestoreStarted`, `RestoreCompleted`, `RestoreFailed`.

## Commands

| Command | What it does |
| --- | --- |
| `hifz:run {type}` | Take a backup: `database`, `files` or `full` |
| `hifz:list`, `hifz:stats` | List backups, counts and sizes |
| `hifz:restore {id}` | Restore, behind `--force`; `--dry-run` to preview |
| `hifz:recover` | Inspect and clean up after a restore that did not finish |
| `hifz:protected` | List or delete the protected copies |
| `hifz:verify` | Check stored copies against their checksum |
| `hifz:delete {id}` | Delete a backup and every stored copy |
| `hifz:clean` | Apply retention now |
| `hifz:test`, `hifz:doctor` | Is this server, and the backup system, healthy |
| `hifz:destinations` | Prove every destination takes a file |
| `hifz:notify-test` | Test mail and webhooks |

## What has been tested, and what has not

Tested against real servers (not mocks), restoring over a live database and comparing the data afterwards: MySQL 8.4, MariaDB 10.11, PostgreSQL 14 and SQLite, with unicode, quotes, binary, JSON, NULLs, foreign keys, views and sequences, and a 500,000 row table (about 125 MB of data) restored with 44 MB of PHP memory. FTP against a real FTP server and S3 through an S3-compatible server. Webhook payloads were captured by a local receiver, so the exact HTTP request is verified, but not against the real Slack, Discord or Telegram services. CI runs Pint, PHPStan level 8 and Pest on PHP 8.1 to 8.5 and on Laravel 10, 11, 12 and 13, plus a job that backs up and restores a real MySQL 8.4, MariaDB 10.11 and PostgreSQL 16.

Said plainly:

- **No incremental backups.** Every run is a full backup.
- **MySQL and MariaDB are restored by running the dump statement by statement in PHP.** That is portable and streamed, but a very large database may restore faster with the native client (not measured here). Set `database.connection` to a scratch connection to rehearse.
- **PostgreSQL needs `pg_dump` and `psql`.** A newer `pg_dump` than the server is fine: settings it writes that an older server does not know (such as `transaction_timeout` from `pg_dump` 17 into PostgreSQL 16) are dropped before the restore runs. The dump in storage is never changed.
- **No per-table backup or restore.** The unit is the whole database.
- **`drop_unknown_tables` is MySQL and MariaDB only.**
- **Not tested:** Oracle, SQL Server, real AWS S3, SFTP, and databases in the tens of gigabytes. Open an issue if you hit one.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan level 8
composer check     # Pint, PHPStan, Pest
```

## License

MIT. See [LICENSE.md](LICENSE.md).
