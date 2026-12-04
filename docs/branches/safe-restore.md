# Branch: safe restore

**What it adds.** Three things that turn a restore from a gamble into an
operation: one at a time, offline while it happens, and previewable first.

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
`finally`, so a failure does not leave the site stuck offline. Users stop
reading half-restored rows, and the restored data is the first thing they see.

## Preview

```bash
php artisan hifz:restore 12 --type=full --dry-run
```

It pulls the artifact, decrypts it if needed, unpacks it, counts the files and
the SQL statements, and prints what it *would* do. Nothing is written.

That is the answer to "is this the right backup?" before the irreversible part.

```php
Hifz::restorePreview(12, 'full');
// ['files' => 812, 'statements' => 4311, 'steps' => [...]]
```

## What it does not do

- No restore to a scratch database. A preview tells you what would happen; it
  does not run it somewhere else.
- Maintenance mode is skipped when the application is already down, and it
  does not warn users in advance.
- The lock does not survive a cache flush. If the cache is cleared mid-restore,
  a second restore could start; `lock_seconds` bounds how long a dead lock
  lives.
