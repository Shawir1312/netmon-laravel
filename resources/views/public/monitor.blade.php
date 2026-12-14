<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} — Monitor</title>
<link rel="stylesheet" href="{{ asset('assets/netmon.css') }}">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📡</text></svg>">
</head>
<body>
<header class="topbar">
  <div class="brand"><span class="logo">📡</span>{{ $title }}</div>
  <span class="badge" id="overall">memuat…</span>
  <div class="spacer"></div>
  <span class="clock" id="clock"></span>
  <button class="btn sm" id="fs" title="Layar penuh">⛶ Layar penuh</button>
  <a class="btn sm" href="{{ route('login') }}">Admin</a>
</header>
<main class="wrap">
  <div class="summary" id="summary"></div>

  <div id="sec-local"><div class="section-title">🖥️ Server Lokal <span class="count"></span></div><div class="grid"></div></div>
  <div id="sec-vps"><div class="section-title">☁️ VPS <span class="count"></span></div><div class="grid"></div></div>
  <div id="sec-mt"><div class="section-title">📶 MikroTik Cabang <span class="count"></span></div><div class="grid"></div></div>

  <div id="sec-events" class="hidden">
    <div class="section-title">🔔 Kejadian Terbaru</div>
    <div class="panel"><ul class="events" id="events"></ul></div>
  </div>
  <p class="muted small" style="margin-top:24px">Diperbarui otomatis setiap {{ $refresh }} detik · terakhir: <span id="updated">-</span></p>
</main>
<script src="{{ asset('assets/netmon.js') }}"></script>
<script>
NM.clock(document.getElementById('clock'));
document.getElementById('fs').onclick = () => document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();

function fill(id, items, render) {
  const sec = document.getElementById(id);
  sec.classList.toggle('hidden', !items.length);
  sec.querySelector('.count').textContent = items.length + ' perangkat';
  sec.querySelector('.grid').innerHTML = items.map((c) => render(c)).join('');
}

async function load() {
  try {
    const r = await fetch('{{ route('monitor.status') }}', { cache: 'no-store' });
    const d = await r.json();
    document.getElementById('summary').innerHTML = NM.summary(d.summary);
    // urutkan: offline & warning di depan
    const rank = { offline: 0, warning: 1, pending: 2, online: 3, disabled: 4 };
    const sort = (a) => a.sort((x, y) => rank[x.status] - rank[y.status]);
    fill('sec-local', sort(d.servers.filter((s) => s.type !== 'vps')), (c) => NM.serverCard(c));
    fill('sec-vps', sort(d.servers.filter((s) => s.type === 'vps')), (c) => NM.serverCard(c));
    fill('sec-mt', sort(d.mikrotiks), (c) => NM.mikrotikCard(c));

    const s = d.summary, ov = document.getElementById('overall');
    ov.className = 'badge ' + (s.offline ? 'offline' : s.warning ? 'warning' : s.total ? 'online' : 'pending');
    ov.textContent = s.offline ? s.offline + ' perangkat down' : s.warning ? s.warning + ' peringatan' : s.total ? 'Semua sistem normal' : 'Belum ada perangkat';
    document.title = (s.offline ? '🔴 ' : s.warning ? '🟡 ' : '🟢 ') + @json($title);

    const ev = d.events || [];
    document.getElementById('sec-events').classList.toggle('hidden', !ev.length);
    document.getElementById('events').innerHTML = ev.map((e) => `<li><span class="t">${new Date(e.created_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span class="lv ${e.level}">${e.level.toUpperCase()}</span><span><b>${NM.esc(e.subject)}</b> — ${NM.esc(e.message)}</span></li>`).join('');
    document.getElementById('updated').textContent = new Date().toLocaleTimeString('id-ID');
  } catch (e) {
    document.getElementById('overall').className = 'badge offline';
    document.getElementById('overall').textContent = 'Dashboard tidak terhubung';
  }
}
load();
setInterval(load, {{ $refresh * 1000 }});
</script>
</body>
</html>
