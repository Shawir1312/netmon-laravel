@extends('layouts.admin')
@section('title', 'Pengaturan')
@section('content')
<div class="pagehead"><h1>Pengaturan</h1></div>
<form method="POST" action="{{ route('admin.settings.update') }}" id="f" style="max-width:900px">
  @csrf @method('PUT')
  <div class="panel">
    <h2>Umum</h2>
    <div class="row">
      <div class="field"><label>Judul situs</label><input type="text" name="site_title" value="{{ old('site_title', $s['site_title']) }}"></div>
      <div class="field"><label>Refresh monitor publik (detik)</label><input type="number" name="public_refresh" value="{{ old('public_refresh', $s['public_refresh']) }}"></div>
    </div>
    <label class="check"><input type="checkbox" name="public_show_events" value="1" @checked($s['public_show_events'])> Tampilkan log kejadian di monitor publik</label>
  </div>
  <div class="panel">
    <h2>Polling &amp; Agent</h2>
    <div class="row">
      <div class="field"><label>Interval polling MikroTik (detik)</label><input type="number" name="poll_interval" value="{{ old('poll_interval', $s['poll_interval']) }}"></div>
      <div class="field"><label>Interval laporan agent server (detik)</label><input type="number" name="agent_interval" value="{{ old('agent_interval', $s['agent_interval']) }}"></div>
      <div class="field"><label>Dianggap offline setelah (detik)</label><input type="number" name="offline_after" value="{{ old('offline_after', $s['offline_after']) }}"></div>
      <div class="field"><label>Simpan riwayat grafik (jam)</label><input type="number" name="history_hours" value="{{ old('history_hours', $s['history_hours']) }}"></div>
    </div>
  </div>
  <div class="panel">
    <h2>Ambang Batas Peringatan</h2>
    <div class="row">
      <div class="field"><label>CPU (%)</label><input type="number" name="warn_cpu" value="{{ old('warn_cpu', $s['warn_cpu']) }}"></div>
      <div class="field"><label>RAM (%)</label><input type="number" name="warn_mem" value="{{ old('warn_mem', $s['warn_mem']) }}"></div>
      <div class="field"><label>Disk (%)</label><input type="number" name="warn_disk" value="{{ old('warn_disk', $s['warn_disk']) }}"></div>
      <div class="field"><label>Suhu (°C)</label><input type="number" name="warn_temp" value="{{ old('warn_temp', $s['warn_temp']) }}"></div>
    </div>
  </div>
  <div class="panel">
    <h2>Cek Internet (Ping)</h2>
    <p class="muted small">Setiap MikroTik dan server lokal melakukan ping sendiri ke alamat ini (bukan dari VPS dashboard), sehingga terlihat kualitas internet masing-masing cabang. MikroTik butuh policy <b>test</b> pada user API.</p>
    <div class="row">
      <div class="field"><label>Alamat ping</label><input type="text" name="ping_target" value="{{ old('ping_target', $s['ping_target']) }}" placeholder="8.8.8.8 atau google.com"></div>
      <div class="field"><label>Peringatan jika ping di atas (ms)</label><input type="number" name="warn_ping" value="{{ old('warn_ping', $s['warn_ping']) }}"></div>
      <div class="field"><label>Peringatan jika packet loss (%)</label><input type="number" name="warn_loss" value="{{ old('warn_loss', $s['warn_loss']) }}"></div>
    </div>
  </div>
  <div class="panel">
    <h2>Notifikasi Telegram</h2>
    <p class="muted small">Buat bot lewat <b>@BotFather</b>, lalu kirim pesan ke bot / tambahkan ke grup. Chat ID bisa dilihat lewat <b>@userinfobot</b> (grup diawali tanda minus).</p>
    <div class="row">
      <div class="field"><label>Bot token</label><input type="text" name="telegram_token" value="{{ old('telegram_token', $s['telegram_token']) }}" placeholder="123456:ABC-DEF..." autocomplete="off"></div>
      <div class="field"><label>Chat ID</label><input type="text" name="telegram_chat" value="{{ old('telegram_chat', $s['telegram_chat']) }}" placeholder="-100123456789"></div>
    </div>
    <button class="btn" type="button" id="tg">📨 Kirim pesan tes</button> <span id="tg-res" class="small"></span>
  </div>
  <button class="btn primary">Simpan Pengaturan</button>
</form>
@endsection
@push('scripts')
<script>
document.getElementById('tg').onclick = async () => {
  const out = document.getElementById('tg-res'); out.textContent = 'Mengirim…';
  const fd = new FormData(document.getElementById('f')); fd.delete('_method');
  const j = await (await fetch(@json(route('admin.settings.telegram')), { method: 'POST', body: fd, headers: { Accept: 'application/json' } })).json();
  out.innerHTML = j.ok ? '<span style="color:var(--ok)">✔ Terkirim</span>' : '<span style="color:var(--bad)">✖ ' + NM.esc(j.error) + '</span>';
};
</script>
@endpush
