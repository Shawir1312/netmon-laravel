@extends('layouts.admin')
@section('title', $m->name)
@section('content')
@php $d = $m->last_data ?? []; @endphp
<div class="pagehead">
  <div>
    <div class="eyebrow">MikroTik · {{ $m->branch ?: 'tanpa cabang' }}</div>
    <h1 style="display:flex;align-items:center;gap:12px">{{ $m->name }} <span class="badge {{ $card['status'] }}" id="st">{{ $card['status'] }}</span></h1>
    <div class="lead"><span class="mono">{{ $m->host }}:{{ $m->port }}{{ $m->use_tls ? ' (SSL)' : '' }}</span> · polling terakhir {{ $m->last_poll?->diffForHumans() ?? 'belum pernah' }}</div>
    <div class="uline"></div>
  </div>
  <div class="spacer"></div>
  <div class="seg" id="range"><button data-h="1">1 jam</button><button data-h="6" class="on">6 jam</button><button data-h="24">24 jam</button><button data-h="48">48 jam</button><button data-h="168">7 hari</button></div>
  <a class="btn" href="{{ route('admin.netmon', ['id' => $m->id]) }}"><x-icon name="activity" size="14" />Net Monitor</a>
  <form class="inline" method="POST" action="{{ route('admin.mikrotiks.poll', $m) }}">@csrf<button class="btn"><x-icon name="refresh-cw" size="14" />Poll</button></form>
  <a class="btn" href="{{ route('admin.mikrotiks.edit', $m) }}"><x-icon name="pencil" size="14" />Edit</a>
</div>
@if ($m->last_error)<div class="alert err">Gagal terhubung ({{ $m->last_poll?->diffForHumans() }}): {{ $m->last_error }}</div>@endif
<div id="issues"></div>

<div class="g3">
  <div class="panel">
    <div class="ph"><x-icon name="router" /><span class="t">Router Info</span></div>
    <table class="info"><tbody>
      <tr><td>Identity</td><td>{{ $d['identity'] ?? '-' }}</td></tr>
      <tr><td>Board</td><td>{{ $d['board'] ?? '-' }} <span class="muted">{{ $d['arch'] ?? '' }}</span></td></tr>
      <tr><td>RouterOS</td><td>{{ $d['version'] ?? '-' }}</td></tr>
      <tr><td>CPU</td><td>{{ $d['cpu_count'] ?? '-' }} core @ {{ $d['cpu_freq'] ?? '-' }} MHz</td></tr>
      <tr><td>Uptime</td><td id="i-up">-</td></tr>
      <tr><td>Storage</td><td id="i-hdd">-</td></tr>
      <tr><td>Suhu / Tegangan</td><td>{{ isset($d['temperature']) ? $d['temperature'].'°C' : '-' }} / {{ isset($d['voltage']) ? $d['voltage'].' V' : '-' }}</td></tr>
      <tr><td>PPP / Hotspot / DHCP</td><td>{{ $d['ppp_active'] ?? '-' }} / {{ $d['hotspot_active'] ?? '-' }} / {{ $d['dhcp_leases'] ?? '-' }}</td></tr>
    </tbody></table>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="cpu" /><span class="t">CPU Load</span><span class="r" id="lat"></span></div>
    <div class="gauge"><canvas id="g-cpu"></canvas><div class="gv" id="gv-cpu"></div></div>
    <div class="gauge-sub">{{ $d['cpu_count'] ?? '-' }} core · {{ $d['cpu_freq'] ?? '-' }} MHz</div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="memory-stick" /><span class="t">Memory</span></div>
    <div class="gauge"><canvas id="g-mem"></canvas><div class="gv" id="gv-mem"></div></div>
    <div class="gauge-sub" id="gs-mem">-</div>
  </div>
</div>

<div class="g3">
  <div class="panel">
    <div class="ph"><x-icon name="activity" /><span class="t">CPU &amp; RAM</span><span class="r" id="v-cpu">-</span></div>
    <div class="chartbox"><canvas id="ch-cpu"></canvas></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="globe" /><span class="t">WAN {{ $d['wan']['name'] ?? '' }}</span><span class="r" id="v-wan">-</span></div>
    <div class="chartbox"><canvas id="ch-net"></canvas></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="zap" /><span class="t">Latency API</span><span class="r" id="v-lat">-</span></div>
    <div class="chartbox"><canvas id="ch-lat"></canvas></div>
  </div>
</div>

<div class="panel">
  <div class="ph"><x-icon name="cable" /><span class="t">Interface</span><span class="r"><a href="{{ route('admin.netmon', ['id' => $m->id]) }}">grafik per interface →</a></span></div>
  <div class="table-wrap"><table class="dense"><thead><tr><th></th><th>Nama</th><th>Tipe</th><th>Komentar</th><th class="num">⬇ RX</th><th class="num">⬆ TX</th></tr></thead><tbody id="ifs"></tbody></table></div>
</div>
@endsection
@push('scripts')
<script>
const histUrl = @json(route('admin.mikrotiks.history', $m, false));
let hours = 6;
async function load() {
  const r = await (await fetch(histUrl + '?hours=' + hours, { headers: { Accept: 'application/json' } })).json();
  const c = r.card, d = r.data || {};
  const st = document.getElementById('st'); st.className = 'badge ' + c.status; st.textContent = NM.STATUS[c.status];
  document.getElementById('i-up').textContent = NM.uptime(c.uptime);
  document.getElementById('i-hdd').textContent = d.hdd_total ? NM.bytes(d.hdd_total - d.hdd_free) + ' / ' + NM.bytes(d.hdd_total) : '-';
  document.getElementById('issues').innerHTML = c.issues.filter((i) => i.key !== 'pending' && i.key !== 'offline').map((i) => `<div class="alert warn">${NM.esc(i.msg)}</div>`).join('');
  NM.gauge(document.getElementById('g-cpu'), c.cpu, 'var(--cpu)');
  document.getElementById('gv-cpu').innerHTML = `<div><b>${c.cpu ?? '–'}%</b><span>Load</span></div>`;
  NM.gauge(document.getElementById('g-mem'), c.mem, 'var(--mem)');
  document.getElementById('gv-mem').innerHTML = `<div><b>${c.mem ?? '–'}%</b><span>Used</span></div>`;
  document.getElementById('gs-mem').textContent = d.mem_total ? `${NM.bytes(d.mem_total - d.mem_free)} / ${NM.bytes(d.mem_total)}` : '-';
  document.getElementById('lat').textContent = c.latency != null ? c.latency + ' ms' : '';
  document.getElementById('v-cpu').textContent = c.cpu != null ? c.cpu + '%' : '-';
  document.getElementById('v-wan').innerHTML = c.wan ? `<span class="d">↓${NM.bps(c.wan.rx_bps)}</span> <span class="u">↑${NM.bps(c.wan.tx_bps)}</span>` : '-';
  document.getElementById('v-lat').textContent = c.latency != null ? c.latency + ' ms' : '-';
  document.getElementById('ifs').innerHTML = (d.interfaces || []).map((i) => `<tr><td><span class="dot ${i.running ? 'up' : 'down'}"></span></td><td class="mono">${NM.esc(i.name)}</td><td class="muted">${NM.esc(i.type)}</td><td class="muted small">${NM.esc(i.comment)}</td><td class="num" style="color:var(--rx)">${NM.bps(i.rx_bps)}</td><td class="num" style="color:var(--tx)">${NM.bps(i.tx_bps)}</td></tr>`).join('') || '<tr><td colspan="6" class="muted">-</td></tr>';
  const s = r.series, ts = s.map((x) => x[0]);
  NM.area(document.getElementById('ch-cpu'), ts, [{ label: 'CPU', color: 'var(--cpu)', data: s.map((x) => x[1]) }, { label: 'RAM', color: 'var(--mem)', data: s.map((x) => x[2]), fill: false }], { max: 100, fmt: (v) => Math.round(v) + '%' });
  NM.area(document.getElementById('ch-net'), ts, [{ label: 'RX', color: 'var(--rx)', data: s.map((x) => x[3]) }, { label: 'TX', color: 'var(--tx)', data: s.map((x) => x[4]) }], { fmt: NM.bps });
  NM.area(document.getElementById('ch-lat'), ts, [{ label: 'Latency', color: 'var(--lat)', data: s.map((x) => x[7]) }], { fmt: (v) => Math.round(v) + ' ms' });
}
document.querySelectorAll('#range button').forEach((b) => b.onclick = () => { document.querySelectorAll('#range button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); hours = +b.dataset.h; load(); });
load(); setInterval(load, 30000);
</script>
@endpush
