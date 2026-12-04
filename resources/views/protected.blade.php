@extends('backkeep::layout')

@section('title', 'Protected copies · Backkeep')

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
    <h1>Protected copies</h1>
    <p class="sub">
        A full copy of the live state (files and database) taken before every restore.
        Stored in <code>{{ $directory }}</code>. Retention, clean and restore never touch it.
        A copy is deleted only when you delete it here.
    </p>

    @if ($copies === [])
        <div class="panel"><div class="empty">No protected copies. One appears here before the next restore.</div></div>
    @endif

    @foreach ($copies as $copy)
        <div class="panel" @if ($highlight === $copy['name']) style="border-color:var(--brand)" @endif>
            @if ($highlight === $copy['name'])
                <p><strong>This is the copy from the restore you just ran.</strong> It can be large. Keep it to roll back later, or delete it.</p>
            @endif
            <h3><code>{{ $copy['name'] }}</code></h3>
            <div class="meta">
                <div><div class="k">Taken</div><div class="v">{{ $copy['created_at'] }}</div></div>
                <div><div class="k">Size</div><div class="v">{{ $size($copy['size']) }}</div></div>
                <div><div class="k">Files</div><div class="v">{{ $copy['files'] }}</div></div>
                <div><div class="k">Reason</div><div class="v">{{ $copy['reason'] }}</div></div>
            </div>
            <div class="row-actions" style="margin-top:12px">
                <span class="hint" style="margin:0 6px 0 0">Keep: do nothing, it stays.</span>

                <details class="modal">
                    <summary class="btn primary">Roll back to this copy</summary>
                    <div class="modal-body">
                        <div class="modal-card">
                            <h3>Roll back to {{ $copy['name'] }}</h3>
                            <p>
                                This replaces live data with the state held in this copy. It restores from a
                                throwaway copy of it and retries on failure; the protected copy itself is never changed.
                            </p>
                            <form method="post" action="{{ route('backkeep.ui.protected.rollback', $copy['name']) }}">
                                @csrf
                                <label for="rb-{{ $loop->index }}">Type the copy name to confirm</label>
                                <input type="text" id="rb-{{ $loop->index }}" name="confirm" autocomplete="off" placeholder="{{ $copy['name'] }}">
                                <div class="modal-actions">
                                    <a class="btn" href="{{ route('backkeep.ui.protected') }}">Cancel</a>
                                    <button class="btn danger" type="submit">Roll back now</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </details>

                <details class="modal">
                    <summary class="btn danger">Delete</summary>
                    <div class="modal-body">
                        <div class="modal-card">
                            <h3>Delete {{ $copy['name'] }}</h3>
                            <p>After this, the state it held can no longer be restored. This cannot be undone.</p>
                            <form method="post" action="{{ route('backkeep.ui.protected.destroy', $copy['name']) }}">
                                @csrf
                                @method('DELETE')
                                <label for="del-{{ $loop->index }}">Type the copy name to confirm</label>
                                <input type="text" id="del-{{ $loop->index }}" name="confirm" autocomplete="off" placeholder="{{ $copy['name'] }}">
                                <div class="modal-actions">
                                    <a class="btn" href="{{ route('backkeep.ui.protected') }}">Cancel</a>
                                    <button class="btn danger" type="submit">Delete it</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </details>
            </div>
        </div>
    @endforeach
@endsection
