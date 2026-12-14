<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login Admin — {{ \App\Models\Setting::get('site_title') }}</title>
<link rel="stylesheet" href="{{ asset('assets/netmon.css') }}">
</head>
<body>
<div class="login">
  <form class="panel" method="POST" action="{{ route('login.post') }}">
    @csrf
    <div class="brand" style="margin-bottom:6px"><span class="logo">📡</span>{{ \App\Models\Setting::get('site_title') }}</div>
    <p class="muted" style="margin-top:0">Masuk ke panel admin</p>
    @error('username')<div class="alert err">{{ $message }}</div>@enderror
    <div class="field"><label>Username</label><input type="text" name="username" value="{{ old('username') }}" autofocus required></div>
    <div class="field"><label>Password</label><input type="password" name="password" required></div>
    <label class="check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <button class="btn primary" style="width:100%;justify-content:center">Masuk</button>
    <p class="small" style="text-align:center;margin-bottom:0"><a href="{{ route('monitor') }}">← Lihat monitor publik</a></p>
  </form>
</div>
</body>
</html>
