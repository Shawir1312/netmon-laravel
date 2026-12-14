@extends('layouts.admin')
@section('title', 'Dashboard')
@section('content')
<div class="pagehead">
  <h1>Dashboard</h1><div class="spacer"></div>
  <span class="muted small">Auto-refresh 15 dtk</span>
  <a class="btn sm" href="{{ route('admin.servers.create') }}">+ Server</a>
  <a class="btn sm" href="{{ route('admin.mikrotiks.create') }}">+ MikroTik</a>
</div>

@unless ($schedulerOk)
  <div class="alert warn">
    Scheduler belum berjalan{{ $lastPoll ? ' (terakhir '.\Carbon\Carbon::createFromTimestamp($lastPoll)->diffForHumans().')' : '' }}, sehingga MikroTik tidak dipolling & alert offline tidak terkirim.
    Tambahkan cron: <code class="mono">* * * * * cd {{ base_path() }} &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>
  </div>
@endunless

<div class="summary" id="summary"></div>
<div class="section-title">🖥️ Server Ubuntu (Lokal &amp; VPS) <span class="count" id="c-srv"></span></div>
<div class="grid" id="servers"></div>
<div class="section-title">📶 MikroTik Cabang <span class="count" id="c-mt"></span></div>
<div class="grid" id="mikrotiks"></div>

<div class="section-title">🔔 Kejadian Terbaru <a class="small" href="{{ route('admin.events') }}" style="font-weight:400">lihat semua →</a></div>
<div class="panel">
  @forelse ($events as $e)
    @if ($loop->first)<ul class="events">@endif
    <li><span class="t">{{ $e->created_at->format('d M H:i') }}</span><span class="lv {{ $e->level }}">{{ strtoupper($e->level) }}</span><span><b>{{ $e->subject }}</b> — {{ $e->message }}</span></li>
    @if ($loop->last)</ul>@endif
  @empty
    <div class="muted">Belum ada kejadian.</div>
  @endforelse
</div>
@endsection
@push('scripts')
<script>
const srvUrl = @json(url('admin/servers')), mtUrl = @json(url('admin/mikrotiks'));
function render(d) {
  document.getElementById('summary').innerHTML = NM.summary(d.summary);
  document.getElementById('servers').innerHTML = d.servers.length ? d.servers.map((c) => NM.serverCard(c, srvUrl + '/' + c.id)).join('') : `<div class="empty">Belum ada server. <a href="${srvUrl}/create">Tambah server</a></div>`;
  document.getElementById('mikrotiks').innerHTML = d.mikrotiks.length ? d.mikrotiks.map((c) => NM.mikrotikCard(c, mtUrl + '/' + c.id)).join('') : `<div class="empty">Belum ada MikroTik. <a href="${mtUrl}/create">Tambah MikroTik</a></div>`;
  document.getElementById('c-srv').textContent = d.servers.length + ' server';
  document.getElementById('c-mt').textContent = d.mikrotiks.length + ' router';
}
render(@json($overview));
setInterval(async () => { try { render(await (await fetch(@json(route('admin.status', absolute: false)), { headers: { Accept: 'application/json' } })).json()); } catch (e) {} }, 15000);
</script>
@endpush
