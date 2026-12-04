# Branch: incremental backups

**What it adds.** File backups that carry only what changed, with a chain that
a restore can walk back to a full base.

## Why

A full file backup of a site with 20 GB of uploads, taken every night, is
20 GB a night. Most of those bytes did not change. The cheap fix is not a
smarter archive format, it is knowing which files are new.

## How it works

1. Every file backup records a **manifest**: relative path, size, mtime and
   SHA-256 for every file it covers (`hifz_backups.manifest`).
2. The next run compares its manifest with the newest completed one, and
   archives only the files whose hash changed, plus a small
   `hifz-incremental.json` that lists what changed and what was deleted.
3. The row records `base_backup_id`, so the chain is explicit rather than
   inferred from timestamps.
4. **Chain restore is the open piece.** Restoring an increment on its own
   would leave a mixed file tree, so this branch makes the restore refuse an
   incremental backup with a message that names its base, instead of doing
   something half-right. Walking the chain oldest-first and copying each
   archive in order is the next commit, and it is what to agree on before this
   merges.

```env
HIFZ_INCREMENTAL=true
```

The first run after enabling it is a full one, because there is no earlier
manifest to compare with. That is deliberate: an incremental chain needs a
base that is known to be complete.

## The honest costs

- **A chain is fragile in a way a single file is not.** Delete the base and
  every increment built on it is useless. Retention has to keep the base; this
  branch does not enforce that yet, and that is the main thing to decide before
  merging.
- **The manifest is a full hash pass.** Every run still reads every file to
  compute SHA-256. It saves bandwidth and storage, not disk I/O. An mtime-based
  shortcut would be faster and would miss the case where a file changed without
  its mtime moving.
- **Database dumps stay full.** A partial SQL file is not a backup, and
  restoring a chain of SQL deltas is how people lose tables.
- **Restore is slower**: it applies N files instead of one.

## What it does not do

- No deduplication inside a backup, and no block-level chunking.
- No automatic compaction of an old chain into a new full base.
