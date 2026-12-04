@extends('backkeep::layout')

@section('title', 'Health · Backkeep')


@section('content')
    <h1>Health</h1>
    <p class="sub">
        Checked just now, on every visit. A backup that quietly stopped running looks the same as a healthy one,
        so this is the page to glance at.
    </p>

    <div class="panel">
        <strong>Monitoring</strong>
        <span class="badge {{ $health->ok() ? '' : 'failed' }}">{{ $health->ok() ? 'all good' : 'needs attention' }}</span>
        <table>
            <tbody>
            @foreach ($health->items as $item)
                <tr>
                    <td>{{ $item['label'] }}</td>
                    <td><span class="badge {{ $item['ok'] ? '' : 'failed' }}">{{ $item['ok'] ? 'ok' : 'problem' }}</span></td>
                    <td>{{ $item['detail'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="panel">
        <strong>Setup</strong>
        <span class="badge {{ $system->ok() ? '' : 'failed' }}">{{ $system->ok() ? 'all good' : 'needs attention' }}</span>
        <table>
            <tbody>
            @foreach ($system->items as $item)
                <tr>
                    <td>{{ $item['label'] }}</td>
                    <td><span class="badge {{ $item['ok'] ? '' : 'failed' }}">{{ $item['ok'] ? 'ok' : 'problem' }}</span></td>
                    <td>{{ $item['detail'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="panel">
        <strong>Test destinations</strong>
        <p class="hint">
            Writes a tiny probe file to every enabled destination, reads its size back and deletes it.
            It never touches a real backup.
        </p>
        <form method="post" action="{{ route('backkeep.ui.health.probe') }}">
            @csrf
            <button class="btn primary" type="submit">Test every destination</button>
        </form>

        @if (is_array($probe))
            <table>
                <thead><tr><th>Destination</th><th>Result</th><th>Location or error</th><th>Bytes</th></tr></thead>
                <tbody>
                @foreach ($probe as $row)
                    <tr>
                        <td>{{ $row['destination'] }}</td>
                        <td><span class="badge {{ $row['ok'] ? '' : 'failed' }}">{{ $row['ok'] ? 'ok' : 'FAILED' }}</span></td>
                        <td><code>{{ $row['detail'] }}</code></td>
                        <td>{{ $row['bytes'] ?? '-' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
