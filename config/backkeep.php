<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | A single switch for the whole package. When it is false, backkeep:run and
    | the scheduled run do nothing and every backup command says so.
    |
    */

    'enabled' => (bool) env('BACKKEEP_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Environments
    |--------------------------------------------------------------------------
    |
    | Every backup is tagged with the environment it was taken from, so a
    | production backup is never restored over a staging database by mistake.
    | Add or remove names freely; they are just labels stored on the row.
    |
    */

    'environments' => ['production', 'staging', 'local'],

    'environment' => env('BACKKEEP_ENVIRONMENT', env('APP_ENV', 'production')),

    /*
    |--------------------------------------------------------------------------
    | Destinations
    |--------------------------------------------------------------------------
    |
    | Every enabled destination receives a copy of each backup. The first
    | enabled one is the primary: its location is the one recorded on the
    | backup row and the one a download link points at.
    |
    | The local destination keeps the reference implementation's two-path
    | idea: a primary folder, and an optional second folder that gets an
    | automatic copy (another disk, a mounted network share, a USB drive).
    |
    */

    'destinations' => [

        'local' => [
            'enabled' => (bool) env('BACKKEEP_LOCAL_ENABLED', true),
            'path' => env('BACKKEEP_LOCAL_PATH', storage_path('backkeep')),
            'secondary_path' => env('BACKKEEP_LOCAL_SECONDARY_PATH'),
        ],

        'ftp' => [
            'enabled' => (bool) env('BACKKEEP_FTP_ENABLED', false),
            'host' => env('BACKKEEP_FTP_HOST'),
            'port' => (int) env('BACKKEEP_FTP_PORT', 21),
            'username' => env('BACKKEEP_FTP_USERNAME'),
            'password' => env('BACKKEEP_FTP_PASSWORD'),
            'path' => env('BACKKEEP_FTP_PATH', '/backups'),
            'passive' => (bool) env('BACKKEEP_FTP_PASSIVE', true),
            'ssl' => (bool) env('BACKKEEP_FTP_SSL', false),
            'timeout' => (int) env('BACKKEEP_FTP_TIMEOUT', 30),
        ],

        /*
         | Any number of named disks, in the order you want them tried.
         |
         | 'disks' => [
         |     's3' => ['disk' => 's3', 'path' => 'backkeep', 'attempts' => 3],
         |     'r2' => ['disk' => 'r2', 'path' => 'backkeep'],
         | ],
         |
         | Each entry becomes a destination named after its key. A disk that
         | fails three times in a row no longer stops the backup: the next
         | destination still receives the file.
         */

        'disks' => [],

        /*
         | One Laravel filesystem disk: s3, spaces, r2, b2, a second local
         | disk. Nothing cloud specific lives in this package, the disk
         | configuration in your own config/filesystems.php decides.
         */

        'disk' => [
            'enabled' => (bool) env('BACKKEEP_DISK_ENABLED', false),
            'disk' => env('BACKKEEP_DISK', 's3'),
            'path' => env('BACKKEEP_DISK_PATH', 'backkeep'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | MySQL, MariaDB and SQLite are dumped and restored in pure PHP over PDO,
    | so they work on shared hosting where shell binaries are unavailable (and
    | streamed, so a large database does not fill PHP's memory). PostgreSQL
    | always uses pg_dump and psql: dump.binary and restore.binary set their
    | paths when they are not on the PATH. They have no effect on MySQL.
    |
    */

    'database' => [
        'connection' => env('BACKKEEP_DB_CONNECTION'),
        'chunk' => (int) env('BACKKEEP_DB_CHUNK', 500),
        // Tables a MySQL/MariaDB dump leaves out, and therefore a restore
        // leaves alone. Sessions and cache hold nothing worth keeping, and
        // restoring them signs everyone out (the admin who just ran the
        // restore included) and brings back a stale cache lock.
        'exclude_tables' => ['sessions', 'cache', 'cache_locks'],
        'dump' => [
            'binary' => env('BACKKEEP_DB_DUMP_BINARY'),
            'timeout' => (int) env('BACKKEEP_DB_DUMP_TIMEOUT', 600),
        ],
        'restore' => [
            'binary' => env('BACKKEEP_DB_RESTORE_BINARY'),
            'timeout' => (int) env('BACKKEEP_DB_RESTORE_TIMEOUT', 900),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Files
    |--------------------------------------------------------------------------
    |
    | Paths may be absolute or relative to the application base path. Names in
    | `exclude` match any path segment, so "vendor" also skips nested vendor
    | folders. .env is excluded by default on purpose: a backup that carries
    | your secrets off the server is a liability unless you encrypt it.
    |
    */

    'files' => [
        'include' => [
            storage_path('app/public'),
        ],
        'exclude' => [
            'vendor',
            'node_modules',
            '.git',
            '.env',
            'backkeep',
        ],
        'follow_links' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Archive
    |--------------------------------------------------------------------------
    |
    | compression false stores a database-only backup as a plain .sql file.
    | File backups are always zipped, that is the archive itself.
    |
    | Encryption is AES-256-GCM over the finished artifact. The key is any
    | string: it is hashed into a 32 byte key. Keep it outside the backup, in
    | your .env and in your password manager. A backup you cannot decrypt is
    | not a backup.
    |
    */

    'archive' => [
        'compression' => (bool) env('BACKKEEP_COMPRESSION', true),
        'encryption' => [
            'enabled' => (bool) env('BACKKEEP_ENCRYPTION', false),
            'key' => env('BACKKEEP_ENCRYPTION_KEY'),
        ],
        'temporary_path' => env('BACKKEEP_TEMP_PATH'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | After a successful run, the oldest completed backups beyond max_count
    | are deleted (auto_cleanup) together with their files. Failed rows are
    | kept for inspection unless keep_failed is false.
    |
    */

    'retention' => [
        'max_count' => (int) env('BACKKEEP_MAX_BACKUPS', 3),
        'auto_cleanup' => (bool) env('BACKKEEP_AUTO_CLEANUP', true),
        'keep_failed' => (bool) env('BACKKEEP_KEEP_FAILED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Schedule
    |--------------------------------------------------------------------------
    |
    | Registers the backup on Laravel's scheduler when enabled. Frequency is
    | daily, weekly or monthly, at the given hour and minute in the
    | application timezone.
    |
    */

    'schedule' => [
        'enabled' => (bool) env('BACKKEEP_SCHEDULE', false),
        'frequency' => env('BACKKEEP_SCHEDULE_FREQUENCY', 'daily'),
        'hour' => (int) env('BACKKEEP_SCHEDULE_HOUR', 22),
        'minute' => (int) env('BACKKEEP_SCHEDULE_MINUTE', 15),
        'type' => env('BACKKEEP_SCHEDULE_TYPE', 'full'),
        'environment' => env('BACKKEEP_SCHEDULE_ENVIRONMENT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | A backup of a real application takes longer than a web request should
    | live, so the package can push the work onto a queue. sync=true runs it
    | inline, which is what a small site or a test suite wants.
    |
    */

    'queue' => [
        'sync' => (bool) env('BACKKEEP_QUEUE_SYNC', true),
        'connection' => env('BACKKEEP_QUEUE_CONNECTION'),
        'queue' => env('BACKKEEP_QUEUE'),
        'timeout' => (int) env('BACKKEEP_QUEUE_TIMEOUT', 1800),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Plain mail through the application's mailer. `to` accepts a comma
    | separated list in the environment variable. Download links are signed
    | URLs for the route below, so they stop working after download_ttl
    | minutes and cannot be guessed.
    |
    */

    'notifications' => [
        'mail' => [
            'enabled' => (bool) env('BACKKEEP_MAIL', false),
            'to' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKKEEP_MAIL_TO', ''))))),
            'on_success' => (bool) env('BACKKEEP_MAIL_ON_SUCCESS', true),
            'on_failure' => (bool) env('BACKKEEP_MAIL_ON_FAILURE', true),
            'include_download_links' => (bool) env('BACKKEEP_MAIL_DOWNLOAD_LINKS', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monitoring
    |--------------------------------------------------------------------------
    |
    | stale_after_hours is the age at which a backup counts as missing rather
    | than late. webhooks reach a phone: Slack, Discord, Telegram or any URL
    | that accepts a JSON body.
    |
    */

    'monitoring' => [
        'stale_after_hours' => (int) env('BACKKEEP_STALE_AFTER_HOURS', 48),
        'minimum_free_megabytes' => (int) env('BACKKEEP_MIN_FREE_MB', 512),
        // One webhook from the environment (slack, discord or telegram). For several, list them here:
        // [['driver' => 'slack', 'url' => '...'], ['driver' => 'telegram', 'url' => '...', 'chat_id' => '...']]
        'webhooks' => env('BACKKEEP_WEBHOOK_URL') ? [[
            'driver' => env('BACKKEEP_WEBHOOK_DRIVER', 'slack'),
            'url' => env('BACKKEEP_WEBHOOK_URL'),
            'chat_id' => env('BACKKEEP_WEBHOOK_CHAT_ID'),
        ]] : [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Restore
    |--------------------------------------------------------------------------
    |
    | maintenance_mode puts the application into maintenance for the length of
    | the restore, so users do not read half-restored data. lock_seconds is how
    | long the one-at-a-time lock lives if the process dies mid-run.
    |
    */

    'restore' => [
        'maintenance_mode' => (bool) env('BACKKEEP_RESTORE_MAINTENANCE', true),

        /*
         | A backup of what is live right now, taken before anything is
         | replaced. If the restore then fails halfway, that backup is the way
         | back. Set it to false only if a restore of your data is cheaper than
         | the wait for a full backup.
         */
        'safety_backup' => (bool) env('BACKKEEP_RESTORE_SAFETY_BACKUP', true),

        /*
         | Off: a restore puts back the tables the backup holds and leaves any
         | table created since alone. On: tables that are not in the backup are
         | dropped, so the database ends up exactly as it was (and a rollback
         | to a protected copy is exact). The protected copy is taken first, so
         | it can be undone. MySQL and MariaDB only; Backkeep's own tables, sessions
         | and cache are never dropped. Files are not affected.
         */
        'drop_unknown_tables' => (bool) env('BACKKEEP_RESTORE_DROP_UNKNOWN_TABLES', false),

        /*
         | Where the in-progress marker lives, so backkeep:recover can find it
         | after a restore that never finished.
         */
        'state_path' => env('BACKKEEP_RESTORE_STATE_PATH'),

        /*
         | Where the protected copies live. They are written straight into this
         | directory, not into a destination, so retention, backkeep:clean and a
         | restore never delete or change one. Deleting one is a decision
         | someone makes with `php artisan backkeep:protected delete <name>`.
         */
        'safety_path' => env('BACKKEEP_RESTORE_SAFETY_PATH'),

        /*
         | How many times recovery tries a fresh copy of the protected archive
         | before giving up. Each attempt restores from a throwaway copy, so the
         | original is never written to.
         */
        'safety_retries' => (int) env('BACKKEEP_RESTORE_SAFETY_RETRIES', 3),
    ],

    'lock_seconds' => (int) env('BACKKEEP_LOCK_SECONDS', 3600),

    /*
    |--------------------------------------------------------------------------
    | Download route
    |--------------------------------------------------------------------------
    |
    | Off by default. When enabled it registers GET {prefix}/backups/{id}
    | behind the signed middleware, which is what notification links use.
    | Point it at a middleware group that suits you, and keep the package
    | routes out of the public internet if your backups are sensitive.
    |
    */

    'download' => [
        'enabled' => (bool) env('BACKKEEP_DOWNLOAD_ROUTE', false),
        'prefix' => env('BACKKEEP_DOWNLOAD_PREFIX', 'backkeep'),
        'middleware' => ['web', 'signed'],
        'ttl' => (int) env('BACKKEEP_DOWNLOAD_TTL', 4320),
    ],

    /*
    |--------------------------------------------------------------------------
    | Web UI
    |--------------------------------------------------------------------------
    |
    | Off by default, and it stays off until you turn it on. When it is on it
    | registers a small set of Blade pages under the prefix below, behind the
    | middleware you name: listing with filters and counters, one backup's
    | detail page with its log, restore with a typed confirmation, and a
    | settings page in six tabs.
    |
    | The default is ['web', 'auth']: the pages can restore and delete backups
    | and download a database, so they are closed to anyone who is not signed
    | in. Add your own gate, for example 'can:manage-backups'. The package
    | cannot know how your application signs people in; if you have no 'auth'
    | middleware, define one before turning the UI on.
    |
    | Settings saved in the UI are written to a JSON file in storage, not to
    | your .env: the config file stays the source of truth, and a saved value
    | is an override you can reset from the same page.
    |
    */

    'ui' => [
        'enabled' => (bool) env('BACKKEEP_UI_ENABLED', false),
        'prefix' => env('BACKKEEP_UI_PREFIX', 'backkeep'),
        'middleware' => ['web', 'auth'],
        'per_page' => (int) env('BACKKEEP_UI_PER_PAGE', 20),
        'title' => env('BACKKEEP_UI_TITLE', 'Backkeep backups'),
        'settings_path' => env('BACKKEEP_UI_SETTINGS_PATH'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    */

    'tables' => [
        'backups' => 'backkeep_backups',
        'logs' => 'backkeep_backup_logs',
    ],

];
