@extends('layouts.admin')
@section('title', 'Net Monitor')
@section('content')
@if (! $sel)
  <div class="pagehead"><div><div class="eyebrow">Monitoring</div><h1>Net Monitor</h1></div></div>
  <div class="empty-big"><x-icon name="router" size="28" /><div style="margin-top:8px">Belum ada MikroTik.</div><a class="btn primary" style="margin-top:12px" href="{{ route('admin.mikrotiks.create') }}"><x-icon name="plus" size="15" />Tambah MikroTik</a></div>
@else
<div class="netmon">
  <aside class="panel devlist">
    <input type="search" id="q" placeholder="Cari perangkat / interface…">
    <div class="items" id="devs">
      @foreach ($devices as $d)
        <a class="dev {{ $d['id'] === $sel->id ? 'on' : '' }}" href="{{ route('admin.netmon', ['id' => $d['id']]) }}" data-s="{{ strtolower($d['name'].' '.$d['branch'].' '.implode(' ', $d['interfaces'])) }}">
          <div class="n"><span class="dot {{ $d['status'] === 'offline' ? 'down' : ($d['status'] === 'pending' ? '' : 'up') }}"></span>{{ $d['name'] }}<span class="cnt">{{ count($d['interfaces']) }}</span></div>
          <div class="ifs">{{ $d['branch'] ? $d['branch'].' · ' : '' }}{{ implode('  ', $d['interfaces']) ?: 'belum ada data interface' }}</div>
        </a>
      @endforeach
    </div>
  </aside>

  <section style="min-width:0">
    <div class="panel">
      <div class="devhead">
        <div class="big-ic"><x-icon name="router" size="24" /></div>
        <div>
          <div style="font-size:20px;font-weight:800">{{ $sel->name }}</div>
          <div class="meta"><span class="mono muted">{{ $sel->host }}</span><span class="tag">MIKROTIK</span><span class="badge {{ $card['status'] }}" id="st">{{ \App\Services\Health::mikrotik($sel)['status'] }}</span>
            @if ($sel->branch)<span class="muted small">{{ $sel->branch }}</span>@endif
            <a class="small" href="{{ route('admin.mikrotiks.show', $sel) }}">detail router →</a></div>
        </div>
        <div class="hstats">
          <div><b id="h-lat">-</b><span>Latency</span></div>
          <div><b id="h-if">-</b><span>Interface</span></div>
          <div><b id="h-in" style="color:var(--rx)">-</b><span>In (total)</span></div>
          <div><b id="h-out" style="color:var(--tx)">-</b><span>Out (total)</span></div>
        </div>
      </div>
      <div class="bubbles" id="bubbles"></div>
    </div>

    <div class="rangebar">
      <span class="lbl"><x-icon name="clock" size="16" />RANGE</span>
      <div class="seg" id="range">
        <button data-h="live"><span class="livedot"></span>Live</button>
        <button data-h="1" class="on">1 jam</button><button data-h="6">6 jam</button><button data-h="24">24 jam</button><button data-h="168">7 hari</button><button data-h="720">30 hari</button>
      </div>
      <span class="spacer"></span>
      <span class="legend" style="margin:0"><span><i style="background:var(--rx)"></i>RX / In</span><span><i style="background:var(--tx)"></i>TX / Out</span></span>
    </div>
    <div id="msg"></div>
    <div id="ifcards"></div>
  </section>
</div>
@endif
@endsection
@if ($sel)
@push('scripts')
<script>
const SERIES = @json(route('admin.netmon.series', $sel, false)), LIVE = @json(route('admin.netmon.live', $sel, false));
const MAXH = {{ (int) \App\Models\Setting::num('history_hours') }};
let hours = 1, timer = null, data = null, hidden = new Set(JSON.parse(localStorage.getItem('nm-hide-{{ $sel->id }}') || '[]'));
const $ = (id) => document.getElementById(id);

document.getElementById('q').oninput = (e) => {
  const q = e.target.value.toLowerCase();
  document.querySelectorAll('#devs .dev').forEach((d) => d.classList.toggle('hidden', q && !d.dataset.s.includes(q)));
};

function nums(o) {
  const n = (v, c, l) => `<div class="${c}"><b>${NM.bps(v)}</b><span>${l}</span></div>`;
  return n(o.now_rx, 'rx', 'now ↓') + n(o.now_tx, 'tx', 'now ↑') + n(o.avg_rx, '', 'avg ↓') + n(o.avg_tx, '', 'avg ↑') + n(o.peak_rx, 'rx', 'peak ↓') + n(o.peak_tx, 'tx', 'peak ↑');
}
function cardHtml(name) {
  const id = 'if-' + btoa(unescape(encodeURIComponent(name))).replace(/[^a-z0-9]/gi, '');
  return [id, `<div class="panel ifcard" id="${id}"><div class="top"><span class="hash">${NM.icon('hash', 15)}</span><span class="name">${NM.esc(name)}</span><span class="pill" data-pill></span></div>
    <div class="nums" data-nums></div><div class="chartbox lg"><canvas></canvas></div></div>`];
}
function header(card, all) {
  const st = $('st'); st.className = 'badge ' + card.status; st.textContent = NM.STATUS[card.status];
  $('h-lat').textContent = card.latency != null ? card.latency + ' ms' : '-';
  $('h-if').textContent = (all || []).length;
  const tin = (all || []).reduce((a, i) => a + (i.rx || 0), 0), tout = (all || []).reduce((a, i) => a + (i.tx || 0), 0);
  $('h-in').textContent = NM.bps(tin); $('h-out').textContent = NM.bps(tout);
}
function bubbles(watched, all) {
  const run = new Map((all || []).map((i) => [i.name, i.running]));
  $('bubbles').innerHTML = watched.map((n) => `<span class="bubble ${hidden.has(n) ? 'off' : 'sel'}" data-n="${NM.esc(n)}"><span class="dot ${run.get(n) === false ? 'down' : 'up'}"></span>${NM.esc(n)}</span>`).join('')
    + `<a class="bubble" href="{{ route('admin.mikrotiks.edit', $sel) }}" title="Pilih interface yang direkam">${NM.icon('settings', 13)} atur</a>`;
  document.querySelectorAll('#bubbles [data-n]').forEach((b) => b.onclick = () => {
    const n = b.dataset.n; hidden.has(n) ? hidden.delete(n) : hidden.add(n);
    localStorage.setItem('nm-hide-{{ $sel->id }}', JSON.stringify([...hidden])); render();
  });
}

const charts = new Map();
function render() {
  if (!data) return;
  const names = data.watched.filter((n) => !hidden.has(n));
  bubbles(data.watched, data.all);
  $('ifcards').innerHTML = '';
  charts.clear();
  if (!names.length) { $('ifcards').innerHTML = '<div class="empty">Tidak ada interface yang ditampilkan.</div>'; return; }
  for (const n of names) {
    const [id, html] = cardHtml(n);
    $('ifcards').insertAdjacentHTML('beforeend', html);
    const s = data.series[n] || { ts: [], rx: [], tx: [] };
    const el = $(id);
    el.querySelector('[data-nums]').innerHTML = nums(s);
    el.querySelector('[data-pill]').textContent = `↓ ${NM.bps(s.now_rx)}  ↑ ${NM.bps(s.now_tx)}`;
    const c = { el, ts: [...s.ts], rx: [...s.rx], tx: [...s.tx] };
    c.ch = NM.area(el.querySelector('canvas'), c.ts, [{ label: 'RX (In)', color: 'var(--rx)', data: c.rx }, { label: 'TX (Out)', color: 'var(--tx)', data: c.tx }], { fmt: NM.bps, dates: hours === 'live' ? false : undefined });
    charts.set(n, c);
  }
  if (!Object.keys(data.series).length && hours !== 'live') $('msg').innerHTML = '<div class="alert warn">Belum ada riwayat trafik. Data terkumpul setiap polling (pastikan cron scheduler berjalan). Coba mode <b>Live</b> untuk melihat trafik saat ini.</div>';
  else $('msg').innerHTML = '';
}

async function loadSeries() {
  const h = hours === 'live' ? 0.25 : hours;
  data = await (await fetch(SERIES + '?hours=' + h, { headers: { Accept: 'application/json' } })).json();
  header(data.card, data.all);
  if (hours === 'live') { for (const k in data.series) data.series[k] = { ts: [], rx: [], tx: [] }; }
  render();
}

async function liveTick() {
  const names = [...charts.keys()];
  if (!names.length) return;
  try {
    const r = await (await fetch(LIVE + '?if=' + encodeURIComponent(names.join(',')), { headers: { Accept: 'application/json' } })).json();
    if (!r.ok) { $('msg').innerHTML = `<div class="alert err">Live gagal: ${NM.esc(r.error)}</div>`; return; }
    $('msg').innerHTML = '';
    $('h-lat').textContent = r.latency + ' ms';
    let tin = 0, tout = 0;
    for (const [n, c] of charts) {
      const v = r.data[n]; if (!v) continue;
      tin += v.rx; tout += v.tx;
      c.ts.push(r.ts); c.rx.push(v.rx); c.tx.push(v.tx);
      if (c.ts.length > 100) { c.ts.shift(); c.rx.shift(); c.tx.shift(); }
      const avg = (a) => a.reduce((x, y) => x + y, 0) / a.length;
      c.el.querySelector('[data-nums]').innerHTML = nums({ now_rx: v.rx, now_tx: v.tx, avg_rx: avg(c.rx), avg_tx: avg(c.tx), peak_rx: Math.max(...c.rx), peak_tx: Math.max(...c.tx) });
      c.el.querySelector('[data-pill]').textContent = `↓ ${NM.bps(v.rx)}  ↑ ${NM.bps(v.tx)}`;
      const ch = Chart.getChart(c.el.querySelector('canvas'));
      if (ch) { ch.data.labels = c.ts.map((t) => { const d = new Date(t * 1000); return d.toLocaleTimeString('id-ID'); }); ch.update('none'); }
    }
    $('h-in').textContent = NM.bps(tin); $('h-out').textContent = NM.bps(tout);
  } catch (e) { console.error(e); }
}

function setRange(h) {
  hours = h === 'live' ? 'live' : +h;
  document.querySelectorAll('#range button').forEach((b) => b.classList.toggle('on', b.dataset.h == h));
  clearInterval(timer);
  if (hours !== 'live' && hours > MAXH) $('msg').innerHTML = `<div class="alert warn">Riwayat hanya disimpan ${MAXH} jam (ubah di Pengaturan → Simpan riwayat grafik).</div>`;
  loadSeries().then(() => {
    if (hours === 'live') { liveTick(); timer = setInterval(liveTick, 3000); }
    else timer = setInterval(loadSeries, 30000);
  });
}
document.querySelectorAll('#range button').forEach((b) => b.onclick = () => setRange(b.dataset.h));
setRange(1);
</script>
@endpush
@endif
