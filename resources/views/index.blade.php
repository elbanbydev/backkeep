@extends('backkeep::layout')

@section('title', 'Backups · Backkeep')

@php
    $size = function (int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) { $value /= 1024; $unit++; }
        return number_format($value, $value >= 10 || $unit === 0 ? 0 : 1) . ' ' . $units[$unit];
    };
@endphp

@section('content')
    <h1>Backups</h1>
    <p class="sub">Every run Backkeep has taken, newest first.</p>

    <div class="cards">
        <div class="card">
            <div class="k">Backups</div>
            <div class="v">{{ $stats->total }}</div>
        </div>
        <div class="card">
            <div class="k">Completed</div>
            <div class="v">{{ $stats->completed }}</div>
        </div>
        <div class="card">
            <div class="k">Failed</div>
            <div class="v" style="{{ $stats->failed > 0 ? 'color:var(--bad)' : '' }}">{{ $stats->failed }}</div>
        </div>
        <div class="card">
            <div class="k">Stored</div>
            <div class="v">{{ $size($stats->totalSize) }}</div>
        </div>
        <div class="card">
            <div class="k">Last good backup</div>
            <div class="v" style="font-size:16px">
                @if ($lastBackup)
                    {{ $lastBackup->created_at?->diffForHumans() }}
                @else
                    None yet
                @endif
            </div>
        </div>
    </div>

    <div class="panel">
        <form class="filters" method="get" action="{{ route('backkeep.ui.index') }}">
            <div class="field">
                <label for="q">Name</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="database_backup_…">
            </div>
            <div class="field">
                <label for="type">Type</label>
                <select id="type" name="type">
                    <option value="">Any</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected(($filters['type'] ?? '') === $type->value)>{{ $type->value }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">Any</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->value }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="environment">Environment</label>
                <select id="environment" name="environment">
                    <option value="">Any</option>
                    @foreach ($environments as $environment)
                        <option value="{{ $environment }}" @selected(($filters['environment'] ?? '') === $environment)>{{ $environment }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="from">From</label>
                <input type="date" id="from" name="from" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="to">To</label>
                <input type="date" id="to" name="to" value="{{ $filters['to'] ?? '' }}">
            </div>
            <div class="row-actions">
                <button class="btn primary" type="submit">Filter</button>
                <a class="btn" href="{{ route('backkeep.ui.index') }}">Clear</a>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="row-actions" style="justify-content: space-between; align-items:center; margin-bottom:12px">
            <strong>{{ $backups->total() }} {{ \Illuminate\Support\Str::plural('backup', $backups->total()) }}</strong>
            <details class="modal">
                <summary class="btn primary">Take a backup</summary>
                <div class="modal-body">
                    <div class="modal-card">
                        <h3>Take a backup now</h3>
                        <p>It runs in this request, so a large database or a big folder takes a while.</p>
                        <form method="post" action="{{ route('backkeep.ui.run') }}">
                            @csrf
                            <div class="grid2">
                                <div>
                                    <label for="run-type">What to back up</label>
                                    <select id="run-type" name="type">
                                        <option value="full">Full (database + files)</option>
                                        <option value="database">Database only</option>
                                        <option value="files">Files only</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="run-environment">Environment</label>
                                    <select id="run-environment" name="environment">
                                        @foreach ($environments as $environment)
                                            <option value="{{ $environment }}" @selected($environment === config('backkeep.environment'))>{{ $environment }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="modal-actions">
                                <a class="btn" href="{{ route('backkeep.ui.index') }}">Cancel</a>
                                <button class="btn primary" type="submit">Start</button>
                            </div>
                        </form>
                    </div>
                </div>
            </details>
        </div>

        @if ($backups->isEmpty())
            <div class="empty">No backup matches these filters yet.</div>
        @else
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Environment</th>
                    <th>Size</th>
                    <th>Started</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($backups as $backup)
                    <tr>
                        <td><a href="{{ route('backkeep.ui.show', $backup->getKey()) }}">{{ $backup->name }}</a></td>
                        <td>{{ $backup->type->value }}</td>
                        <td><span class="badge {{ $backup->status->value }}">{{ $backup->status->value }}</span></td>
                        <td>{{ $backup->environment ?? '-' }}</td>
                        <td>{{ $backup->size === null ? '-' : $size($backup->size) }}</td>
                        <td title="{{ $backup->created_at }}">{{ $backup->created_at?->diffForHumans() }}</td>
                        <td>
                            <div class="row-actions">
                                <a class="btn small" href="{{ route('backkeep.ui.show', $backup->getKey()) }}">Open</a>
                                @if ($backup->isCompleted() && $backup->path !== null)
                                    <a class="btn small" href="{{ route('backkeep.ui.download', $backup->getKey()) }}">Download</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $backups->links('backkeep::partials.pagination') }}
        @endif
    </div>
@endsection
