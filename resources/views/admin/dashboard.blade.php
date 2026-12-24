@extends('layouts.admin')
@section('title', 'Dashboard')
@section('content')
<div id="root">
<div class="pagehead">
  <div>
    <div class="eyebrow">Network Operations Center</div>
    <h1>Dashboard</h1>
    <div class="lead">Server lokal, VPS &amp; MikroTik cabang · <span class="live-pill" id="live"><i></i>LIVE</span> diperbarui otomatis di latar belakang · <b id="ago">memuat…</b></div>
    <div class="uline"></div>
  </div>
  <div class="spacer"></div>
  <div class="seg" id="view"><button data-v="card" class="on"><x-icon name="layout-grid" size="14" />Kartu</button><button data-v="table"><x-icon name="list" size="14" />Tabel</button></div>
  <a class="btn" href="{{ route('admin.mikrotiks.create') }}"><x-icon name="plus" size="15" />MikroTik</a>
  <a class="btn primary" href="{{ route('admin.servers.create') }}"><x-icon name="plus" size="15" />Server</a>
</div>

@unless ($schedulerOk)
  <div class="alert warn">
    Scheduler belum berjalan{{ $lastPoll ? ' (terakhir '.\Carbon\Carbon::createFromTimestamp($lastPoll)->diffForHumans().')' : '' }}, sehingga MikroTik tidak dipolling &amp; alert offline tidak terkirim.
    Tambahkan cron: <code class="mono">* * * * * cd {{ base_path() }} &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>
  </div>
@endunless

@include('partials.overview')

<div data-nm="devices"></div>

<div class="section-title"><span class="bar-l"></span><x-icon name="bell" size="17" /> Kejadian Terbaru <a class="small" href="{{ route('admin.events') }}" style="font-weight:500;margin-left:auto">lihat semua →</a></div>
<div class="panel" data-nm="events"></div>
</div>
@endsection
@push('scripts')
<script>
const srvUrl = @json(url('admin/servers')), mtUrl = @json(url('admin/mikrotiks'));
let view = localStorage.getItem('nm-view-admin') || 'card', last = null;
const seg = (v) => document.querySelectorAll('#view button').forEach((b) => b.classList.toggle('on', b.dataset.v === v));
document.querySelectorAll('#view button').forEach((b) => b.onclick = () => { view = b.dataset.v; localStorage.setItem('nm-view-admin', view); seg(view); draw(); });
seg(view);
function draw() {
  NM.dashboard(document.getElementById('root'), last, { view, href: (c) => (c.kind === 'server' ? srvUrl : mtUrl) + '/' + c.id,
    emptyHint: 'Mulai dengan menambahkan Server atau MikroTik lewat tombol di kanan atas.' });
}
async function load() {
  const r = await fetch(@json(route('admin.status', absolute: false)), { headers: { Accept: 'application/json' } });
  if (!r.ok) throw new Error('HTTP ' + r.status);
  last = await r.json(); draw();
}
NM.live({ load, sec: 10, pill: document.getElementById('live'), ago: document.getElementById('ago') });
</script>
@endpush
