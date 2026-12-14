<!DOCTYPE html>
<html lang="id">
<head>
@include('partials.head')
<title>Login Admin — {{ \App\Models\Setting::get('site_title') }}</title>
</head>
<body>
<div class="login">
  <form class="panel" method="POST" action="{{ route('login.post') }}">
    @csrf
    <div class="brand" style="margin-bottom:6px"><span class="logo"><x-icon name="activity" size="18" /></span>{{ \App\Models\Setting::get('site_title') }}</div>
    <p class="muted" style="margin-top:0">Masuk ke panel admin</p>
    @error('username')<div class="alert err">{{ $message }}</div>@enderror
    <div class="field"><label>Username</label><input type="text" name="username" value="{{ old('username') }}" autofocus required></div>
    <div class="field"><label>Password</label><input type="password" name="password" required></div>
    <label class="check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <button class="btn primary" style="width:100%;justify-content:center">Masuk</button>
    <p class="small" style="text-align:center;margin-bottom:0;display:flex;gap:10px;justify-content:center;align-items:center"><a href="{{ route('monitor') }}">← Monitor publik</a><button class="theme-btn" data-theme-btn></button></p>
  </form>
</div>
</body>
</html>
