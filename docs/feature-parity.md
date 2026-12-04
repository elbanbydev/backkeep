# Where the feature set came from

The feature set was chosen by walking a reference admin panel's backup module
screen by screen, then deciding, for each capability, whether it belongs in a
package and how it should behave when nobody is watching.

| Reference panel | Hifz |
| --- | --- |
| Backup types: database only, files only, full | `hifz:run database`, `hifz:run files`, `hifz:run full` (`Hifz\Enums\BackupType`) |
| Environment tag: production / staging / local | `environment` column on every backup; `--environment` on `hifz:run`; `--environment` filter on `hifz:list` |
| "Processed in the background, you will be notified" | `--queue` on `hifz:run`, `Hifz::queue()`, `RunBackupJob`, mail on finish |
| List with type / status / environment filters | `hifz:list --type --status --environment` |
| Counter cards: total, succeeded, failed, total size | `hifz:stats` (`Hifz\Data\BackupStats`) |
| Per-backup detail: info, file path, exists check, step log, quick stats | `backups` row + `hifz_backup_logs` step log; `hifz:list` shows the stored path |
| Row actions: view, download, restore, delete | `hifz:list`, signed download route, `hifz:restore`, `hifz:delete` |
| Restore modal: database / files / full, plus a confirmation checkbox | `hifz:restore {id} --type --force`; the force flag *is* the checkbox, and it is required |
| Local storage: primary path + secondary path copied automatically | `destinations.local.path` + `secondary_path` (`LocalDestination`) |
| FTP upload with host, port, user, password, path, test connection | `destinations.ftp.*` (`FilesystemDestination` over Flysystem's FTP adapter); `hifz:test` reports whether the destination resolves |
| Retention: max count + automatic cleanup | `retention.max_count`, `retention.auto_cleanup`, `hifz:clean` |
| Email notifications: recipients, success/failure toggles, download links, test mail | `notifications.mail.*`, `hifz:notify-test`, signed links |
| Attachment paths: clients, cases, documents, extra paths | `files.include` (any number of absolute or base-relative paths) and `files.exclude` |
| Compression toggle | `archive.compression` (off stores a database-only backup as plain `.sql`) |
| Encryption toggle | `archive.encryption.enabled` + key, AES-256-GCM |
| Schedule: daily / weekly / monthly at an hour and minute | `schedule.*`, registered on Laravel's scheduler |
| System self-test: folder writable, table count, zip extension | `hifz:test` (`Hifz\Data\SystemCheck`), plus database, destinations, encryption key |
| Manual "clean old backups" button | `hifz:clean` (`--dry-run` first) |

## What was deliberately not copied

- **The panel itself.** A package that ships an admin UI has to ship
  authorization, CSRF, layouts and a route group, and every application wants
  those differently. Hifz ships commands, events and a small API; a panel is a
  thin layer on top.
- **The broken statistics endpoint.** In the reference panel, the statistics
  button hits a route that the detail page route swallows, so it answers with
  a 404 rendered as JSON. `hifz:stats` computes the same numbers directly.
- **A single hardcoded set of environments.** The reference panel offers three.
  Hifz stores whatever label you pass and lists the three common ones as
  defaults, because the next project will have a fourth.

## What was added because a package needs it and a panel does not

- A second and third destination with per-destination failure reporting.
- Retention that deletes the stored file, not just the row.
- A download link that is signed and expires, instead of a logged-in page.
- An operation log written per step, so a failed run says where it stopped.
- Events, so an application can hook its own alerting on top.
- A queued run, because a web request should not carry a full backup.
