<!DOCTYPE html>
<html lang="id">
<head>
@include('partials.head')
<title>{{ $title }} — Monitor</title>
</head>
<body class="noc">
<header class="topbar">
  <a class="brand" href="{{ url('/') }}"><span class="logo"><x-icon name="activity" size="18" /></span><span>{{ $title }}<small>Network Operations Center</small></span></a>
  <span class="badge" id="overall">memuat…</span>
  <div class="spacer"></div>
  <div class="seg" id="filter"><button data-f="all" class="on">Semua</button><button data-f="problem">Bermasalah</button></div>
  <div class="seg" id="view"><button data-v="card" class="on"><x-icon name="layout-grid" size="14" />Kartu</button><button data-v="table"><x-icon name="list" size="14" />Tabel</button></div>
  <span class="clock" id="clock"></span>
  <button class="theme-btn" data-theme-btn></button>
  <button class="theme-btn" id="fs" title="Layar penuh"><x-icon name="maximize" size="15" /></button>
  <a class="theme-btn" href="{{ url('/login') }}"><x-icon name="user" size="15" />Admin</a>
</header>
<main class="wrap" id="root">
  <div class="pagehead">
    <div>
      <div class="eyebrow">Network Operations Center</div>
      <h1>Overview</h1>
      <div class="lead">Kesehatan server lokal, VPS &amp; MikroTik cabang secara real-time · <span class="live-pill" id="live"><i></i>LIVE</span> diperbarui otomatis di latar belakang · <b id="ago">memuat…</b></div>
    </div>
  </div>

  @include('partials.overview')

  <div data-nm="devices"></div>

  <div class="section-title"><span class="bar-l"></span><x-icon name="bell" size="17" /> Kejadian Terbaru</div>
  <div class="panel" data-nm="events"></div>
  <p class="muted small">Terakhir diperbarui: <b id="updated">-</b></p>
</main>
<script>
NM.clock(document.getElementById('clock'));
document.getElementById('fs').onclick = () => document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();
const REFRESH = {{ $refresh }};
let view = localStorage.getItem('nm-view') || 'card', filter = 'all', last = null;
const seg = (id, key, val) => document.querySelectorAll(`#${id} button`).forEach((b) => b.classList.toggle('on', b.dataset[key] === val));
document.querySelectorAll('#view button').forEach((b) => b.onclick = () => { view = b.dataset.v; localStorage.setItem('nm-view', view); seg('view', 'v', view); draw(); });
document.querySelectorAll('#filter button').forEach((b) => b.onclick = () => { filter = b.dataset.f; seg('filter', 'f', filter); draw(); });
seg('view', 'v', view);

function draw() {
  if (!last) return;
  NM.dashboard(document.getElementById('root'), last, { view, filter, emptyHint: 'Tambahkan perangkat di panel admin dan centang "Tampilkan di Monitor Publik".' });
}
async function load() {
  try {
    const r = await fetch(@json(url('/status.json')).replace(/^https?:/, location.protocol), { cache: 'no-store' });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    last = await r.json();
    draw();
    const s = last.summary, ov = document.getElementById('overall');
    ov.className = 'badge ' + (s.offline ? 'offline' : s.warning ? 'warning' : s.total ? 'online' : 'pending');
    ov.textContent = s.offline ? s.offline + ' perangkat down' : s.warning ? s.warning + ' peringatan' : s.total ? 'Semua sistem normal' : 'Belum ada perangkat';
    document.title = (s.offline ? '🔴 ' : s.warning ? '🟡 ' : '🟢 ') + @json($title);
    document.getElementById('updated').textContent = new Date().toLocaleTimeString('id-ID');
  } catch (e) {
    console.error(e);
    const ov = document.getElementById('overall'); ov.className = 'badge offline'; ov.textContent = 'Dashboard tidak terhubung';
    throw e;
  }
}
NM.live({ load, sec: REFRESH, pill: document.getElementById('live'), ago: document.getElementById('ago') });
</script>
</body>
</html>
