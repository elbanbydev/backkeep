# Branch: safe restore

**What it adds.** Four things that turn a restore from a gamble into an
operation: one at a time, offline while it happens, previewable first, and
recoverable after.

## The lock

A cache lock (`hifz:operation`) is taken for the whole backup and the whole
restore. Two overlapping restores, or a scheduled backup firing while someone
restores, now fails with a sentence instead of interleaving writes into the
same database. The lock works across queue workers because it lives in the
cache store, not in the process.

## Maintenance mode

```php
'restore' => ['maintenance_mode' => true],
```

The application goes down for the length of the restore and comes back up in a
`finally`, so an ordinary failure does not leave the site offline. Users stop
reading half-restored rows, and the restored data is the first thing they see.

## A copy of the live data, before anything is replaced

```php
'restore' => ['safety_backup' => true],
```

Before the first byte is replaced, Hifz takes a backup of exactly what it is
about to overwrite: the database, the files, or both, matching the restore
type. Its name ends in `pre-restore`. If that backup fails, the restore refuses
to start and nothing is touched.

## Preview

```bash
php artisan hifz:restore 12 --type=full --dry-run
```

It pulls the artifact, decrypts it if needed, unpacks it, counts the files and
the SQL statements, and prints what it *would* do. Nothing is written.

```php
Hifz::restorePreview(12, 'full');
// ['files' => 812, 'statements' => 4311, 'steps' => [...]]
```

## If a restore dies halfway

A `finally` covers an exception. It does not cover a killed worker, a server
restart, a fatal error or a deploy in the middle of the restore: that process
is gone and nothing runs. So the marker below is written before the site goes
down and removed only when the restore finishes.

`storage/app/hifz/restore-in-progress.json` (`hifz.restore.state_path`) records
the backup being restored, when it started, whether it failed and with what
error, and the name, path and destination of the pre-restore copy.

**Who brings the site back.** Nobody automatically, in that case: the process
that would have done it is dead. Either `php artisan up`, or:

```bash
php artisan hifz:recover           # where am I?
php artisan hifz:recover --lift    # back online, marker cleared, lock released
```

**What state the data is in.** Half restored. A database restore runs statement
by statement and a file restore copies file by file; neither is one atomic
step. Some tables are from the backup while others still hold the old data, and
some files are replaced while others are not. That is the reason the copy is
taken first: the honest way back is the `pre-restore` backup, not a guess about
which half landed.

```bash
php artisan hifz:recover --restore-safety --force
```

## The protected copy

Before any restore, whatever its type, the package takes a full copy of the
current state (files and database) and stores it in `hifz.restore.safety_path`
(env `HIFZ_RESTORE_SAFETY_PATH`, default `storage/hifz-protected`). Point it
outside every backup destination. Restore, retention and `hifz:clean` never
read, change or delete it. If the copy cannot be taken, the restore does not
start.

**Recovery never uses the original.** `hifz:recover --restore-safety --force`
makes a throwaway working copy of the protected copy and restores from that. If
that fails, it retries from a fresh throwaway copy, up to
`hifz.restore.safety_retries` attempts (`HIFZ_RESTORE_SAFETY_RETRIES`, default
3). The protected original stays untouched. If every attempt fails, the command
says so and the original is still there.

**After a successful restore** the result carries the protected copy's name.
The package cannot ask a question by itself, so the admin (command line or UI)
decides:

```bash
php artisan hifz:protected list
php artisan hifz:protected delete <name>   # the only way a copy is deleted
```

Nothing deletes a protected copy automatically. A kept copy can be rolled back
to later through the same recovery path.

## Tables created after the backup

By default a restore leaves tables that are not in the backup alone, and so
does a rollback to a protected copy. Set `hifz.restore.drop_unknown_tables`
(`HIFZ_RESTORE_DROP_UNKNOWN_TABLES=true`) and they are dropped after the
restore, so the database ends up exactly as it was. `--dry-run` lists them.
The protected copy is taken first. Hifz's own tables, `migrations`, and the
tables in `database.exclude_tables` are never dropped. MySQL and MariaDB only
(a SQLite restore replaces the whole file anyway). Files are not affected:
files created after the backup stay.

## What it does not do

- No atomic restore. Nothing makes a restore one step; the copy and the marker
  are what make a half-finished one recoverable.
- No restore to a scratch database. A preview tells you what would happen; it
  does not run it somewhere else.
- Maintenance mode is skipped when the application is already down, and it does
  not warn users in advance.
- The lock does not survive a cache flush. If the cache is cleared mid-restore,
  a second restore could start; `lock_seconds` bounds how long a dead lock
  lives, and `hifz:recover --lift` releases it at once.
- The marker is a file, not a row: it survives the database being replaced, and
  it says nothing about who ran the restore.
