# feature/admin-ui

Ready-made pages for the package: the list, one backup, restore, and settings.
Off by default.

## What it adds

- `GET {prefix}` — every backup with five counter cards (total, completed,
  failed, stored size, age of the last good backup), filters for name, type,
  status, environment and a date range, and a paged table.
- `GET {prefix}/backups/{id}` — one backup: size, duration, start and finish,
  destination, every stored copy, and its whole operation log.
- Restore from that page behind a modal that asks for the backup name typed
  exactly. A restore replaces live data, so an "are you sure" button is not
  enough.
- Delete, with the same kind of modal, and a download link that streams the
  artifact from whichever destination holds it.
- Take a backup from the list page: type and environment, run inline.
- `GET {prefix}/protected` — the protected copies taken before restores. After
  a restore from the UI you land here with that copy highlighted and the
  choice in front of you: keep it (do nothing), roll back to it, or delete it.
  Rollback and delete both need the copy name typed exactly. Nothing is ever
  deleted automatically, and a rollback restores from a throwaway copy, so the
  protected one is never changed.
- `GET {prefix}/health` runs the monitoring and setup checks; `POST {prefix}/health/destinations` writes, reads back and deletes a probe file on every enabled destination and shows one row each.
- `GET {prefix}/settings/{tab}` — eight tabs: General, Database, Files,
  Destinations, Retention (with the schedule and the stale-after threshold),
  Notifications, Restore, Advanced. Every option in `config/backkeep.php` is
  editable here except secrets (FTP login, encryption key, webhook URLs, named
  disks) and the values fixed at boot (routes, middleware, table names), which
  Advanced shows read only. Paths, numbers and choices are validated, and
  encryption cannot be switched on without a key in config.

## Where settings are saved

Nowhere near your `.env`. A value changed in the UI is written to
`storage/app/backkeep/settings.json` (or `backkeep.ui.settings_path`) and laid over
`config/backkeep.php` when the package boots. The config file stays the source of
truth, one page shows every saved value, and a button clears them all.

Keys that would be dangerous to change from a browser are not editable at all:
the encryption key never leaves the config, and the destination credentials
(the FTP password, the disk name) stay in the config file. The Destinations tab
shows what is enabled and where each one writes, and points at
`backkeep:destinations` and `backkeep:doctor` for proving it.

## Turning it on

```dotenv
BACKKEEP_UI_ENABLED=true
BACKKEEP_UI_PREFIX=backkeep
```

and, in `config/backkeep.php`, the middleware that suits you:

```php
'ui' => [
    'enabled' => env('BACKKEEP_UI_ENABLED', false),
    'middleware' => ['web', 'auth', 'can:manage-backups'],
],
```

The package cannot know how your application signs people in, and these pages
can download a database and replace it. Put them behind your own auth.

## What it deliberately does not do

- No JavaScript and no build step: one layout, a `<style>` block and
  `<details>` for the modals. Nothing to compile, nothing to publish unless you
  want to (`php artisan vendor:publish --tag=backkeep-views`).
- No live progress while a backup runs: the run happens inside the request and
  the page comes back when it is done. A queued run belongs in `backkeep:run
  --queue` and your queue dashboard.
- No incremental chain restore: that branch has no chain restore yet, so the UI
  cannot offer one.
- No multi-user anything: no roles, no audit of who pressed restore. Your auth
  middleware and your own logs cover that.

## Cost of merging

Adds routes, controllers, views and a settings store, all inert until
`backkeep.ui.enabled` is true. The only thing that touches the existing package is
one `apply()` call in the service provider and a `loadViewsFrom`.
