<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Admin') — {{ \App\Models\Setting::get('site_title') }}</title>
<link rel="stylesheet" href="{{ asset('assets/netmon.css') }}">
<script src="{{ asset('assets/netmon.js') }}"></script>
</head>
<body>
<div class="admin">
  <aside class="side">
    <a class="brand" href="{{ route('admin.dashboard') }}"><span class="logo">📡</span>{{ \App\Models\Setting::get('site_title') }}</a>
    <nav>
      @php $is = fn ($p) => request()->routeIs($p) ? 'active' : ''; @endphp
      <a class="{{ $is('admin.dashboard') }}" href="{{ route('admin.dashboard') }}">📊 Dashboard</a>
      <a class="{{ $is('admin.servers.*') }}" href="{{ route('admin.servers.index') }}">🖥️ Server Ubuntu</a>
      <a class="{{ $is('admin.mikrotiks.*') }}" href="{{ route('admin.mikrotiks.index') }}">📶 MikroTik Cabang</a>
      <a class="{{ $is('admin.events') }}" href="{{ route('admin.events') }}">🔔 Log Kejadian</a>
      <div class="sep"></div>
      <a class="{{ $is('admin.settings') }}" href="{{ route('admin.settings') }}">⚙️ Pengaturan</a>
      <a class="{{ $is('admin.account') }}" href="{{ route('admin.account') }}">👤 Akun Admin</a>
      <a href="{{ route('monitor') }}" target="_blank">🖵 Monitor Publik ↗</a>
      <div class="sep"></div>
      <form method="POST" action="{{ route('logout') }}">@csrf
        <a href="#" onclick="this.closest('form').submit();return false">🚪 Keluar ({{ auth()->user()->username }})</a>
      </form>
    </nav>
  </aside>
  <main class="main">
    @if (session('ok'))<div class="alert ok">{{ session('ok') }}</div>@endif
    @if (session('err'))<div class="alert err">{{ session('err') }}</div>@endif
    @if ($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
    @yield('content')
  </main>
</div>
@stack('scripts')
</body>
</html>
