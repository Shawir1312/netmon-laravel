<!DOCTYPE html>
<html lang="id">
<head>
@include('partials.head')
<title>{{ $title }} — Monitor</title>
</head>
<body class="noc">
<header class="topbar">
  <div class="brand"><span class="logo">📡</span>{{ $title }}</div>
  <span class="badge" id="overall">memuat…</span>
  <div class="spacer"></div>
  <div class="seg" id="filter"><button data-f="all" class="on">Semua</button><button data-f="problem">Bermasalah</button></div>
  <div class="seg" id="view"><button data-v="card" class="on">▦ Kartu</button><button data-v="table">☰ Tabel</button></div>
  <span class="clock" id="clock"></span>
  <button class="theme-btn" data-theme-btn>☀️ Light</button>
  <button class="theme-btn" id="fs" title="Layar penuh">⛶</button>
  <a class="theme-btn" href="{{ url('/login') }}" style="text-decoration:none">Admin</a>
</header>
<main class="wrap">
  <div class="noc-sum" id="summary"></div>
  <div id="hb"></div>
  <div id="content"></div>

  <div class="noc-bottom" id="bottom">
    <div id="sec-events" class="hidden">
      <div class="section-title">🔔 Kejadian Terbaru</div>
      <div class="panel" style="margin:0"><ul class="events" id="events"></ul></div>
    </div>
    <div>
      <div class="section-title">ℹ️ Keterangan</div>
      <div class="panel small muted" style="margin:0;line-height:1.8">
        <span class="badge online">Online</span> normal &nbsp; <span class="badge warning">Peringatan</span> melewati ambang batas / service mati<br>
        <span class="badge offline">Offline</span> tidak melapor / tidak bisa dihubungi &nbsp; <span class="badge pending">Menunggu</span> belum ada data<br>
        Diperbarui otomatis setiap {{ $refresh }} detik · terakhir: <b id="updated">-</b>
      </div>
    </div>
  </div>
</main>
<script>
NM.clock(document.getElementById('clock'));
document.getElementById('fs').onclick = () => document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();

let view = localStorage.getItem('nm-view') || 'card', filter = 'all', last = null;
const seg = (id, key, val) => document.querySelectorAll(`#${id} button`).forEach((b) => b.classList.toggle('on', b.dataset[key] === val));
document.querySelectorAll('#view button').forEach((b) => b.onclick = () => { view = b.dataset.v; localStorage.setItem('nm-view', view); seg('view', 'v', view); render(); });
document.querySelectorAll('#filter button').forEach((b) => b.onclick = () => { filter = b.dataset.f; seg('filter', 'f', filter); render(); });
seg('view', 'v', view);

const rank = { offline: 0, warning: 1, pending: 2, online: 3, disabled: 4 };
const sort = (a) => [...a].sort((x, y) => rank[x.status] - rank[y.status] || x.name.localeCompare(y.name));
const keep = (a) => filter === 'problem' ? a.filter((x) => x.status === 'offline' || x.status === 'warning') : a;

function render() {
  const d = last; if (!d) return;
  const local = keep(sort(d.servers.filter((s) => s.type !== 'vps')));
  const vps = keep(sort(d.servers.filter((s) => s.type === 'vps')));
  const mt = keep(sort(d.mikrotiks));
  const el = document.getElementById('content');
  if (!d.summary.total) {
    el.innerHTML = `<div class="empty-big">📭 Belum ada perangkat yang ditampilkan.<br><span class="small">Tambahkan server Ubuntu / MikroTik di <a href="{{ url('/login') }}">panel admin</a> dan centang "Tampilkan di halaman Monitor Publik".</span></div>`;
  } else if (!local.length && !vps.length && !mt.length) {
    el.innerHTML = `<div class="empty-big">✅ Tidak ada perangkat bermasalah.</div>`;
  } else if (view === 'table') {
    el.innerHTML = NM.table([...local, ...vps], mt);
  } else {
    // satu grid agar layar terisi penuh; urutan: Server Lokal → VPS → MikroTik
    el.innerHTML = `<div class="grid">${[...local, ...vps].map((c) => NM.serverCard(c)).join('')}${mt.map((c) => NM.mikrotikCard(c)).join('')}</div>`;
  }
}

async function load() {
  try {
    const r = await fetch(@json(url('/status.json')).replace(/^https?:/, location.protocol), { cache: 'no-store' });
    const d = last = await r.json();
    const s = d.summary;
    const nSrv = d.servers.filter((x) => x.type !== 'vps').length, nVps = d.servers.filter((x) => x.type === 'vps').length;
    document.getElementById('summary').innerHTML = NM.summary(s)
      + `<div class="sum"><div class="k">Server Lokal</div><div class="v">${nSrv}</div></div>`
      + `<div class="sum"><div class="k">VPS</div><div class="v">${nVps}</div></div>`
      + `<div class="sum"><div class="k">MikroTik</div><div class="v">${d.mikrotiks.length}</div></div>`;
    document.getElementById('hb').innerHTML = NM.healthbar(s);
    render();

    const ov = document.getElementById('overall');
    ov.className = 'badge ' + (s.offline ? 'offline' : s.warning ? 'warning' : s.total ? 'online' : 'pending');
    ov.textContent = s.offline ? s.offline + ' perangkat down' : s.warning ? s.warning + ' peringatan' : s.total ? 'Semua sistem normal' : 'Belum ada perangkat';
    document.title = (s.offline ? '🔴 ' : s.warning ? '🟡 ' : '🟢 ') + @json($title);

    const ev = d.events || [];
    document.getElementById('sec-events').classList.toggle('hidden', !ev.length);
    document.getElementById('bottom').style.gridTemplateColumns = ev.length ? '' : '1fr';
    document.getElementById('events').innerHTML = ev.map((e) => `<li><span class="t">${new Date(e.created_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span class="lv ${e.level}">${e.level.toUpperCase()}</span><span><b>${NM.esc(e.subject)}</b> — ${NM.esc(e.message)}</span></li>`).join('');
    document.getElementById('updated').textContent = new Date().toLocaleTimeString('id-ID');
  } catch (e) {
    const ov = document.getElementById('overall');
    ov.className = 'badge offline'; ov.textContent = 'Dashboard tidak terhubung';
  }
}
load();
setInterval(load, {{ $refresh * 1000 }});
</script>
</body>
</html>
