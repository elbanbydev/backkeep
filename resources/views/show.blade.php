@extends('backkeep::layout')

@section('title', $backup->name . ' · Backkeep')

@php
    $size = function (?int $bytes): string {
        if ($bytes === null) { return '-'; }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) { $value /= 1024; $unit++; }
        return number_format($value, $value >= 10 || $unit === 0 ? 0 : 1) . ' ' . $units[$unit];
    };
    $duration = $backup->duration_ms === null ? '-' : ($backup->duration_ms >= 1000
        ? number_format($backup->duration_ms / 1000, 1) . ' s'
        : $backup->duration_ms . ' ms');
@endphp

@section('content')
    <p class="sub"><a href="{{ route('backkeep.ui.index') }}">&larr; All backups</a></p>
    <h1>{{ $backup->name }}</h1>
    <p class="sub">
        <span class="badge {{ $backup->status->value }}">{{ $backup->status->value }}</span>
        <span class="badge muted">{{ $backup->type->value }}</span>
        @if ($backup->environment)
            <span class="badge muted">{{ $backup->environment }}</span>
        @endif
    </p>

    @if ($backup->error)
        <div class="flash bad">{{ $backup->error }}</div>
    @endif

    <div class="panel">
        <div class="meta">
            <div><div class="k">Stored</div><div class="v">{{ $size($backup->size) }}</div></div>
            <div><div class="k">Took</div><div class="v">{{ $duration }}</div></div>
            <div><div class="k">Started</div><div class="v">{{ $backup->started_at ?? $backup->created_at }}</div></div>
            <div><div class="k">Finished</div><div class="v">{{ $backup->finished_at ?? '-' }}</div></div>
            <div><div class="k">Destination</div><div class="v">{{ $backup->destination ?? '-' }}</div></div>
            <div class="wide"><div class="k">Path</div><div class="v"><code>{{ $backup->path ?? '-' }}</code></div></div>
        </div>
        @if (is_array($backup->locations) && $backup->locations !== [])
            <p class="hint">
                Copies:
                @foreach ($backup->locations as $name => $location)
                    <code>{{ $name }}</code> {{ $location }}@if (! $loop->last) · @endif
                @endforeach
            </p>
        @endif
    </div>

    <div class="panel">
        <div class="row-actions">
            @if ($backup->isCompleted() && $backup->path !== null)
                <a class="btn" href="{{ route('backkeep.ui.download', $backup->getKey()) }}">Download</a>
            @endif

            @if ($backup->isCompleted())
                <details class="modal">
                    <summary class="btn primary">Restore this backup</summary>
                    <div class="modal-body">
                        <div class="modal-card">
                            <h3>Restore {{ $backup->name }}</h3>
                            <p>
                                This replaces live data with what is inside this backup. It cannot be undone
                                from here, so take a fresh backup first if the current data matters.
                            </p>
                            <form method="post" action="{{ route('backkeep.ui.restore', $backup->getKey()) }}">
                                @csrf
                                <div>
                                    <label for="restore-type">What to restore</label>
                                    <select id="restore-type" name="type">
                                        <option value="full">Full (database + files)</option>
                                        <option value="database">Database only</option>
                                        <option value="files">Files only</option>
                                    </select>
                                </div>
                                <div style="margin-top:12px">
                                    <label for="confirm">Type the backup name to confirm</label>
                                    <input type="text" id="confirm" name="confirm" autocomplete="off" placeholder="{{ $backup->name }}">
                                    <div class="hint">Exactly <code>{{ $backup->name }}</code></div>
                                </div>
                                <div class="modal-actions">
                                    <a class="btn" href="{{ route('backkeep.ui.show', $backup->getKey()) }}">Cancel</a>
                                    <button class="btn danger" type="submit">Restore now</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </details>
            @endif

            <details class="modal">
                <summary class="btn danger">Delete</summary>
                <div class="modal-body">
                    <div class="modal-card">
                        <h3>Delete {{ $backup->name }}</h3>
                        <p>The row and every stored copy of the file are removed. This cannot be undone.</p>
                        <form method="post" action="{{ route('backkeep.ui.destroy', $backup->getKey()) }}">
                            @csrf
                            @method('DELETE')
                            <div class="modal-actions">
                                <a class="btn" href="{{ route('backkeep.ui.show', $backup->getKey()) }}">Cancel</a>
                                <button class="btn danger" type="submit">Delete it</button>
                            </div>
                        </form>
                    </div>
                </div>
            </details>
        </div>
    </div>

    <h2>What happened</h2>
    <div class="panel">
        @if ($logs->isEmpty())
            <div class="empty">This backup has no log lines.</div>
        @else
            <table>
                <thead>
                <tr><th>When</th><th>Step</th><th>Level</th><th>Message</th></tr>
                </thead>
                <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td title="{{ $log->created_at }}">{{ $log->created_at?->format('H:i:s') ?? '-' }}</td>
                        <td><code>{{ $log->step }}</code></td>
                        <td>
                            <span class="badge {{ $log->level === 'error' ? 'failed' : 'muted' }}">{{ $log->level }}</span>
                        </td>
                        <td>{{ $log->message }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
