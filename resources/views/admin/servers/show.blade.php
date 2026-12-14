@extends('layouts.admin')
@section('title', $server->name)
@section('content')
@php $d = $server->last_data ?? []; @endphp
<div class="pagehead">
  <h1>{{ $server->name }}</h1>
  <span class="badge {{ $card['status'] }}" id="st">{{ $card['status'] }}</span>
  <span class="tag">{{ $server->type === 'vps' ? 'VPS' : 'Lokal' }}</span>
  <span class="muted">{{ $server->location }}</span>
  <div class="spacer"></div>
  <a class="btn sm" href="{{ route('admin.servers.edit', $server) }}">✏️ Edit</a>
</div>

@if (! $server->last_seen)
<div class="panel" style="border-color:var(--accent)">
  <h2>🚀 Pasang agent di server ini</h2>
  <p class="muted">Login SSH ke server Ubuntu tersebut lalu jalankan:</p>
@else
<details class="panel"><summary style="cursor:pointer;font-weight:600">🔧 Perintah instalasi agent &amp; token</summary>
  <p class="muted">Jalankan di server Ubuntu (lokal/VPS) untuk memasang / memperbarui agent:</p>
@endif
  <pre class="code mono" id="cmd">{{ $installCmd }}</pre>
  <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
    <button class="btn sm" onclick="navigator.clipboard.writeText(document.getElementById('cmd').textContent);this.textContent='✔ Disalin'">📋 Salin perintah</button>
    <form class="inline" method="POST" action="{{ route('admin.servers.token', $server) }}" onsubmit="return confirm('Token lama tidak berlaku lagi. Lanjutkan?')">@csrf<button class="btn sm danger">Buat token baru</button></form>
  </div>
  <p class="muted small">Syarat: server bisa mengakses <span class="mono">{{ url('/') }}</span>. Agent hanya butuh python3 (sudah ada di Ubuntu). Uninstall: <span class="mono">sudo systemctl disable --now netmon-agent</span></p>
@if (! $server->last_seen)</div>@else</details>@endif

<div class="cols">
  <div class="panel">
    <h2>Informasi Sistem</h2>
    <table><tbody>
      <tr><td class="muted">Hostname</td><td>{{ $d['hostname'] ?? '-' }}</td></tr>
      <tr><td class="muted">OS</td><td>{{ $d['os'] ?? '-' }}</td></tr>
      <tr><td class="muted">Kernel</td><td>{{ $d['kernel'] ?? '-' }}</td></tr>
      <tr><td class="muted">CPU</td><td>{{ $d['cpu_model'] ?? '-' }} ({{ $d['cores'] ?? '?' }} core)</td></tr>
      <tr><td class="muted">IP pelapor</td><td class="mono">{{ $d['ip'] ?? '-' }}</td></tr>
      <tr><td class="muted">Uptime</td><td id="i-up">-</td></tr>
      <tr><td class="muted">Load average</td><td>{{ isset($d['load']) ? implode(' / ', $d['load']) : '-' }}</td></tr>
      <tr><td class="muted">Proses / Koneksi TCP</td><td>{{ $d['procs'] ?? '-' }} / {{ $d['tcp_conn'] ?? '-' }}</td></tr>
      <tr><td class="muted">Swap</td><td id="i-swap">-</td></tr>
      <tr><td class="muted">Agent</td><td>v{{ $d['agent_version'] ?? '-' }} · laporan {{ $server->last_seen?->diffForHumans() ?? 'belum pernah' }}</td></tr>
      @if (! empty($d['reboot_required']))<tr><td class="muted">Catatan</td><td style="color:var(--warn)">Perlu reboot (ada update kernel)</td></tr>@endif
    </tbody></table>
  </div>
  <div class="panel">
    <h2>Kesehatan</h2>
    <div class="meters" id="meters"></div>
    <div id="issues"></div>
    <h3 style="margin-top:16px">Disk</h3>
    <table><thead><tr><th>Mount</th><th>FS</th><th>Terpakai</th><th>Total</th><th>%</th></tr></thead><tbody>
      @forelse ($d['disks'] ?? [] as $disk)
        @php $p = \App\Services\Health::pct($disk['used'], $disk['total']); @endphp
        <tr><td class="mono">{{ $disk['mount'] }}</td><td>{{ $disk['fs'] ?? '' }}</td><td class="b" data-b="{{ $disk['used'] }}"></td><td class="b" data-b="{{ $disk['total'] }}"></td>
          <td style="color:{{ $p >= \App\Models\Setting::num('warn_disk') ? 'var(--bad)' : 'inherit' }}">{{ $p }}%</td></tr>
      @empty <tr><td colspan="5" class="muted">-</td></tr> @endforelse
    </tbody></table>
    @if (! empty($d['services']))
      <h3 style="margin-top:16px">Service</h3>
      <div class="svc">@foreach ($d['services'] as $sv)<span class="{{ $sv['state'] === 'active' ? '' : 'down' }}">{{ $sv['name'] }}: {{ $sv['state'] }}</span>@endforeach</div>
    @endif
  </div>
</div>

<div class="panel">
  <div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Grafik</h2><div class="spacer"></div>
    <div class="seg" id="range"><button data-h="1">1 jam</button><button data-h="6" class="on">6 jam</button><button data-h="24">24 jam</button><button data-h="48">48 jam</button><button data-h="168">7 hari</button></div></div>
  <div class="cols">
    <div><h3>CPU &amp; RAM (%)</h3><div id="ch-cpu"></div></div>
    <div><h3>Trafik Jaringan</h3><div id="ch-net"></div></div>
  </div>
</div>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.b').forEach((e) => e.textContent = NM.bytes(e.dataset.b));
const histUrl = @json(route('admin.servers.history', $server));
let hours = 6;
async function load() {
  const r = await (await fetch(histUrl + '?hours=' + hours, { headers: { Accept: 'application/json' } })).json();
  const c = r.card, d = r.data || {};
  const st = document.getElementById('st'); st.className = 'badge ' + c.status; st.textContent = NM.STATUS[c.status];
  document.getElementById('i-up').textContent = NM.uptime(c.uptime);
  document.getElementById('i-swap').textContent = d.swap_total ? NM.bytes(d.swap_used) + ' / ' + NM.bytes(d.swap_total) : '-';
  document.getElementById('meters').innerHTML = NM.meter('CPU', c.cpu) + NM.meter('RAM', c.mem, c.mem != null ? c.mem + '% · ' + NM.bytes(d.mem_used) + ' / ' + NM.bytes(d.mem_total) : '-') + NM.meter('Disk', c.disk)
    + `<div class="kv" style="margin-top:6px"><span>↓ RX <b>${NM.bps(c.rx)}</b></span><span>↑ TX <b>${NM.bps(c.tx)}</b></span>${c.temp != null ? `<span>🌡 <b>${c.temp}°C</b></span>` : ''}</div>`;
  document.getElementById('issues').innerHTML = c.issues.map((i) => `<div class="issues">⚠ ${NM.esc(i.msg)}</div>`).join('');
  const s = r.series, ts = s.map((x) => x[0]);
  NM.lineChart(document.getElementById('ch-cpu'), ts, [{ name: 'CPU', color: 'var(--accent)', values: s.map((x) => x[1]) }, { name: 'RAM', color: 'var(--ok)', values: s.map((x) => x[2]) }], { max: 100, fmt: (v) => Math.round(v) + '%' });
  NM.lineChart(document.getElementById('ch-net'), ts, [{ name: 'RX (download)', color: 'var(--rx)', values: s.map((x) => x[3]) }, { name: 'TX (upload)', color: 'var(--tx)', values: s.map((x) => x[4]) }], { fmt: NM.bps });
}
document.querySelectorAll('#range button').forEach((b) => b.onclick = () => { document.querySelectorAll('#range button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); hours = +b.dataset.h; load(); });
load(); setInterval(load, 30000);
</script>
@endpush
