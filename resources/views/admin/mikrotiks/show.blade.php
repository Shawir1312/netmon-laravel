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
      <tr><td>PPPoE online</td><td>{{ $d['ppp_active'] ?? '-' }}{{ isset($d['ppp_secrets']) ? ' / '.$d['ppp_secrets'].' user' : '' }}</td></tr>
      <tr><td>Hotspot aktif</td><td>{{ $d['hotspot_active'] ?? '-' }}{{ isset($d['hotspot_users']) ? ' / '.$d['hotspot_users'].' user' : '' }}</td></tr>
      <tr><td>Ping internet</td><td id="i-ping">-</td></tr>
      <tr><td>DHCP lease</td><td>{{ $d['dhcp_leases'] ?? '-' }}</td></tr>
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
    <div class="ph"><x-icon name="zap" /><span class="t">Ping dari router ke <span id="p-target">{{ \App\Models\Setting::get('ping_target') }}</span></span><span class="r" id="v-lat">-</span></div>
    <div class="chartbox"><canvas id="ch-lat"></canvas></div>
  </div>
</div>

<div class="panel" id="users">
  <div class="ph"><x-icon name="users" /><span class="t">User Pelanggan</span><span class="r small muted" id="u-ts"></span></div>
  <div class="ukpis" id="ukpis"></div>
  <div class="utools">
    <div class="seg" id="utab"><button data-t="ppp" class="on">PPPoE</button><button data-t="hs">Hotspot</button></div>
    <div class="seg" id="ufilter"><button data-f="all" class="on">Semua</button><button data-f="on">Online</button><button data-f="off">Offline</button></div>
    <input type="search" id="uq" placeholder="Cari user, IP, MAC, profile…">
    <span class="muted small" id="ucount"></span>
  </div>
  <div class="table-wrap utable"><table class="dense"><thead id="uhead"></thead><tbody id="ubody"></tbody></table></div>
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
  document.getElementById('lat').textContent = c.latency != null ? 'API ' + c.latency + ' ms' : '';
  const pg = c.ping;
  const pingInfo = !pg ? '-' : pg.error ? `<span style="color:var(--warn)">gagal: ${NM.esc(pg.error)} — tambahkan policy <b>test</b> ke group user API</span>`
    : pg.loss >= 100 ? `<span style="color:var(--bad)">PUTUS (100% loss)</span>` : `${pg.avg} ms <span class="muted">(min ${pg.min ?? '-'} / maks ${pg.max ?? '-'}, loss ${Math.round(pg.loss)}%)</span>`;
  document.getElementById('i-ping').innerHTML = pingInfo;
  if (pg && pg.target) document.getElementById('p-target').textContent = pg.target;
  document.getElementById('v-cpu').textContent = c.cpu != null ? c.cpu + '%' : '-';
  document.getElementById('v-wan').innerHTML = c.wan ? `<span class="d">↓${NM.bps(c.wan.rx_bps)}</span> <span class="u">↑${NM.bps(c.wan.tx_bps)}</span>` : '-';
  document.getElementById('v-lat').innerHTML = pg ? `<span class="${NM.pingCls(pg) === 'good' ? '' : ''}" style="color:var(--${NM.pingCls(pg) === 'bad' ? 'bad' : NM.pingCls(pg) === 'warn' ? 'warn' : 'lat'})">${NM.pingTxt(pg)}</span>` : '-';
  NM.patch(document.getElementById('ifs'), (d.interfaces || []).map((i) => `<tr><td><span class="dot ${i.running ? 'up' : 'down'}"></span></td><td class="mono">${NM.esc(i.name)}</td><td class="muted">${NM.esc(i.type)}</td><td class="muted small">${NM.esc(i.comment)}</td><td class="num" style="color:var(--rx)">${NM.bps(i.rx_bps)}</td><td class="num" style="color:var(--tx)">${NM.bps(i.tx_bps)}</td></tr>`).join('') || '<tr><td colspan="6" class="muted">-</td></tr>');
  sess = r.sessions || null; renderUsers(c, d);
  const s = r.series, ts = s.map((x) => x[0]);
  NM.area(document.getElementById('ch-cpu'), ts, [{ label: 'CPU', color: 'var(--cpu)', data: s.map((x) => x[1]) }, { label: 'RAM', color: 'var(--mem)', data: s.map((x) => x[2]), fill: false }], { max: 100, fmt: (v) => Math.round(v) + '%' });
  NM.area(document.getElementById('ch-net'), ts, [{ label: 'RX', color: 'var(--rx)', data: s.map((x) => x[3]) }, { label: 'TX', color: 'var(--tx)', data: s.map((x) => x[4]) }], { fmt: NM.bps });
  NM.area(document.getElementById('ch-lat'), ts, [{ label: 'Ping', color: 'var(--lat)', data: s.map((x) => x[7]) }], { fmt: (v) => Math.round(v) + ' ms' });
}
/* ---- Daftar user PPPoE & Hotspot ---- */
let sess = null, utab = 'ppp', ufilter = 'all', usort = null, lastC = null, lastD = null;
const UCOLS = {
  ppp: [['', null], ['Username', 'name'], ['Profile', 'profile'], ['IP', 'address'], ['Caller ID', 'caller'], ['Uptime', 'uptime'], ['⬇ Download', 'down'], ['⬆ Upload', 'up'], ['Terakhir keluar', 'last_out'], ['Komentar', 'comment']],
  hs: [['User', 'user'], ['IP', 'address'], ['MAC', 'mac'], ['Uptime', 'uptime'], ['Login', 'login_by'], ['⬇ Download', 'down'], ['⬆ Upload', 'up'], ['Total ⬇ / ⬆', 'bytes_out'], ['Server', 'server']],
};
function renderUsers(c, d) {
  lastC = c; lastD = d;
  const ppp = (sess && sess.ppp) || [], hs = (sess && sess.hotspot) || [];
  const on = ppp.filter((x) => x.online).length, dis = ppp.filter((x) => x.disabled).length;
  const off = ppp.length - on - dis;
  const sum = (a, k) => a.reduce((t, x) => t + (x[k] || 0), 0);
  const k = (lbl, v, cls = '') => `<div class="uk ${cls}"><span>${lbl}</span><b>${v}</b></div>`;
  document.getElementById('ukpis').innerHTML = k('PPPoE online', on, 'good') + k('PPPoE offline', c.ppp_secrets != null ? off : '-', off ? 'warn' : '') + k('Disabled', c.ppp_secrets != null ? dis : '-')
    + k('Hotspot aktif', hs.length, 'good') + k('User hotspot', c.hotspot_users ?? '-')
    + k('⬇ PPPoE', NM.bps(sum(ppp, 'down')), 'rx') + k('⬇ Hotspot', NM.bps(sum(hs, 'down')), 'rx');
  document.getElementById('u-ts').textContent = sess ? 'data poll ' + NM.ago(sess.ts) : '';
  document.getElementById('ufilter').style.display = utab === 'ppp' ? '' : 'none';
  const q = document.getElementById('uq').value.trim().toLowerCase();
  let rows = utab === 'ppp' ? ppp : hs;
  if (utab === 'ppp' && ufilter !== 'all') rows = rows.filter((x) => (ufilter === 'on' ? x.online : !x.online));
  if (q) rows = rows.filter((x) => Object.values(x).some((v) => v != null && String(v).toLowerCase().includes(q)));
  const key = usort || (utab === 'ppp' ? null : 'down');
  rows = [...rows].sort((a, b) => {
    if (!key) return (b.online - a.online) || (b.down || 0) - (a.down || 0) || String(a.name).localeCompare(String(b.name));
    const x = a[key], y = b[key];
    return typeof x === 'number' || typeof y === 'number' ? (y || 0) - (x || 0) : String(x ?? '').localeCompare(String(y ?? ''));
  });
  const total = rows.length; rows = rows.slice(0, 500);
  document.getElementById('ucount').textContent = `${total} user` + (total > 500 ? ' (500 ditampilkan, pakai pencarian)' : '');
  document.getElementById('uhead').innerHTML = '<tr>' + UCOLS[utab].map(([l, f]) => `<th ${f ? `data-s="${f}" class="sortable${['down', 'up', 'uptime', 'bytes_out'].includes(f) ? ' num' : ''}${usort === f ? ' on' : ''}"` : ''}>${l}</th>`).join('') + '</tr>';
  document.querySelectorAll('#uhead th[data-s]').forEach((th) => th.onclick = () => { usort = usort === th.dataset.s ? null : th.dataset.s; renderUsers(lastC, lastD); });
  const e = NM.esc, rate = (v, cls) => `<td class="num" style="color:var(--${cls})">${v != null ? NM.bps(v) : '<span class="muted">-</span>'}</td>`;
  const empty = (msg) => `<tr><td colspan="${UCOLS[utab].length}" class="muted">${msg}</td></tr>`;
  if (!sess) { document.getElementById('ubody').innerHTML = empty('Belum ada data. Klik Poll atau tunggu polling berikutnya.'); return; }
  NM.patch(document.getElementById('ubody'), (utab === 'ppp'
    ? rows.map((x) => `<tr class="${x.online ? '' : 'off'}"><td><span class="dot ${x.online ? 'up' : x.disabled ? '' : 'down'}" title="${x.online ? 'online' : x.disabled ? 'disabled' : 'offline'}"></span></td><td class="mono b">${e(x.name)}</td><td>${e(x.profile || '-')}</td><td class="mono">${e(x.address || '-')}</td><td class="mono small">${e(x.caller || '-')}</td><td class="num">${x.online ? NM.uptime(x.uptime) : '-'}</td>${rate(x.down, 'rx')}${rate(x.up, 'tx')}<td class="small muted">${x.online ? '' : e(x.last_out || '-')}${!x.online && x.last_reason ? `<br>${e(x.last_reason)}` : ''}</td><td class="small muted">${e(x.comment || '')}</td></tr>`)
    : rows.map((x) => `<tr><td class="mono b">${e(x.user)}</td><td class="mono">${e(x.address || '-')}</td><td class="mono small">${e(x.mac || '-')}</td><td class="num">${NM.uptime(x.uptime)}</td><td>${e(x.login_by || '-')}</td>${rate(x.down, 'rx')}${rate(x.up, 'tx')}<td class="num small">${NM.bytes(x.bytes_out)} / ${NM.bytes(x.bytes_in)}</td><td class="small muted">${e(x.server || '-')}</td></tr>`)
  ).join('') || empty(utab === 'ppp' ? (sess.ppp ? 'Tidak ada user yang cocok.' : 'PPP tidak aktif / user API tidak punya izin.') : 'Tidak ada user hotspot aktif.'));
}
document.querySelectorAll('#utab button').forEach((b) => b.onclick = () => { document.querySelectorAll('#utab button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); utab = b.dataset.t; usort = null; renderUsers(lastC, lastD); });
document.querySelectorAll('#ufilter button').forEach((b) => b.onclick = () => { document.querySelectorAll('#ufilter button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); ufilter = b.dataset.f; renderUsers(lastC, lastD); });
document.getElementById('uq').oninput = () => renderUsers(lastC, lastD);

document.querySelectorAll('#range button').forEach((b) => b.onclick = () => { document.querySelectorAll('#range button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); hours = +b.dataset.h; load(); });
load(); setInterval(() => { if (!document.hidden) load(); }, 15000);
</script>
@endpush
