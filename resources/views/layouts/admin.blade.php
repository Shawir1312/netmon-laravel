<!DOCTYPE html>
<html lang="id">
<head>
@include('partials.head')
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Admin') — {{ \App\Models\Setting::get('site_title') }}</title>
</head>
<body>
@php $is = fn ($p) => request()->routeIs($p) ? 'active' : ''; $u = auth()->user(); @endphp
<div class="admin">
  <aside class="side">
    <a class="brand" href="{{ route('admin.dashboard') }}"><span class="logo"><x-icon name="activity" size="18" /></span><span>{{ \App\Models\Setting::get('site_title') }}<small>Panel Admin</small></span></a>
    <nav>
      <div class="grp">Overview</div>
      <a class="{{ $is('admin.dashboard') }}" href="{{ route('admin.dashboard') }}"><span class="ib"><x-icon name="layout-dashboard" size="15" /></span>Dashboard</a>
      <div class="grp">Infrastruktur</div>
      <a class="{{ $is('admin.servers.*') }}" href="{{ route('admin.servers.index') }}"><span class="ib"><x-icon name="server" size="15" /></span>Server Ubuntu</a>
      <a class="{{ $is('admin.mikrotiks.*') }}" href="{{ route('admin.mikrotiks.index') }}"><span class="ib"><x-icon name="router" size="15" /></span>MikroTik Cabang</a>
      <div class="grp">Monitoring</div>
      <a class="{{ $is('admin.netmon*') }}" href="{{ route('admin.netmon') }}"><span class="ib"><x-icon name="activity" size="15" /></span>Net Monitor</a>
      <a class="{{ $is('admin.events') }}" href="{{ route('admin.events') }}"><span class="ib"><x-icon name="bell" size="15" /></span>Log Kejadian</a>
      <a href="{{ route('monitor') }}" target="_blank"><span class="ib"><x-icon name="monitor" size="15" /></span>Monitor Publik <x-icon name="external-link" size="12" /></a>
      <div class="grp">Sistem</div>
      <a class="{{ $is('admin.settings') }}" href="{{ route('admin.settings') }}"><span class="ib"><x-icon name="settings" size="15" /></span>Pengaturan</a>
      <a class="{{ $is('admin.account') }}" href="{{ route('admin.account') }}"><span class="ib"><x-icon name="users" size="15" /></span>Akun Admin</a>
    </nav>
    <div class="userbox">
      <span class="avatar">{{ strtoupper(substr($u->username, 0, 2)) }}</span>
      <div style="flex:1;min-width:0"><div class="nm">{{ $u->username }}</div><div class="rl">Administrator</div></div>
      <button class="iconbtn" data-theme-btn title="Ganti tema" style="width:auto;padding:0 8px;font-size:12px"></button>
      <form method="POST" action="{{ route('logout') }}">@csrf<button class="iconbtn" title="Keluar"><x-icon name="log-out" size="15" /></button></form>
    </div>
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
