@extends('backkeep::layout')

@section('title', 'Settings · Backkeep')

@section('content')
@php
$fields = [
'general' => [
    ['key'=>'backkeep.enabled','type'=>'bool','label'=>'Backkeep is on','hint'=>''],
    ['key'=>'backkeep.environment','type'=>'string','label'=>'Environment tag','hint'=>'Written on every backup, so a production backup is never restored over staging by mistake.'],
    ['key'=>'backkeep.environments','type'=>'lines','label'=>'Known environments','hint'=>'One per line. A backup tagged with any other name is refused.'],
    ['key'=>'backkeep.download.enabled','type'=>'bool','label'=>'Signed download links','hint'=>''],
    ['key'=>'backkeep.download.ttl','type'=>'int','label'=>'Download link life (minutes)','hint'=>''],
],
'database' => [
    ['key'=>'backkeep.database.connection','type'=>'string','label'=>'Connection name','hint'=>'Empty means the application default connection.'],
    ['key'=>'backkeep.database.chunk','type'=>'int','label'=>'Rows per INSERT','hint'=>'Lower it if a big dump runs out of memory.'],
    ['key'=>'backkeep.database.exclude_tables','type'=>'lines','label'=>'Tables left out of every dump','hint'=>'One per line. Sessions, cache and cache_locks are excluded by default because restoring them logs everyone out.'],
],
'files' => [
    ['key'=>'backkeep.files.include','type'=>'lines','label'=>'Included paths','hint'=>'One per line, absolute or relative to the app. A path that does not exist is refused.'],
    ['key'=>'backkeep.files.exclude','type'=>'lines','label'=>'Excluded segments','hint'=>'One per line. Any path containing one of these is skipped.'],
    ['key'=>'backkeep.files.follow_links','type'=>'bool','label'=>'Follow symlinks','hint'=>''],
    ['key'=>'backkeep.archive.compression','type'=>'bool','label'=>'Compress','hint'=>'Off stores a database-only backup as a plain .sql file.'],
    ['key'=>'backkeep.archive.encryption.enabled','type'=>'bool','label'=>'Encrypt archives','hint'=>'The key itself is only ever set in config (BACKKEEP_ENCRYPTION_KEY). Turning this on without a key is refused.'],
],
'retention' => [
    ['key'=>'backkeep.retention.max_count','type'=>'int','label'=>'Keep the newest','hint'=>''],
    ['key'=>'backkeep.retention.auto_cleanup','type'=>'bool','label'=>'Clean up automatically after a run','hint'=>''],
    ['key'=>'backkeep.retention.keep_failed','type'=>'bool','label'=>'Keep failed rows','hint'=>''],
    ['key'=>'backkeep.schedule.enabled','type'=>'bool','label'=>'Run on a schedule','hint'=>''],
    ['key'=>'backkeep.schedule.frequency','type'=>'select','label'=>'Frequency','hint'=>''],
    ['key'=>'backkeep.schedule.hour','type'=>'int','label'=>'Hour (0-23)','hint'=>''],
    ['key'=>'backkeep.schedule.minute','type'=>'int','label'=>'Minute (0-59)','hint'=>''],
    ['key'=>'backkeep.schedule.type','type'=>'select','label'=>'What the schedule backs up','hint'=>''],
    ['key'=>'backkeep.schedule.environment','type'=>'string','label'=>'Only schedule in this environment','hint'=>'Empty means every environment.'],
    ['key'=>'backkeep.monitoring.stale_after_hours','type'=>'int','label'=>'Hours before a backup counts as missing','hint'=>''],
],
'notifications' => [
    ['key'=>'backkeep.notifications.mail.enabled','type'=>'bool','label'=>'Send mail','hint'=>''],
    ['key'=>'backkeep.notifications.mail.to','type'=>'list','label'=>'To','hint'=>'Comma separated.'],
    ['key'=>'backkeep.notifications.mail.on_success','type'=>'bool','label'=>'Mail on success','hint'=>''],
    ['key'=>'backkeep.notifications.mail.on_failure','type'=>'bool','label'=>'Mail on failure','hint'=>''],
    ['key'=>'backkeep.notifications.mail.include_download_links','type'=>'bool','label'=>'Include signed download links in the mail','hint'=>''],
],
'restore' => [
    ['key'=>'backkeep.restore.maintenance_mode','type'=>'bool','label'=>'Put the app in maintenance mode while restoring','hint'=>''],
    ['key'=>'backkeep.restore.safety_backup','type'=>'bool','label'=>'Protected copy before every restore','hint'=>'Restore does not start if this copy fails.'],
    ['key'=>'backkeep.restore.safety_retries','type'=>'int','label'=>'Recovery retries','hint'=>''],
    ['key'=>'backkeep.restore.safety_path','type'=>'string','label'=>'Where protected copies are kept','hint'=>'Keep it outside every destination.'],
    ['key'=>'backkeep.restore.drop_unknown_tables','type'=>'bool','label'=>'Drop tables the backup does not contain','hint'=>'MySQL and MariaDB only. Off by default.'],
],
'advanced' => [
    ['key'=>'backkeep.queue.sync','type'=>'bool','label'=>'Run jobs inline (no queue worker)','hint'=>''],
    ['key'=>'backkeep.queue.connection','type'=>'string','label'=>'Queue connection','hint'=>'Empty means the default.'],
    ['key'=>'backkeep.queue.queue','type'=>'string','label'=>'Queue name','hint'=>''],
    ['key'=>'backkeep.queue.timeout','type'=>'int','label'=>'Job timeout (seconds)','hint'=>''],
    ['key'=>'backkeep.lock_seconds','type'=>'int','label'=>'Lock life (seconds)','hint'=>'How long one running backup blocks another.'],
    ['key'=>'backkeep.archive.temporary_path','type'=>'string','label'=>'Temporary folder','hint'=>'Where archives are built before they move to a destination.'],
    ['key'=>'backkeep.database.dump.binary','type'=>'string','label'=>'pg_dump binary (PostgreSQL only)','hint'=>'Empty means find it on the PATH. MySQL, MariaDB and SQLite never use it.'],
    ['key'=>'backkeep.database.dump.timeout','type'=>'int','label'=>'Dump timeout (seconds, PostgreSQL only)','hint'=>''],
    ['key'=>'backkeep.database.restore.binary','type'=>'string','label'=>'psql binary (PostgreSQL only)','hint'=>'Empty means find it on the PATH. MySQL, MariaDB and SQLite never use it.'],
    ['key'=>'backkeep.database.restore.timeout','type'=>'int','label'=>'Restore timeout (seconds, PostgreSQL only)','hint'=>''],
    ['key'=>'backkeep.monitoring.minimum_free_megabytes','type'=>'int','label'=>'Warn below this much free disk (MB)','hint'=>'0 turns the check off.'],
    ['key'=>'backkeep.restore.state_path','type'=>'string','label'=>'Restore state file folder','hint'=>''],
    ['key'=>'backkeep.ui.per_page','type'=>'int','label'=>'Rows per page','hint'=>''],
    ['key'=>'backkeep.ui.title','type'=>'string','label'=>'Browser tab title','hint'=>''],
],
'destinations' => [
    ['key'=>'backkeep.destinations.local.enabled','type'=>'bool','label'=>'Local disk','hint'=>''],
    ['key'=>'backkeep.destinations.local.path','type'=>'string','label'=>'Local path','hint'=>''],
    ['key'=>'backkeep.destinations.local.secondary_path','type'=>'string','label'=>'Second copy path','hint'=>'Empty means no second copy.'],
    ['key'=>'backkeep.destinations.ftp.enabled','type'=>'bool','label'=>'FTP','hint'=>''],
    ['key'=>'backkeep.destinations.ftp.host','type'=>'string','label'=>'FTP host','hint'=>''],
    ['key'=>'backkeep.destinations.ftp.port','type'=>'int','label'=>'FTP port','hint'=>''],
    ['key'=>'backkeep.destinations.ftp.path','type'=>'string','label'=>'FTP folder','hint'=>''],
    ['key'=>'backkeep.destinations.ftp.passive','type'=>'bool','label'=>'Passive mode','hint'=>''],
    ['key'=>'backkeep.destinations.ftp.ssl','type'=>'bool','label'=>'FTPS','hint'=>''],
    ['key'=>'backkeep.destinations.ftp.timeout','type'=>'int','label'=>'FTP timeout (seconds)','hint'=>''],
    ['key'=>'backkeep.destinations.disk.enabled','type'=>'bool','label'=>'Laravel disk','hint'=>''],
    ['key'=>'backkeep.destinations.disk.disk','type'=>'string','label'=>'Disk name','hint'=>'A disk from config/filesystems.php.'],
    ['key'=>'backkeep.destinations.disk.path','type'=>'string','label'=>'Folder on the disk','hint'=>''],
],
];
@endphp

    <h1>Settings</h1>
    <p class="sub">
        What Backkeep is set to right now. Values saved here are kept in
        <code>{{ $path }}</code> and laid over <code>config/backkeep.php</code>, so the file stays the
        source of truth and you can clear the saved ones at any time.
    </p>

    <div class="tabs">
        @foreach ($tabs as $name)
            <a href="{{ route('backkeep.ui.settings', ['tab' => $name]) }}" class="{{ $tab === $name ? 'on' : '' }}">
                {{ $name === 'advanced' ? 'Advanced' : ucfirst($name) }}
            </a>
        @endforeach
    </div>

    @if ($tab === 'destinations')
        <div class="panel">
            <p class="sub">
                The FTP username and password, and any named disks, hold credentials and stay in
                <code>config/backkeep.php</code>. Everything else about a destination is here. Order of writing:
                local, ftp, disk.
            </p>
        </div>
    @endif

    <form method="post" action="{{ route('backkeep.ui.settings.update') }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="tab" value="{{ $tab }}">

        <div class="panel">
            <div class="grid2">
                @foreach ($fields[$tab] as $field)
                    @include('backkeep::partials.field', $field)
                @endforeach
            </div>

            <div class="modal-actions" style="justify-content: flex-start">
                <button class="btn primary" type="submit">Save this tab</button>
            </div>
        </div>
    </form>

    @if ($tab === 'destinations')
        <div class="panel">
            <strong>Config-only</strong>
            <div class="hint">
                FTP login: {{ config('backkeep.destinations.ftp.username') ? 'set' : 'not set' }} ·
                named disks: <code>{{ implode(', ', array_keys((array) config('backkeep.destinations.disks'))) ?: 'none' }}</code>
            </div>
            <div class="hint">Check that a destination really accepts files with <code>php artisan backkeep:destinations</code>.</div>
        </div>
    @elseif ($tab === 'notifications')
        <div class="panel">
            <strong>Webhooks</strong>
            <div class="hint">
                {{ count((array) config('backkeep.monitoring.webhooks')) }} configured. The URLs are secrets, so they
                stay in <code>config/backkeep.php</code> under <code>monitoring.webhooks</code>.
            </div>
        </div>
    @elseif ($tab === 'advanced')
        <div class="panel">
            <strong>Fixed at boot (read only)</strong>
            <p class="hint">These decide where routes and tables are created, so they cannot change while the app runs. Set them in config or .env.</p>
            <table>
                <tbody>
                <tr><td>UI route prefix</td><td><code>{{ config('backkeep.ui.prefix') }}</code></td></tr>
                <tr><td>UI middleware</td><td><code>{{ implode(', ', (array) config('backkeep.ui.middleware')) }}</code></td></tr>
                <tr><td>Download prefix</td><td><code>{{ config('backkeep.download.prefix') }}</code></td></tr>
                <tr><td>Download middleware</td><td><code>{{ implode(', ', (array) config('backkeep.download.middleware')) }}</code></td></tr>
                <tr><td>Backups table</td><td><code>{{ config('backkeep.tables.backups') }}</code></td></tr>
                <tr><td>Logs table</td><td><code>{{ config('backkeep.tables.logs') }}</code></td></tr>
                </tbody>
            </table>
        </div>
    @endif

    @if ($overrides !== [])
        <div class="panel">
            <strong>Saved values</strong>
            <p class="hint">{{ count($overrides) }} value(s) come from this page rather than the config file.</p>
            <form method="post" action="{{ route('backkeep.ui.settings.reset') }}">
                @csrf
                <button class="btn danger" type="submit">Clear saved values</button>
            </form>
        </div>
    @endif
@endsection
