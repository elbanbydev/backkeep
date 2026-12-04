# Hifz (حفظ)

[![CI](https://github.com/elbanbydev/hifz/actions/workflows/ci.yml/badge.svg)](https://github.com/elbanbydev/hifz/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE.md)

Backups for Laravel that you can actually restore.

بالعربي: [docs/ar/README.md](docs/ar/README.md)

> **Status: v0.1.0, EXPERIMENTAL.** The feature set is complete and the suite
> runs on PHP 8.2 to 8.5, but nothing here has been run against a real
> production database yet. Try it on a copy of your data before you trust it
> with the original. What is covered and what is not is listed at the bottom,
> plainly.

## Why another backup package

Because most backup tools stop at "the file was written". The interesting
part is everything after that: whether the second copy landed, whether the old
ones were cleaned up, whether the person who needed it at 3am could get in, and
whether the restore actually worked.

Hifz does the boring parts and writes down what happened:

- **Database, files, or both.** One archive for a full backup, so a restore
  cannot half-succeed because someone grabbed the wrong two files.
- **Two places, at least.** A primary folder and an optional second folder
  that gets an automatic copy. Add FTP or any Laravel disk (S3, Spaces, R2) and
  every destination receives a copy. One destination failing does not lose the
  backup while another accepted it.
- **No shell required.** The MySQL/MariaDB and SQLite dumps are written in
  plain PHP over PDO, because the hosts that need backups most are shared
  hosts with no `mysqldump`.
- **Retention that runs itself.** Keep the newest N; the rest and their files
  go, on schedule or on demand.
- **Encryption when the backup leaves the server.** AES-256-GCM, chunked, with
  a key you hold.
- **A restore that refuses to guess.** It needs an explicit confirmation, it
  checks the archive for unsafe paths, and it tells you what it did.
- **A log per backup.** Which step ran, what it found, what failed.

## Requirements

- PHP 8.2 or newer
- Laravel 11 or 12
- `ext-zip` for file backups
- `ext-pdo` for the database dump (plus the driver for your database)
- For PostgreSQL: the `pg_dump` and `psql` binaries

## Install

```bash
composer require elbanbydev/hifz
php artisan vendor:publish --tag=hifz-config
php artisan vendor:publish --tag=hifz-migrations
php artisan migrate
```

Then check the server before you trust it:

```bash
php artisan hifz:test
```

It tells you whether the backup folder is writable, whether the zip extension
is there, how many tables it can see, and whether the encryption key is set
when you asked for encryption.

## Take a backup

```bash
php artisan hifz:run              # full: database + files
php artisan hifz:run database
php artisan hifz:run files --environment=staging
php artisan hifz:run full --queue # hand it to the queue
```

Or from code:

```php
use Hifz\Facades\Hifz;

$backup = Hifz::run('full', 'production');

$backup->status;      // completed / failed
$backup->path;        // where the primary destination put it
$backup->humanSize(); // "42.10 MB"
$backup->logs;        // every step, in order
```

A failed run does not throw at you in the middle of a request: the row is
marked `failed` with the error, the log says which step gave up, and the
notification goes out. `hifz:run` exits non-zero so a cron or a deploy script
notices.

## See what you have

```bash
php artisan hifz:list --status=completed
php artisan hifz:stats
```

`hifz:stats` answers the four questions worth asking: how many ran, how many
succeeded, how many failed, and how much space they take.

## Restore

```bash
php artisan hifz:restore 12 --type=full --force
```

Without `--force` nothing happens; the command says why. The three restore
types are `database`, `files` and `full`, and each one refuses to pretend: a
`database` restore of a files-only backup fails with a sentence that says so
instead of leaving you with a half-restored site.

What a restore does, in order: pull the artifact down from the destination it
was stored on, decrypt it if it is encrypted, unpack it, run the SQL, then copy
the files back over the application root. Every step is reported.

**Two things to know before you restore in production:**

1. Take a backup of the current state first. A restore replaces data.
2. If you restore a **SQLite** database, reconnect afterwards
   (`DB::purge()`); the connection was pointing at the file you just replaced.

## Destinations

```php
// config/hifz.php
'destinations' => [
    'local' => [
        'enabled' => true,
        'path' => storage_path('hifz'),
        'secondary_path' => '/mnt/backup-drive/hifz', // automatic second copy
    ],
    'ftp' => [
        'enabled' => true,
        'host' => env('HIFZ_FTP_HOST'),
        // ...
    ],
    'disk' => [
        'enabled' => true,
        'disk' => 's3',        // any disk from config/filesystems.php
        'path' => 'hifz',
    ],
],
```

The FTP destination needs `league/flysystem-ftp`
(`composer require league/flysystem-ftp`); Hifz says so instead of failing
with a driver error. The `disk` destination works with anything Laravel can
mount, which means S3, DigitalOcean Spaces, Cloudflare R2 and Backblaze B2 need
no Hifz code at all.

## Retention

```php
'retention' => [
    'max_count' => 3,          // keep the newest three
    'auto_cleanup' => true,    // delete the rest after a successful run
    'keep_failed' => true,     // failed rows stay for inspection
],
```

`php artisan hifz:clean --dry-run` tells you what would go without deleting
anything.

## Schedule

```php
'schedule' => [
    'enabled' => true,
    'frequency' => 'daily',   // daily, weekly, monthly
    'hour' => 22,
    'minute' => 15,
    'type' => 'full',
],
```

The package registers itself on Laravel's scheduler, so your usual
`php artisan schedule:run` cron is all you need.

## Notifications

```php
'notifications' => [
    'mail' => [
        'enabled' => true,
        'to' => ['ops@example.com'],
        'on_success' => true,
        'on_failure' => true,
        'include_download_links' => true,
    ],
],
```

`php artisan hifz:notify-test` sends one mail so you find out now, not during
an outage, that the mail settings are wrong.

Download links are signed and expire (`hifz.download.ttl`, minutes). The route
is **off by default**; turn it on only where the middleware group fits your
application, because a link to a backup is a link to your whole database.

## Encryption

```php
'archive' => [
    'encryption' => [
        'enabled' => true,
        'key' => env('HIFZ_ENCRYPTION_KEY'),
    ],
],
```

AES-256-GCM, 1 MiB chunks, each chunk authenticated. A backup that was edited
in storage fails to decrypt instead of restoring garbage.

**Keep the key somewhere that is not the backup.** A key inside the archive is
not encryption. If you lose the key, the backup is gone; that is the trade.

## Programmatic API

```php
Hifz::run('database');          // Backup
Hifz::queue('full');            // dispatched, returns void
Hifz::backups(['status' => 'completed'], 50);
Hifz::stats();                  // BackupStats
Hifz::restore(12, 'database', force: true);
Hifz::delete(12);
Hifz::clean(dryRun: true);
Hifz::check();                  // SystemCheck
```

Events: `BackupStarted`, `BackupCompleted`, `BackupFailed`, `RestoreStarted`,
`RestoreCompleted`, `RestoreFailed`. Every one carries the `Backup`.

## Commands

| Command | What it does |
| --- | --- |
| `hifz:run {type}` | Take a backup: `database`, `files` or `full` |
| `hifz:list` | List backups, filter by type, status or environment |
| `hifz:stats` | Counts, sizes, average duration |
| `hifz:restore {id}` | Restore a backup, behind `--force` |
| `hifz:delete {id}` | Delete a row and its files |
| `hifz:clean` | Apply the retention policy now |
| `hifz:test` | Check this server can take and store a backup |
| `hifz:notify-test` | Send one test mail |

## What is not supported yet

Said plainly, because a backup package that oversells itself is worse than a
small honest one:

- **No incremental backups.** Every run is a full backup. For a large file
  tree that means the archive is the size of the tree, every time.
- **No restore to a scratch database.** A restore goes over the live one.
  Point `hifz.database.connection` at another connection if you want to
  rehearse.
- **PostgreSQL needs the binaries.** `pg_dump` and `psql`. A pure-PHP
  PostgreSQL dump would have to reimplement sequences, defaults and ownership,
  and getting one of them wrong is how a restore quietly loses a column
  default.
- **No per-table backup or restore.** The unit is the whole database.
- **The web UI is optional and off by default.** The core is Artisan
  commands, events and a small API; the pages are an add-on you turn on and
  put behind your own middleware.
- **Not tested against a live MySQL server yet.** The suite covers SQLite
  end to end (dump, restore, retention, encryption); the MySQL dumper is
  exercised through the same code paths but the CI database is SQLite. Say so
  in an issue if you hit something there.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan level 8
composer check     # Pint, PHPStan, Pest
```

## License

MIT. See [LICENSE.md](LICENSE.md).

## Web UI (optional)

Off by default. When you turn it on you get the backup list with counters and
filters, a page per backup with its operation log, restore behind a typed
confirmation, the protected copies (keep, roll back, delete) and a settings
page in six tabs.

```dotenv
HIFZ_UI_ENABLED=true
```

```php
// config/hifz.php
'ui' => [
    'enabled' => true,
    'middleware' => ['web', 'auth'],   // put it behind your own sign-in
],
```

Settings changed in the UI are saved to `storage/app/hifz/settings.json` and
layered over the config (every option except secrets and boot-time values has a field), so `config/hifz.php` stays the source of truth. See
`docs/branches/admin-ui.md` for what it does and does not do.
