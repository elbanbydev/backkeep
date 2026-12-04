@extends('hifz::layout')

@section('title', 'Settings · Hifz')

@section('content')
    <h1>Settings</h1>
    <p class="sub">
        What Hifz is set to right now. Values saved here are kept in
        <code>{{ $path }}</code> and laid over <code>config/hifz.php</code>, so the file stays the
        source of truth and you can clear the saved ones at any time.
    </p>

    <div class="tabs">
        @foreach ($tabs as $name)
            <a href="{{ route('hifz.ui.settings', ['tab' => $name]) }}" class="{{ $tab === $name ? 'on' : '' }}">
                {{ ucfirst($name) }}
            </a>
        @endforeach
    </div>

    @if ($tab === 'destinations')
        <div class="panel">
            <p class="sub">
                Destinations hold credentials, so they stay in the config file. This is what is enabled
                right now, in the order a backup is written to them.
            </p>
            <table>
                <thead><tr><th>Destination</th><th>Enabled</th><th>Where it writes</th></tr></thead>
                <tbody>
                <tr>
                    <td>local</td>
                    <td><span class="badge {{ config('hifz.destinations.local.enabled') ? '' : 'muted' }}">{{ config('hifz.destinations.local.enabled') ? 'yes' : 'no' }}</span></td>
                    <td><code>{{ config('hifz.destinations.local.path') }}</code>
                        @if (config('hifz.destinations.local.secondary_path'))
                            <div class="hint">second copy: <code>{{ config('hifz.destinations.local.secondary_path') }}</code></div>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td>ftp</td>
                    <td><span class="badge {{ config('hifz.destinations.ftp.enabled') ? '' : 'muted' }}">{{ config('hifz.destinations.ftp.enabled') ? 'yes' : 'no' }}</span></td>
                    <td><code>{{ config('hifz.destinations.ftp.host') ?: 'not configured' }}</code></td>
                </tr>
                <tr>
                    <td>disk</td>
                    <td><span class="badge {{ config('hifz.destinations.disk.enabled') ? '' : 'muted' }}">{{ config('hifz.destinations.disk.enabled') ? 'yes' : 'no' }}</span></td>
                    <td><code>{{ config('hifz.destinations.disk.disk') }}:{{ config('hifz.destinations.disk.path') }}</code></td>
                </tr>
                </tbody>
            </table>
            <p class="hint">
                Proving a destination actually accepts a file is <code>php artisan hifz:destinations</code>,
                and the health check is <code>php artisan hifz:doctor</code>.
            </p>
        </div>
    @else
        <form method="post" action="{{ route('hifz.ui.settings.update') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="{{ $tab }}">

            <div class="panel">
                <div class="grid2">
                    @if ($tab === 'general')
                        @include('hifz::partials.field', ['key' => 'hifz.enabled', 'type' => 'bool', 'label' => 'Hifz is on'])
                        @include('hifz::partials.field', ['key' => 'hifz.environment', 'type' => 'string', 'label' => 'Environment tag', 'hint' => 'Written on every backup, so a production backup is never restored over staging by mistake.'])
                        @include('hifz::partials.field', ['key' => 'hifz.download.enabled', 'type' => 'bool', 'label' => 'Signed download links'])
                        @include('hifz::partials.field', ['key' => 'hifz.download.ttl', 'type' => 'int', 'label' => 'Download link life (minutes)'])
                    @elseif ($tab === 'database')
                        @include('hifz::partials.field', ['key' => 'hifz.database.connection', 'type' => 'string', 'label' => 'Connection name', 'hint' => 'Empty means the application default connection.'])
                        @include('hifz::partials.field', ['key' => 'hifz.database.chunk', 'type' => 'int', 'label' => 'Rows per INSERT', 'hint' => 'Lower it if a big dump runs out of memory.'])
                    @elseif ($tab === 'files')
                        @include('hifz::partials.field', ['key' => 'hifz.files.follow_links', 'type' => 'bool', 'label' => 'Follow symlinks'])
                        @include('hifz::partials.field', ['key' => 'hifz.archive.compression', 'type' => 'bool', 'label' => 'Compress', 'hint' => 'Off stores a database-only backup as a plain .sql file.'])
                        <div>
                            <label>Included paths</label>
                            <div class="hint"><code>{{ implode(', ', (array) config('hifz.files.include')) }}</code></div>
                            <div class="hint">Paths are edited in <code>config/hifz.php</code>: a wrong one here would silently back up nothing.</div>
                        </div>
                        <div>
                            <label>Excluded segments</label>
                            <div class="hint"><code>{{ implode(', ', (array) config('hifz.files.exclude')) }}</code></div>
                        </div>
                    @elseif ($tab === 'retention')
                        @include('hifz::partials.field', ['key' => 'hifz.retention.max_count', 'type' => 'int', 'label' => 'Keep the newest'])
                        @include('hifz::partials.field', ['key' => 'hifz.retention.auto_cleanup', 'type' => 'bool', 'label' => 'Clean up automatically after a run'])
                        @include('hifz::partials.field', ['key' => 'hifz.retention.keep_failed', 'type' => 'bool', 'label' => 'Keep failed rows'])
                        @include('hifz::partials.field', ['key' => 'hifz.schedule.enabled', 'type' => 'bool', 'label' => 'Run on a schedule'])
                        <div>
                            <label for="f-frequency">Frequency</label>
                            <select id="f-frequency" name="hifz.schedule.frequency">
                                @foreach (['daily', 'weekly', 'monthly'] as $frequency)
                                    <option value="{{ $frequency }}" @selected(config('hifz.schedule.frequency') === $frequency)>{{ $frequency }}</option>
                                @endforeach
                            </select>
                            <div class="hint"><code>hifz.schedule.frequency</code></div>
                        </div>
                        @include('hifz::partials.field', ['key' => 'hifz.schedule.hour', 'type' => 'int', 'label' => 'Hour (0-23)'])
                        @include('hifz::partials.field', ['key' => 'hifz.schedule.minute', 'type' => 'int', 'label' => 'Minute (0-59)'])
                        <div>
                            <label for="f-sched-type">What the schedule backs up</label>
                            <select id="f-sched-type" name="hifz.schedule.type">
                                @foreach (['full', 'database', 'files'] as $type)
                                    <option value="{{ $type }}" @selected(config('hifz.schedule.type') === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                            <div class="hint"><code>hifz.schedule.type</code></div>
                        </div>
                        @include('hifz::partials.field', ['key' => 'hifz.monitoring.stale_after_hours', 'type' => 'int', 'label' => 'Hours before a backup counts as missing'])
                    @elseif ($tab === 'notifications')
                        @include('hifz::partials.field', ['key' => 'hifz.notifications.mail.enabled', 'type' => 'bool', 'label' => 'Send mail'])
                        @include('hifz::partials.field', ['key' => 'hifz.notifications.mail.to', 'type' => 'list', 'label' => 'To', 'hint' => 'Comma separated.'])
                        @include('hifz::partials.field', ['key' => 'hifz.notifications.mail.on_success', 'type' => 'bool', 'label' => 'Mail on success'])
                        @include('hifz::partials.field', ['key' => 'hifz.notifications.mail.on_failure', 'type' => 'bool', 'label' => 'Mail on failure'])
                        <div>
                            <label>Webhooks</label>
                            <div class="hint">
                                Slack, Discord or Telegram: <code>php artisan hifz:doctor</code> reads them from
                                <code>config/hifz.php</code> under <code>monitoring.webhooks</code>.
                            </div>
                        </div>
                    @endif
                </div>

                <div class="modal-actions" style="justify-content: flex-start">
                    <button class="btn primary" type="submit">Save this tab</button>
                </div>
            </div>
        </form>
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
