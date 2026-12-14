@extends('layouts.admin')
@section('title', $server->exists ? 'Edit Server' : 'Tambah Server')
@section('content')
<div class="pagehead"><h1>{{ $server->exists ? 'Edit Server: '.$server->name : 'Tambah Server Ubuntu' }}</h1></div>
<form class="panel" method="POST" action="{{ $server->exists ? route('admin.servers.update', $server) : route('admin.servers.store') }}" style="max-width:760px">
  @csrf @if ($server->exists) @method('PUT') @endif
  <div class="row">
    <div class="field"><label>Nama server *</label><input type="text" name="name" value="{{ old('name', $server->name) }}" required placeholder="mis. Server Kantor Pusat"></div>
    <div class="field"><label>Jenis *</label>
      <select name="type">
        <option value="local" @selected(old('type', $server->type) === 'local')>Server Lokal</option>
        <option value="vps" @selected(old('type', $server->type) === 'vps')>VPS / Cloud</option>
      </select></div>
  </div>
  <div class="row">
    <div class="field"><label>Lokasi / Keterangan</label><input type="text" name="location" value="{{ old('location', $server->location) }}" placeholder="mis. Jakarta, IDCloudHost"></div>
    <div class="field"><label>IP / Hostname (info saja)</label><input type="text" name="host" value="{{ old('host', $server->host) }}" placeholder="mis. 103.x.x.x"></div>
  </div>
  <div class="field"><label>Service yang dipantau (systemd)</label>
    <input type="text" name="services" value="{{ old('services', $server->services) }}" placeholder="nginx, mysql, php8.3-fpm, docker">
    <div class="hint">Pisahkan dengan koma. Jika service tidak <i>active</i>, status menjadi Peringatan & notifikasi dikirim.</div></div>
  <label class="check"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $server->is_public))> Tampilkan di halaman Monitor Publik (IP tidak ditampilkan)</label>
  <label class="check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $server->enabled))> Aktif dipantau</label>
  <div style="display:flex;gap:8px;margin-top:16px">
    <button class="btn primary">Simpan</button>
    <a class="btn" href="{{ $server->exists ? route('admin.servers.show', $server) : route('admin.servers.index') }}">Batal</a>
  </div>
</form>
@if ($server->exists)
<form method="POST" action="{{ route('admin.servers.destroy', $server) }}" onsubmit="return confirm('Hapus server ini beserta riwayatnya?')" style="max-width:760px">
  @csrf @method('DELETE')
  <button class="btn danger">Hapus server</button>
</form>
@endif
@endsection
