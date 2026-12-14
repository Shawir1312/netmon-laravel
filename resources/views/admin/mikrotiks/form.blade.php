@extends('layouts.admin')
@section('title', $mikrotik->exists ? 'Edit MikroTik' : 'Tambah MikroTik')
@section('content')
<div class="pagehead"><h1>{{ $mikrotik->exists ? 'Edit MikroTik: '.$mikrotik->name : 'Tambah MikroTik Cabang' }}</h1></div>
<form class="panel" id="f" method="POST" action="{{ $mikrotik->exists ? route('admin.mikrotiks.update', $mikrotik) : route('admin.mikrotiks.store') }}" style="max-width:760px">
  @csrf @if ($mikrotik->exists) @method('PUT') <input type="hidden" name="id" value="{{ $mikrotik->id }}"> @endif
  <div class="row">
    <div class="field"><label>Nama router *</label><input type="text" name="name" value="{{ old('name', $mikrotik->name) }}" required placeholder="mis. RB Cabang Bandung"></div>
    <div class="field"><label>Cabang</label><input type="text" name="branch" value="{{ old('branch', $mikrotik->branch) }}" placeholder="mis. Bandung"></div>
  </div>
  <div class="row">
    <div class="field" style="grid-column:span 2"><label>IP / Hostname *</label><input type="text" name="host" value="{{ old('host', $mikrotik->host) }}" required placeholder="mis. 10.10.10.2 atau cabang1.ddns.net"></div>
    <div class="field"><label>Port API</label><input type="number" name="port" value="{{ old('port', $mikrotik->port) }}" placeholder="8728"></div>
  </div>
  <label class="check"><input type="checkbox" name="use_tls" value="1" @checked(old('use_tls', $mikrotik->use_tls))> Gunakan API-SSL (port 8729)</label>
  <div class="row">
    <div class="field"><label>Username *</label><input type="text" name="username" value="{{ old('username', $mikrotik->username) }}" required autocomplete="off"></div>
    <div class="field"><label>Password {{ $mikrotik->exists ? '' : '*' }}</label><input type="password" name="password" autocomplete="new-password" placeholder="{{ $mikrotik->exists ? 'kosongkan jika tidak diubah' : '' }}" {{ $mikrotik->exists ? '' : 'required' }}></div>
  </div>
  <div class="field"><label>Interface WAN</label>
    <input type="text" name="wan_interface" id="wan" list="iflist" value="{{ old('wan_interface', $mikrotik->wan_interface) }}" placeholder="mis. ether1 / pppoe-out1 (kosong = ether1)">
    <datalist id="iflist">@foreach ($mikrotik->last_data['interfaces'] ?? [] as $if)<option value="{{ $if['name'] }}">@endforeach</datalist>
    <div class="hint">Trafik & status link interface ini ditampilkan di kartu monitor. Jika down → peringatan.</div></div>
  <div class="field"><label>Interface untuk Net Monitor (grafik per interface)</label>
    <input type="text" name="monitored_interfaces" value="{{ old('monitored_interfaces', $mikrotik->monitored_interfaces) }}" placeholder="mis. ether1, pppoe-out1, vlan10 (kosong = semua interface yang running)">
    <div class="hint">Riwayat trafik interface ini disimpan & ditampilkan di menu Net Monitor. Pisahkan dengan koma.</div></div>
  <label class="check"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $mikrotik->is_public))> Tampilkan di halaman Monitor Publik (IP tidak ditampilkan)</label>
  <label class="check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $mikrotik->enabled))> Aktif dipolling</label>
  <div id="test-res"></div>
  <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
    <button class="btn primary">Simpan</button>
    <button class="btn" type="button" id="test">🔌 Tes Koneksi</button>
    <a class="btn" href="{{ $mikrotik->exists ? route('admin.mikrotiks.show', $mikrotik) : route('admin.mikrotiks.index') }}">Batal</a>
  </div>
</form>
@if ($mikrotik->exists)
<form method="POST" action="{{ route('admin.mikrotiks.destroy', $mikrotik) }}" onsubmit="return confirm('Hapus MikroTik ini beserta riwayatnya?')">
  @csrf @method('DELETE') <button class="btn danger">Hapus MikroTik</button>
</form>
@endif
@endsection
@push('scripts')
<script>
document.getElementById('test').onclick = async (ev) => {
  const btn = ev.target, out = document.getElementById('test-res'), fd = new FormData(document.getElementById('f'));
  fd.delete('_method');
  btn.disabled = true; btn.textContent = '⏳ Menghubungi…';
  try {
    const r = await fetch(@json(route('admin.mikrotiks.test')), { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
    const j = await r.json();
    if (j.ok) {
      out.innerHTML = `<div class="alert ok">✔ Terhubung ke <b>${NM.esc(j.identity)}</b> — ${NM.esc(j.board)} RouterOS ${NM.esc(j.version)}<br><span class="small">Interface: ${j.interfaces.map(NM.esc).join(', ')}</span></div>`;
      document.getElementById('iflist').innerHTML = j.interfaces.map((i) => `<option value="${NM.esc(i)}">`).join('');
    } else out.innerHTML = `<div class="alert err">✖ ${NM.esc(j.error || j.message || 'Gagal')}</div>`;
  } catch (e) { out.innerHTML = `<div class="alert err">✖ ${NM.esc(e.message)}</div>`; }
  btn.disabled = false; btn.textContent = '🔌 Tes Koneksi';
};
document.querySelector('[name=use_tls]').onchange = (e) => { const p = document.querySelector('[name=port]'); if (!p.value || p.value == 8728 || p.value == 8729) p.value = e.target.checked ? 8729 : 8728; };
</script>
@endpush
