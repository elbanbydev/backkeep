# Branch: integrity verification

**What it adds.** A SHA-256 checksum for every backup, written when the file
is stored, checked again before any restore, and checkable on demand.

## Why

"The file exists" and "the file is the backup" are different claims. A partial
upload, a disk that lied, a sync tool that truncated a file, or a person who
replaced the archive with an empty one all leave a file in the right place
with the right name. The checksum is the only cheap way to tell.

## What changes

- The `backkeep_backups` table gains a `checksum` column (migration included).
- Every successful run records the SHA-256 of the artifact it stored, taken
  from the local file before it is uploaded, so the hash describes the bytes
  that were sent.
- **Restore refuses a backup whose stored bytes no longer match.** The check
  runs after the artifact is pulled down and before anything is decrypted or
  extracted, so a changed file never reaches the database.

## Checking on demand

```bash
php artisan backkeep:verify          # newest ten
php artisan backkeep:verify 12       # one backup
```

It pulls each artifact back down and hashes it. Every destination that holds a
copy is checked and printed in its own row with a `Destination` column, so a
corrupt copy on one destination is named instead of hidden behind a good copy
on another. Each row is `ok`, `MISMATCH` or `FAIL`. Run it weekly from the scheduler if your storage
is not something you trust blindly.

## What it does not do

- It does not detect a **stale** backup (an old file that is still intact).
  That is the health-monitoring branch's job.
- It does not sign anything. A checksum stored next to the file it describes
  protects against corruption, not against someone with write access to both.
  Encryption with a key you hold is the answer to that, and it is in the base
  package.
