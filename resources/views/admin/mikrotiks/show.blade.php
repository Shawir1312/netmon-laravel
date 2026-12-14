@extends('layouts.admin')
@section('title', $m->name)
@section('content')
@php $d = $m->last_data ?? []; @endphp
<div class="pagehead">
  <h1>{{ $m->name }}</h1>
  <span class="badge {{ $card['status'] }}" id="st">{{ $card['status'] }}</span>
  <span class="muted">{{ $m->branch }}</span>
  <div class="spacer"></div>
  <form class="inline" method="POST" action="{{ route('admin.mikrotiks.poll', $m) }}">@csrf<button class="btn sm">🔄 Poll sekarang</button></form>
  <a class="btn sm" href="{{ route('admin.mikrotiks.edit', $m) }}">✏️ Edit</a>
</div>
@if ($m->last_error)<div class="alert err">Gagal terhubung ({{ $m->last_poll?->diffForHumans() }}): {{ $m->last_error }}</div>@endif

<div class="cols">
  <div class="panel">
    <h2>Informasi Router</h2>
    <table><tbody>
      <tr><td class="muted">Identity</td><td>{{ $d['identity'] ?? '-' }}</td></tr>
      <tr><td class="muted">Board</td><td>{{ $d['board'] ?? '-' }} ({{ $d['arch'] ?? '' }})</td></tr>
      <tr><td class="muted">RouterOS</td><td>{{ $d['version'] ?? '-' }}</td></tr>
      <tr><td class="muted">Alamat API</td><td class="mono">{{ $m->host }}:{{ $m->port }}{{ $m->use_tls ? ' (SSL)' : '' }}</td></tr>
      <tr><td class="muted">CPU</td><td>{{ $d['cpu_count'] ?? '-' }} core @ {{ $d['cpu_freq'] ?? '-' }} MHz</td></tr>
      <tr><td class="muted">Uptime</td><td id="i-up">-</td></tr>
      <tr><td class="muted">Storage</td><td id="i-hdd">-</td></tr>
      <tr><td class="muted">Suhu / Tegangan</td><td>{{ isset($d['temperature']) ? $d['temperature'].'°C' : '-' }} / {{ isset($d['voltage']) ? $d['voltage'].' V' : '-' }}</td></tr>
      <tr><td class="muted">PPP aktif / Hotspot / DHCP lease</td><td>{{ $d['ppp_active'] ?? '-' }} / {{ $d['hotspot_active'] ?? '-' }} / {{ $d['dhcp_leases'] ?? '-' }}</td></tr>
      <tr><td class="muted">Polling terakhir</td><td>{{ $m->last_poll?->diffForHumans() ?? 'belum pernah' }} (respon API {{ $d['latency'] ?? '-' }} ms)</td></tr>
    </tbody></table>
  </div>
  <div class="panel">
    <h2>Kesehatan</h2>
    <div class="meters" id="meters"></div>
    <div id="issues"></div>
  </div>
</div>

<div class="panel">
  <div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Grafik</h2><div class="spacer"></div>
    <div class="seg" id="range"><button data-h="1">1 jam</button><button data-h="6" class="on">6 jam</button><button data-h="24">24 jam</button><button data-h="48">48 jam</button><button data-h="168">7 hari</button></div></div>
  <div class="cols">
    <div><h3>CPU &amp; RAM (%)</h3><div id="ch-cpu"></div></div>
    <div><h3>Trafik WAN ({{ $d['wan']['name'] ?? '-' }})</h3><div id="ch-net"></div></div>
  </div>
</div>

<div class="panel table-wrap">
  <h2>Interface</h2>
  <table><thead><tr><th></th><th>Nama</th><th>Tipe</th><th>Komentar</th><th>RX</th><th>TX</th></tr></thead><tbody id="ifs"></tbody></table>
</div>
@endsection
@push('scripts')
<script>
const histUrl = @json(route('admin.mikrotiks.history', $m));
let hours = 6;
async function load() {
  const r = await (await fetch(histUrl + '?hours=' + hours, { headers: { Accept: 'application/json' } })).json();
  const c = r.card, d = r.data || {};
  const st = document.getElementById('st'); st.className = 'badge ' + c.status; st.textContent = NM.STATUS[c.status];
  document.getElementById('i-up').textContent = NM.uptime(c.uptime);
  document.getElementById('i-hdd').textContent = d.hdd_total ? NM.bytes(d.hdd_total - d.hdd_free) + ' / ' + NM.bytes(d.hdd_total) : '-';
  document.getElementById('meters').innerHTML = NM.meter('CPU', c.cpu) + NM.meter('RAM', c.mem, c.mem != null ? c.mem + '% · ' + NM.bytes(d.mem_total - d.mem_free) + ' / ' + NM.bytes(d.mem_total) : '-')
    + (c.wan ? `<div class="kv" style="margin-top:6px"><span>WAN <b>${NM.esc(c.wan.name)}</b> <span class="dot ${c.wan.running ? 'up' : 'down'}"></span></span><span>↓ <b>${NM.bps(c.wan.rx_bps)}</b></span><span>↑ <b>${NM.bps(c.wan.tx_bps)}</b></span></div>` : '');
  document.getElementById('issues').innerHTML = c.issues.map((i) => `<div class="issues">⚠ ${NM.esc(i.msg)}</div>`).join('');
  document.getElementById('ifs').innerHTML = (d.interfaces || []).map((i) => `<tr><td><span class="dot ${i.running ? 'up' : 'down'}"></span></td><td class="mono">${NM.esc(i.name)}</td><td class="muted">${NM.esc(i.type)}</td><td class="muted small">${NM.esc(i.comment)}</td><td>${NM.bps(i.rx_bps)}</td><td>${NM.bps(i.tx_bps)}</td></tr>`).join('') || '<tr><td colspan="6" class="muted">-</td></tr>';
  const s = r.series, ts = s.map((x) => x[0]);
  NM.lineChart(document.getElementById('ch-cpu'), ts, [{ name: 'CPU', color: 'var(--accent)', values: s.map((x) => x[1]) }, { name: 'RAM', color: 'var(--ok)', values: s.map((x) => x[2]) }], { max: 100, fmt: (v) => Math.round(v) + '%' });
  NM.lineChart(document.getElementById('ch-net'), ts, [{ name: 'RX (download)', color: 'var(--rx)', values: s.map((x) => x[3]) }, { name: 'TX (upload)', color: 'var(--tx)', values: s.map((x) => x[4]) }], { fmt: NM.bps });
}
document.querySelectorAll('#range button').forEach((b) => b.onclick = () => { document.querySelectorAll('#range button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); hours = +b.dataset.h; load(); });
load(); setInterval(load, 30000);
</script>
@endpush
