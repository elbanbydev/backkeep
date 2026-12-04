# Quickstart

Five minutes, from nothing to a restorable backup.

## 1. Install

```bash
composer require elbanbydev/hifz
php artisan vendor:publish --tag=hifz-config
php artisan vendor:publish --tag=hifz-migrations
php artisan migrate
```

## 2. Point it at a folder

In `.env`:

```env
HIFZ_LOCAL_PATH=/var/backups/my-app
HIFZ_LOCAL_SECONDARY_PATH=/mnt/external/my-app
```

The second path is optional. When it is set, every backup is copied there too,
so a disk failure on the first one is survivable.

## 3. Check the server

```bash
php artisan hifz:test
```

Green here means: folder writable, zip present, database reachable, key set if
you asked for encryption.

## 4. Take one

```bash
php artisan hifz:run full
```

```bash
php artisan hifz:list
```

You should see one row, `completed`, with a size and a path.

## 5. Prove the restore works

Do this now, on a copy, not at 3am on the real thing.

```bash
php artisan hifz:restore 1 --type=full --force
```

If that works, you have a backup. If it does not, you found out on a Tuesday
afternoon.

## 6. Put it on a schedule

```env
HIFZ_SCHEDULE=true
HIFZ_SCHEDULE_FREQUENCY=daily
HIFZ_SCHEDULE_HOUR=22
HIFZ_SCHEDULE_MINUTE=15
HIFZ_MAX_BACKUPS=7
```

Your existing `php artisan schedule:run` cron takes it from there. With
`HIFZ_MAX_BACKUPS=7` and a daily run you keep a week, and the eighth deletes the
first.

## 7. Know when it breaks

```env
HIFZ_MAIL=true
HIFZ_MAIL_TO=you@example.com
```

```bash
php artisan hifz:notify-test
```

A backup nobody hears about is a backup nobody checks.
