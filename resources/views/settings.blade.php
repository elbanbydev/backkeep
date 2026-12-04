@extends('hifz::layout')

@section('title', 'Settings · Hifz')

@section('content')
@php
$fields = [
'general' => [
    ['key'=>'hifz.enabled','type'=>'bool','label'=>'Hifz is on','hint'=>''],
    ['key'=>'hifz.environment','type'=>'string','label'=>'Environment tag','hint'=>'Written on every backup, so a production backup is never restored over staging by mistake.'],
    ['key'=>'hifz.environments','type'=>'lines','label'=>'Known environments','hint'=>'One per line. A backup tagged with any other name is refused.'],
    ['key'=>'hifz.download.enabled','type'=>'bool','label'=>'Signed download links','hint'=>''],
    ['key'=>'hifz.download.ttl','type'=>'int','label'=>'Download link life (minutes)','hint'=>''],
],
'database' => [
    ['key'=>'hifz.database.connection','type'=>'string','label'=>'Connection name','hint'=>'Empty means the application default connection.'],
    ['key'=>'hifz.database.chunk','type'=>'int','label'=>'Rows per INSERT','hint'=>'Lower it if a big dump runs out of memory.'],
    ['key'=>'hifz.database.exclude_tables','type'=>'lines','label'=>'Tables left out of every dump','hint'=>'One per line. Sessions, cache and cache_locks are excluded by default because restoring them logs everyone out.'],
],
'files' => [
    ['key'=>'hifz.files.include','type'=>'lines','label'=>'Included paths','hint'=>'One per line, absolute or relative to the app. A path that does not exist is refused.'],
    ['key'=>'hifz.files.exclude','type'=>'lines','label'=>'Excluded segments','hint'=>'One per line. Any path containing one of these is skipped.'],
    ['key'=>'hifz.files.follow_links','type'=>'bool','label'=>'Follow symlinks','hint'=>''],
    ['key'=>'hifz.archive.compression','type'=>'bool','label'=>'Compress','hint'=>'Off stores a database-only backup as a plain .sql file.'],
    ['key'=>'hifz.archive.encryption.enabled','type'=>'bool','label'=>'Encrypt archives','hint'=>'The key itself is only ever set in config (HIFZ_ENCRYPTION_KEY). Turning this on without a key is refused.'],
],
'retention' => [
    ['key'=>'hifz.retention.max_count','type'=>'int','label'=>'Keep the newest','hint'=>''],
    ['key'=>'hifz.retention.auto_cleanup','type'=>'bool','label'=>'Clean up automatically after a run','hint'=>''],
    ['key'=>'hifz.retention.keep_failed','type'=>'bool','label'=>'Keep failed rows','hint'=>''],
    ['key'=>'hifz.schedule.enabled','type'=>'bool','label'=>'Run on a schedule','hint'=>''],
    ['key'=>'hifz.schedule.frequency','type'=>'select','label'=>'Frequency','hint'=>''],
    ['key'=>'hifz.schedule.hour','type'=>'int','label'=>'Hour (0-23)','hint'=>''],
    ['key'=>'hifz.schedule.minute','type'=>'int','label'=>'Minute (0-59)','hint'=>''],
    ['key'=>'hifz.schedule.type','type'=>'select','label'=>'What the schedule backs up','hint'=>''],
    ['key'=>'hifz.schedule.environment','type'=>'string','label'=>'Only schedule in this environment','hint'=>'Empty means every environment.'],
    ['key'=>'hifz.monitoring.stale_after_hours','type'=>'int','label'=>'Hours before a backup counts as missing','hint'=>''],
],
'notifications' => [
    ['key'=>'hifz.notifications.mail.enabled','type'=>'bool','label'=>'Send mail','hint'=>''],
    ['key'=>'hifz.notifications.mail.to','type'=>'list','label'=>'To','hint'=>'Comma separated.'],
    ['key'=>'hifz.notifications.mail.on_success','type'=>'bool','label'=>'Mail on success','hint'=>''],
    ['key'=>'hifz.notifications.mail.on_failure','type'=>'bool','label'=>'Mail on failure','hint'=>''],
    ['key'=>'hifz.notifications.mail.include_download_links','type'=>'bool','label'=>'Include signed download links in the mail','hint'=>''],
],
'restore' => [
    ['key'=>'hifz.restore.maintenance_mode','type'=>'bool','label'=>'Put the app in maintenance mode while restoring','hint'=>''],
    ['key'=>'hifz.restore.safety_backup','type'=>'bool','label'=>'Protected copy before every restore','hint'=>'Restore does not start if this copy fails.'],
    ['key'=>'hifz.restore.safety_retries','type'=>'int','label'=>'Recovery retries','hint'=>''],
    ['key'=>'hifz.restore.safety_path','type'=>'string','label'=>'Where protected copies are kept','hint'=>'Keep it outside every destination.'],
    ['key'=>'hifz.restore.drop_unknown_tables','type'=>'bool','label'=>'Drop tables the backup does not contain','hint'=>'MySQL and MariaDB only. Off by default.'],
],
'advanced' => [
    ['key'=>'hifz.queue.sync','type'=>'bool','label'=>'Run jobs inline (no queue worker)','hint'=>''],
    ['key'=>'hifz.queue.connection','type'=>'string','label'=>'Queue connection','hint'=>'Empty means the default.'],
    ['key'=>'hifz.queue.queue','type'=>'string','label'=>'Queue name','hint'=>''],
    ['key'=>'hifz.queue.timeout','type'=>'int','label'=>'Job timeout (seconds)','hint'=>''],
    ['key'=>'hifz.lock_seconds','type'=>'int','label'=>'Lock life (seconds)','hint'=>'How long one running backup blocks another.'],
    ['key'=>'hifz.archive.temporary_path','type'=>'string','label'=>'Temporary folder','hint'=>'Where archives are built before they move to a destination.'],
    ['key'=>'hifz.database.dump.binary','type'=>'string','label'=>'pg_dump binary (PostgreSQL only)','hint'=>'Empty means find it on the PATH. MySQL, MariaDB and SQLite never use it.'],
    ['key'=>'hifz.database.dump.timeout','type'=>'int','label'=>'Dump timeout (seconds, PostgreSQL only)','hint'=>''],
    ['key'=>'hifz.database.restore.binary','type'=>'string','label'=>'psql binary (PostgreSQL only)','hint'=>'Empty means find it on the PATH. MySQL, MariaDB and SQLite never use it.'],
    ['key'=>'hifz.database.restore.timeout','type'=>'int','label'=>'Restore timeout (seconds, PostgreSQL only)','hint'=>''],
    ['key'=>'hifz.monitoring.minimum_free_megabytes','type'=>'int','label'=>'Warn below this much free disk (MB)','hint'=>'0 turns the check off.'],
    ['key'=>'hifz.restore.state_path','type'=>'string','label'=>'Restore state file folder','hint'=>''],
    ['key'=>'hifz.ui.per_page','type'=>'int','label'=>'Rows per page','hint'=>''],
    ['key'=>'hifz.ui.title','type'=>'string','label'=>'Browser tab title','hint'=>''],
],
'destinations' => [
    ['key'=>'hifz.destinations.local.enabled','type'=>'bool','label'=>'Local disk','hint'=>''],
    ['key'=>'hifz.destinations.local.path','type'=>'string','label'=>'Local path','hint'=>''],
    ['key'=>'hifz.destinations.local.secondary_path','type'=>'string','label'=>'Second copy path','hint'=>'Empty means no second copy.'],
    ['key'=>'hifz.destinations.ftp.enabled','type'=>'bool','label'=>'FTP','hint'=>''],
    ['key'=>'hifz.destinations.ftp.host','type'=>'string','label'=>'FTP host','hint'=>''],
    ['key'=>'hifz.destinations.ftp.port','type'=>'int','label'=>'FTP port','hint'=>''],
    ['key'=>'hifz.destinations.ftp.path','type'=>'string','label'=>'FTP folder','hint'=>''],
    ['key'=>'hifz.destinations.ftp.passive','type'=>'bool','label'=>'Passive mode','hint'=>''],
    ['key'=>'hifz.destinations.ftp.ssl','type'=>'bool','label'=>'FTPS','hint'=>''],
    ['key'=>'hifz.destinations.ftp.timeout','type'=>'int','label'=>'FTP timeout (seconds)','hint'=>''],
    ['key'=>'hifz.destinations.disk.enabled','type'=>'bool','label'=>'Laravel disk','hint'=>''],
    ['key'=>'hifz.destinations.disk.disk','type'=>'string','label'=>'Disk name','hint'=>'A disk from config/filesystems.php.'],
    ['key'=>'hifz.destinations.disk.path','type'=>'string','label'=>'Folder on the disk','hint'=>''],
],
];
@endphp

    <h1>Settings</h1>
    <p class="sub">
        What Hifz is set to right now. Values saved here are kept in
        <code>{{ $path }}</code> and laid over <code>config/hifz.php</code>, so the file stays the
        source of truth and you can clear the saved ones at any time.
    </p>

    <div class="tabs">
        @foreach ($tabs as $name)
            <a href="{{ route('hifz.ui.settings', ['tab' => $name]) }}" class="{{ $tab === $name ? 'on' : '' }}">
                {{ $name === 'advanced' ? 'Advanced' : ucfirst($name) }}
            </a>
        @endforeach
    </div>

    @if ($tab === 'destinations')
        <div class="panel">
            <p class="sub">
                The FTP username and password, and any named disks, hold credentials and stay in
                <code>config/hifz.php</code>. Everything else about a destination is here. Order of writing:
                local, ftp, disk.
            </p>
        </div>
    @endif

    <form method="post" action="{{ route('hifz.ui.settings.update') }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="tab" value="{{ $tab }}">

        <div class="panel">
            <div class="grid2">
                @foreach ($fields[$tab] as $field)
                    @include('hifz::partials.field', $field)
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
                FTP login: {{ config('hifz.destinations.ftp.username') ? 'set' : 'not set' }} ·
                named disks: <code>{{ implode(', ', array_keys((array) config('hifz.destinations.disks'))) ?: 'none' }}</code>
            </div>
            <div class="hint">Check that a destination really accepts files with <code>php artisan hifz:destinations</code>.</div>
        </div>
    @elseif ($tab === 'notifications')
        <div class="panel">
            <strong>Webhooks</strong>
            <div class="hint">
                {{ count((array) config('hifz.monitoring.webhooks')) }} configured. The URLs are secrets, so they
                stay in <code>config/hifz.php</code> under <code>monitoring.webhooks</code>.
            </div>
        </div>
    @elseif ($tab === 'advanced')
        <div class="panel">
            <strong>Fixed at boot (read only)</strong>
            <p class="hint">These decide where routes and tables are created, so they cannot change while the app runs. Set them in config or .env.</p>
            <table>
                <tbody>
                <tr><td>UI route prefix</td><td><code>{{ config('hifz.ui.prefix') }}</code></td></tr>
                <tr><td>UI middleware</td><td><code>{{ implode(', ', (array) config('hifz.ui.middleware')) }}</code></td></tr>
                <tr><td>Download prefix</td><td><code>{{ config('hifz.download.prefix') }}</code></td></tr>
                <tr><td>Download middleware</td><td><code>{{ implode(', ', (array) config('hifz.download.middleware')) }}</code></td></tr>
                <tr><td>Backups table</td><td><code>{{ config('hifz.tables.backups') }}</code></td></tr>
                <tr><td>Logs table</td><td><code>{{ config('hifz.tables.logs') }}</code></td></tr>
                </tbody>
            </table>
        </div>
    @endif

    @if ($overrides !== [])
        <div class="panel">
            <strong>Saved values</strong>
            <p class="hint">{{ count($overrides) }} value(s) come from this page rather than the config file.</p>
            <form method="post" action="{{ route('hifz.ui.settings.reset') }}">
                @csrf
                <button class="btn danger" type="submit">Clear saved values</button>
            </form>
        </div>
    @endif
@endsection
