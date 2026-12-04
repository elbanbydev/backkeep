<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', (string) config('backkeep.ui.title', 'Backkeep backups'))</title>
    <style>
        :root {
            --ink: #14201b; --muted: #63736c; --line: #e2e8e4; --bg: #f6f8f7;
            --card: #ffffff; --brand: #0f6b4f; --brand-soft: #e6f3ee;
            --ok: #0f6b4f; --warn: #8a5a00; --bad: #a12626;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink);
            font: 15px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        a { color: var(--brand); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 0 20px; }
        .topbar { background: var(--card); border-bottom: 1px solid var(--line); }
        .topbar .wrap { display: flex; align-items: center; justify-content: space-between; height: 58px; }
        .brand { font-weight: 700; font-size: 17px; color: var(--ink); }
        .brand span { color: var(--muted); font-weight: 500; font-size: 13px; margin-left: 6px; }
        nav a { color: var(--muted); margin-left: 18px; padding: 6px 0; font-weight: 500; }
        nav a.on { color: var(--brand); border-bottom: 2px solid var(--brand); }
        main { padding: 26px 0 60px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        h2 { font-size: 16px; margin: 26px 0 10px; }
        p.sub { color: var(--muted); margin: 0 0 20px; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 22px; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; }
        .card .k { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        .card .v { font-size: 22px; font-weight: 650; margin-top: 4px; }
        .panel { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        th { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: .04em; font-weight: 600; }
        tr:last-child td { border-bottom: 0; }
        .badge { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; background: var(--brand-soft); color: var(--brand); }
        .badge.failed { background: #fdecec; color: var(--bad); }
        .badge.processing, .badge.pending { background: #fff5e0; color: var(--warn); }
        .badge.muted { background: #eef1ef; color: var(--muted); }
        form.filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; }
        label { display: block; font-size: 12px; color: var(--muted); margin-bottom: 4px; font-weight: 600; }
        input[type=text], input[type=search], input[type=date], input[type=number], select, textarea {
            width: 100%; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px;
            font: inherit; background: #fff; color: var(--ink);
        }
        .field { min-width: 150px; flex: 1 1 150px; }
        .btn { display: inline-block; border: 1px solid var(--line); background: #fff; color: var(--ink);
            padding: 8px 14px; border-radius: 8px; font: inherit; font-weight: 600; cursor: pointer; }
        .btn:hover { text-decoration: none; border-color: #cbd6d0; }
        .btn.primary { background: var(--brand); border-color: var(--brand); color: #fff; }
        .btn.danger { background: #fff; border-color: #e6bcbc; color: var(--bad); }
        .btn.small { padding: 5px 10px; font-size: 13px; }
        .flash { border-radius: 10px; padding: 11px 14px; margin-bottom: 16px; font-weight: 500; }
        .flash.ok { background: var(--brand-soft); color: var(--brand); }
        .flash.bad { background: #fdecec; color: var(--bad); }
        .meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; }
        .meta .k { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        .meta .v { font-weight: 600; margin-top: 2px; word-break: break-word; }
        .meta .wide { grid-column: 1 / -1; }
        .row-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        details.modal { display: inline-block; }
        details.modal > summary { list-style: none; cursor: pointer; }
        details.modal > summary::-webkit-details-marker { display: none; }
        .modal-body { position: fixed; inset: 0; background: rgba(10, 20, 16, .45); display: flex; align-items: center; justify-content: center; padding: 20px; z-index: 20; }
        .modal-card { background: #fff; border-radius: 14px; padding: 22px; max-width: 460px; width: 100%; }
        .modal-card h3 { margin: 0 0 8px; font-size: 18px; }
        .modal-card p { color: var(--muted); margin: 0 0 16px; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; }
        .tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 18px; }
        .tabs a { padding: 8px 14px; border-radius: 999px; background: #fff; border: 1px solid var(--line); color: var(--muted); font-weight: 600; font-size: 14px; }
        .tabs a.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .hint { color: var(--muted); font-size: 13px; margin-top: 6px; }
        .hint code { font-size: 12px; }
        .empty { color: var(--muted); padding: 26px 0; text-align: center; }
        code { background: #eef1ef; padding: 1px 6px; border-radius: 6px; font-size: 13px; overflow-wrap: anywhere; }
        .pager { display: flex; gap: 10px; align-items: center; justify-content: space-between; margin-top: 14px; color: var(--muted); }
        @media (max-width: 640px) { .topbar .wrap { height: auto; padding: 10px 16px; flex-direction: column; gap: 8px; align-items: flex-start; } }
    </style>
</head>
<body>
<header class="topbar">
    <div class="wrap">
        <a class="brand" href="{{ route('backkeep.ui.index') }}"><span>Backkeep</span></a>
        <nav>
            <a href="{{ route('backkeep.ui.index') }}" class="{{ request()->routeIs('backkeep.ui.index') ? 'on' : '' }}">Backups</a>
            <a href="{{ route('backkeep.ui.health') }}" class="{{ request()->routeIs('backkeep.ui.health*') ? 'on' : '' }}">Health</a>
            <a href="{{ route('backkeep.ui.protected') }}" class="{{ request()->routeIs('backkeep.ui.protected*') ? 'on' : '' }}">Protected copies</a>
            <a href="{{ route('backkeep.ui.settings') }}" class="{{ request()->routeIs('backkeep.ui.settings*') ? 'on' : '' }}">Settings</a>
        </nav>
    </div>
</header>
<main class="wrap">
    @if (session('backkeep_status'))
        <div class="flash ok">{{ session('backkeep_status') }}</div>
    @endif
    @if (session('backkeep_error'))
        <div class="flash bad">{{ session('backkeep_error') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>
