@extends('layouts.admin')
@section('title', $server->name)
@section('content')
@php $d = $server->last_data ?? []; @endphp
<div class="pagehead">
  <div>
    <div class="eyebrow">{{ $server->type === 'vps' ? 'VPS' : 'Server Lokal' }} · {{ $server->location ?: 'tanpa lokasi' }}</div>
    <h1 style="display:flex;align-items:center;gap:12px">{{ $server->name }} <span class="badge {{ $card['status'] }}" id="st">{{ $card['status'] }}</span></h1>
    <div class="lead">Laporan agent terakhir <b id="seen">{{ $server->last_seen?->diffForHumans() ?? 'belum pernah' }}</b></div>
    <div class="uline"></div>
  </div>
  <div class="spacer"></div>
  <div class="seg" id="range"><button data-h="1">1 jam</button><button data-h="6" class="on">6 jam</button><button data-h="24">24 jam</button><button data-h="48">48 jam</button><button data-h="168">7 hari</button></div>
  <a class="btn" href="{{ route('admin.servers.edit', $server) }}"><x-icon name="pencil" size="14" />Edit</a>
</div>

@if (! $server->last_seen)
<div class="panel" style="border-color:var(--accent)">
  <div class="ph"><x-icon name="zap" /><span class="t">Pasang agent di server ini</span></div>
  <p class="muted" style="margin-top:0">Login SSH ke server Ubuntu tersebut lalu jalankan:</p>
@else
<details class="panel"><summary style="cursor:pointer;font-weight:600;display:flex;gap:8px;align-items:center"><x-icon name="settings" /> Perintah instalasi / update agent &amp; token</summary>
  <p class="muted">Jalankan di server Ubuntu (lokal/VPS) untuk memasang / memperbarui agent (agent terpasang: v{{ $d['agent_version'] ?? '-' }}, terbaru v1.3.0):</p>
@endif
  <pre class="code" id="cmd">{{ $installCmd }}</pre>
  <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
    <button class="btn sm" onclick="navigator.clipboard.writeText(document.getElementById('cmd').textContent);this.textContent='✔ Disalin'">Salin perintah</button>
    <form class="inline" method="POST" action="{{ route('admin.servers.token', $server) }}" onsubmit="return confirm('Token lama tidak berlaku lagi. Lanjutkan?')">@csrf<button class="btn sm danger">Buat token baru</button></form>
  </div>
  <p class="muted small">Syarat: server bisa mengakses <span class="mono">{{ url('/') }}</span>. Uninstall: <span class="mono">sudo systemctl disable --now netmon-agent</span></p>
@if (! $server->last_seen)</div>@else</details>@endif

<div id="issues"></div>

<div class="g3">
  <div class="panel">
    <div class="ph"><x-icon name="cpu" /><span class="t">Server Info</span></div>
    <table class="info"><tbody>
      <tr><td>Hostname</td><td>{{ $d['hostname'] ?? '-' }}</td></tr>
      <tr><td>OS</td><td>{{ $d['os'] ?? '-' }}</td></tr>
      <tr><td>Kernel</td><td>{{ $d['kernel'] ?? '-' }}</td></tr>
      <tr><td>Uptime</td><td id="i-up">-</td></tr>
      <tr><td>Platform</td><td id="i-virt">-</td></tr>
      @if ($server->type !== 'vps')<tr><td>Ping internet</td><td id="i-ping">-</td></tr>@endif
      <tr><td>Proses / TCP</td><td id="i-proc">-</td></tr>
      <tr><td>IP Address</td><td>
        @forelse ($d['ips'] ?? [] as $ip)<div>{{ $ip['addr'] }} <span class="muted">({{ $ip['if'] }})</span></div>@empty {{ $d['ip'] ?? '-' }} <span class="muted">(pelapor)</span> @endforelse
      </td></tr>
    </tbody></table>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="memory-stick" /><span class="t">Memory</span><span class="r" id="swap"></span></div>
    <div class="gauge"><canvas id="g-mem"></canvas><div class="gv" id="gv-mem"></div></div>
    <div class="gauge-sub" id="gs-mem">-</div>
    <table class="info memtab" id="memtab"><tbody></tbody></table>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="hard-drive" /><span class="t">Storage (<span id="root-mnt">/</span>)</span><span class="r" id="temp"></span></div>
    <div class="gauge"><canvas id="g-disk"></canvas><div class="gv" id="gv-disk"></div></div>
    <div class="gauge-sub" id="gs-disk">-</div>
  </div>
</div>

<div class="g3">
  <div class="panel">
    <div class="ph"><x-icon name="cpu" /><span class="t">Prosesor</span><span class="r" id="cpu-topo"></span></div>
    <div class="cpuname" id="cpu-name">-</div>
    <table class="info"><tbody id="cputab"></tbody></table>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="gauge" /><span class="t">Load Average</span><span class="r" id="load-thr"></span></div>
    <div id="loadbox" class="loadbig"></div>
    <p class="muted small" style="margin:10px 0 0">Persentase = load ÷ jumlah thread CPU. Di atas 100% berarti ada proses yang mengantre CPU.</p>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="hard-drive" /><span class="t">Disk Fisik</span><span class="r" id="blk-total"></span></div>
    <table class="dense"><thead><tr><th>Device</th><th>Model</th><th>Jenis</th><th class="num">Ukuran</th></tr></thead><tbody id="blktab"></tbody></table>
  </div>
</div>

<div class="g3">
  <div class="panel">
    <div class="ph"><x-icon name="activity" /><span class="t">CPU Usage</span><span class="r" id="v-cpu">-</span></div>
    <div class="chartbox"><canvas id="ch-cpu"></canvas></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="wifi" /><span class="t">Network I/O</span><span class="r" id="v-net">-</span></div>
    <div class="legend"><span><i style="background:var(--rx)"></i>RX</span><span><i style="background:var(--tx)"></i>TX</span></div>
    <div class="chartbox sm" style="height:166px"><canvas id="ch-net"></canvas></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="database" /><span class="t">Disk I/O</span><span class="r" id="v-dio">-</span></div>
    <div class="legend"><span><i style="background:var(--lat)"></i>Read</span><span><i style="background:var(--disk)"></i>Write</span></div>
    <div class="chartbox sm" style="height:166px"><canvas id="ch-dio"></canvas></div>
  </div>
</div>

<div class="g21">
  <div class="panel">
    <div class="ph"><x-icon name="hard-drive" /><span class="t">Partisi Disk</span></div>
    <div class="table-wrap"><table class="dense"><thead><tr><th>Mount</th><th>FS</th><th>Terpakai</th><th>Total</th><th style="width:40%">Penggunaan</th></tr></thead><tbody>
      @forelse ($d['disks'] ?? [] as $disk)
        @php $p = \App\Services\Health::pct($disk['used'], $disk['total']); @endphp
        <tr><td class="mono">{{ $disk['mount'] }}</td><td>{{ $disk['fs'] ?? '' }}</td><td class="num b" data-b="{{ $disk['used'] }}"></td><td class="num b" data-b="{{ $disk['total'] }}"></td>
          <td><div class="meter" style="grid-template-columns:1fr 54px"><div class="bar"><i class="{{ $p >= 90 ? 'bad' : ($p >= 80 ? 'warn' : '') }}" style="width:{{ $p }}%"></i></div><span class="val">{{ $p }}%</span></div></td></tr>
      @empty <tr><td colspan="5" class="muted">-</td></tr> @endforelse
    </tbody></table></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="list" /><span class="t">Service</span></div>
    @if (! empty($d['services']))
      <table class="info"><tbody>
        @foreach ($d['services'] as $sv)<tr><td class="mono">{{ $sv['name'] }}</td><td><span class="badge {{ $sv['state'] === 'active' ? 'online' : 'offline' }}">{{ $sv['state'] }}</span></td></tr>@endforeach
      </tbody></table>
    @else
      <div class="muted small">Belum ada service dipantau. Tambahkan di <a href="{{ route('admin.servers.edit', $server) }}">Edit</a> (mis. nginx, mysql).</div>
    @endif
  </div>
</div>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.b').forEach((e) => e.textContent = NM.bytes(e.dataset.b));
const histUrl = @json(route('admin.servers.history', $server, false));
let hours = 6;
async function load() {
  const r = await (await fetch(histUrl + '?hours=' + hours, { headers: { Accept: 'application/json' } })).json();
  const c = r.card, d = r.data || {};
  const st = document.getElementById('st'); st.className = 'badge ' + c.status; st.textContent = NM.STATUS[c.status];
  document.getElementById('seen').textContent = NM.ago(c.last_seen);
  document.getElementById('i-up').textContent = NM.uptime(c.uptime);
  const hw = c.hw || {}, cpu = hw.cpu || {}, mem = hw.mem || {}, need = '<span class="muted">update agent ke v1.2</span>';
  const sp = NM.cpuSpec(c);
  document.getElementById('i-virt').innerHTML = hw.virt ? (hw.virt.virtual ? `Virtual · ${NM.esc(hw.virt.platform || '')}` : hw.virt.virtual === false ? `Fisik (bare metal) · ${NM.esc(hw.virt.platform || '')}` : '-') : need;
  const pe = document.getElementById('i-ping'), pg = c.ping;
  if (pe) pe.innerHTML = !pg ? '<span class="muted">update agent ke v1.3</span>' : pg.loss >= 100 ? `<span style="color:var(--bad)">PUTUS ke ${NM.esc(pg.target)}</span>` : `${pg.avg} ms ke ${NM.esc(pg.target)} <span class="muted">(loss ${Math.round(pg.loss)}%${pg.method === 'tcp' ? ', via TCP' : ''})</span>`;
  document.getElementById('cpu-name').textContent = cpu.model || c.cpu_model || '-';
  document.getElementById('cpu-topo').textContent = sp.topo;
  const row = (k, v) => `<tr><td>${k}</td><td>${v ?? '-'}</td></tr>`;
  const mhz = (v) => (v ? `${v} MHz (${(v / 1000).toFixed(2)} GHz)` : null);
  document.getElementById('cputab').innerHTML = c.hw ? [
    row('Vendor', NM.esc(cpu.vendor || '-')), row('Arsitektur', NM.esc(cpu.arch || '-')),
    row('Socket', cpu.sockets), row('Core fisik', cpu.cores), row('Thread', cpu.threads),
    row('Frekuensi', mhz(cpu.mhz)), row('Frekuensi maks', mhz(cpu.max_mhz)), row('Cache', NM.esc(cpu.cache || '-')),
  ].join('') : row('Detail', need) + row('Core', c.cores);
  document.getElementById('load-thr').textContent = sp.threads ? sp.threads + ' thread' : '';
  document.getElementById('loadbox').innerHTML = NM.loadBars(c) || '<span class="muted">-</span>';
  const blk = hw.blk || [];
  document.getElementById('blktab').innerHTML = blk.length ? blk.map((b) => `<tr><td class="mono">${NM.esc(b.name)}</td><td>${NM.esc(b.model || '-')}</td><td>${b.type ? `<span class="tag">${NM.esc(b.type)}</span>` : '-'}</td><td class="num">${NM.bytes(b.size)}</td></tr>`).join('') : `<tr><td colspan="4">${c.hw ? '-' : need}</td></tr>`;
  document.getElementById('blk-total').textContent = blk.length ? 'total ' + NM.bytes(blk.reduce((a, b) => a + (b.size || 0), 0)) : '';
  document.getElementById('memtab').querySelector('tbody').innerHTML = mem.total ? [
    row('Total', NM.bytes(mem.total)), row('Dipakai aplikasi', NM.bytes(d.mem_used)),
    row('Cache + buffer', NM.bytes((mem.cached || 0) + (mem.buffers || 0))), row('Tersedia', NM.bytes(mem.available)),
    row('Bebas', NM.bytes(mem.free)), row('Shared', NM.bytes(mem.shared)),
    row('Swap', mem.swap_total ? `${NM.bytes(mem.swap_total - mem.swap_free)} / ${NM.bytes(mem.swap_total)}` : 'tidak ada'),
  ].join('') : '';
  document.getElementById('i-proc').textContent = (c.procs ?? '-') + ' / ' + (c.tcp ?? '-');
  document.getElementById('issues').innerHTML = c.issues.filter((i) => i.key !== 'pending').map((i) => `<div class="alert ${c.status === 'offline' ? 'err' : 'warn'}">${NM.esc(i.msg)}</div>`).join('');

  NM.gauge(document.getElementById('g-mem'), c.mem, 'var(--mem)');
  document.getElementById('gv-mem').innerHTML = `<div><b>${c.mem ?? '–'}%</b><span>Used</span></div>`;
  document.getElementById('gs-mem').textContent = `${NM.bytes(d.mem_used)} / ${NM.bytes(d.mem_total)}`;
  document.getElementById('swap').textContent = d.swap_total ? `swap ${NM.bytes(d.swap_used)} / ${NM.bytes(d.swap_total)}` : '';
  const root = (c.disks || []).find((x) => x.mount === '/') || (c.disks || [])[0];
  NM.gauge(document.getElementById('g-disk'), root ? root.pct : null, 'var(--disk)');
  document.getElementById('root-mnt').textContent = root ? root.mount : '/';
  document.getElementById('gv-disk').innerHTML = `<div><b>${root ? root.pct : '–'}%</b><span>Used</span></div>`;
  document.getElementById('gs-disk').textContent = root ? `${NM.bytes(root.used)} / ${NM.bytes(root.total)}` : '-';
  document.getElementById('temp').textContent = c.temp != null ? `suhu ${c.temp}°C` : '';

  document.getElementById('v-cpu').textContent = c.cpu != null ? c.cpu + '%' : '-';
  document.getElementById('v-net').innerHTML = `<span class="d">↓${NM.bps(c.rx)}</span> <span class="u">↑${NM.bps(c.tx)}</span>`;
  document.getElementById('v-dio').innerHTML = c.disk_r != null ? `<span style="color:var(--lat)">R:${NM.bytes(c.disk_r, '/s')}</span> <span style="color:var(--disk)">W:${NM.bytes(c.disk_w, '/s')}</span>` : '<span class="muted">update agent ke v1.1</span>';

  const s = r.series, ts = s.map((x) => x[0]);
  NM.area(document.getElementById('ch-cpu'), ts, [{ label: 'CPU', color: 'var(--cpu)', data: s.map((x) => x[1]) }, { label: 'RAM', color: 'var(--mem)', data: s.map((x) => x[2]), fill: false }], { max: 100, fmt: (v) => Math.round(v) + '%' });
  NM.area(document.getElementById('ch-net'), ts, [{ label: 'RX', color: 'var(--rx)', data: s.map((x) => x[3]) }, { label: 'TX', color: 'var(--tx)', data: s.map((x) => x[4]) }], { fmt: NM.bps });
  NM.area(document.getElementById('ch-dio'), ts, [{ label: 'Read', color: 'var(--lat)', data: s.map((x) => x[5]) }, { label: 'Write', color: 'var(--disk)', data: s.map((x) => x[6]) }], { fmt: (v) => NM.bytes(v, '/s') });
}
document.querySelectorAll('#range button').forEach((b) => b.onclick = () => { document.querySelectorAll('#range button').forEach((x) => x.classList.remove('on')); b.classList.add('on'); hours = +b.dataset.h; load(); });
load(); setInterval(() => { if (!document.hidden) load(); }, 15000);
</script>
@endpush
