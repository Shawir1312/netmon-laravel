@extends('layouts.admin')
@section('title', 'Akun Admin')
@section('content')
<div class="pagehead"><h1>Akun Admin</h1></div>
<div class="cols" style="max-width:1000px">
  <form class="panel" method="POST" action="{{ route('admin.account.update') }}">
    @csrf @method('PUT')
    <h2>Akun saya</h2>
    <div class="field"><label>Username</label><input type="text" name="username" value="{{ old('username', $user->username) }}" required></div>
    <div class="field"><label>Password baru</label><input type="password" name="password" autocomplete="new-password" placeholder="kosongkan jika tidak diubah"></div>
    <div class="field"><label>Ulangi password baru</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
    <div class="field"><label>Password saat ini *</label><input type="password" name="current_password" required></div>
    <button class="btn primary">Simpan</button>
  </form>
  <div class="panel">
    <h2>Daftar admin</h2>
    <table><tbody>
      @foreach ($users as $u)
        <tr><td><b>{{ $u->username }}</b> @if ($u->id === $user->id)<span class="tag">Anda</span>@endif</td>
          <td style="text-align:right">@if ($u->id !== $user->id)
            <form class="inline" method="POST" action="{{ route('admin.account.users.destroy', $u) }}" onsubmit="return confirm('Hapus admin {{ $u->username }}?')">@csrf @method('DELETE')<button class="btn sm danger">Hapus</button></form>
          @endif</td></tr>
      @endforeach
    </tbody></table>
    <form method="POST" action="{{ route('admin.account.users.store') }}" style="margin-top:16px">
      @csrf
      <h3>Tambah admin</h3>
      <div class="row">
        <div class="field"><label>Username</label><input type="text" name="new_username" required></div>
        <div class="field"><label>Password</label><input type="password" name="new_password" required autocomplete="new-password"></div>
      </div>
      <button class="btn">+ Tambah</button>
    </form>
  </div>
</div>
@endsection
