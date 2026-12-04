# Branch: cloud destinations

**What it adds.** More than one disk destination, each with a name, tried in
the order you list them, with optional retries.

The base package ships one `disk` destination. That is enough to say "also put
a copy on S3", and not enough for the setups people actually run: a durable
bucket and a cheap one, a local disk for fast restores and an off-site copy for
the day the server is gone.

## Configuration

```php
'destinations' => [
    'disks' => [
        's3'  => ['disk' => 's3',  'path' => 'backkeep', 'attempts' => 3],
        'r2'  => ['disk' => 'r2',  'path' => 'backkeep'],
        'nas' => ['disk' => 'local-nas', 'path' => 'backkeep'],
    ],
],
```

Each key becomes a destination name, so a backup row records `s3` as its
primary destination and the JSON `locations` column keeps the path on every
destination that accepted the file.

## What changes in behaviour

- **Order is priority.** The first destination that accepts the file becomes
  the primary, which is the one a download link uses first.
- **A failing disk does not lose the backup.** If S3 refuses, the run continues
  to R2 and the operation log records the failure on `store:s3`. The backup is
  then `completed` with a warning ("Stored, but not on every destination: s3"),
  shown by `backkeep:run`, in the alert and on the backup row, and `backkeep:doctor`
  keeps flagging it until the next run reaches every destination.
- **A restore does not depend on the primary.** The artifact is pulled from the
  recorded destination and, if that copy is gone, from the other destinations
  that hold one.
- **Retries are per destination.** `attempts` and `retry_delay_ms` wrap a
  destination so a dropped connection is retried with a growing pause instead
  of failing the copy.

## Checking it before you need it

```bash
php artisan backkeep:destinations
```

Writes a probe file to every destination, reads its size back, deletes it, and
prints a table. A wrong bucket key or a folder without write permission fails
here rather than during a backup.

## What it does not do

- No per-destination retention. Retention is global: the newest N backups
  survive, and they survive everywhere.
- No upload bandwidth limits. A large archive goes up at whatever the network
  gives.
- No destination-specific encryption keys. One key, all destinations.
