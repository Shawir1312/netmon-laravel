@extends('layouts.admin')
@section('title', 'Server Ubuntu')
@section('content')
<div class="pagehead"><h1>Server Ubuntu</h1><div class="spacer"></div><a class="btn primary" href="{{ route('admin.servers.create') }}">+ Tambah Server</a></div>
<div class="panel table-wrap">
@if ($servers->isEmpty())
  <div class="empty">Belum ada server. Tambahkan server lokal atau VPS, lalu pasang agent dengan satu perintah.</div>
@else
<table>
  <thead><tr><th>Nama</th><th>Jenis</th><th>Lokasi</th><th>Host</th><th>Status</th><th>CPU</th><th>RAM</th><th>Laporan terakhir</th><th>Publik</th><th></th></tr></thead>
  <tbody>
  @foreach ($servers as $s)
    @php $c = \App\Services\Health::serverCard($s); @endphp
    <tr>
      <td><a href="{{ route('admin.servers.show', $s) }}"><b>{{ $s->name }}</b></a></td>
      <td><span class="tag">{{ $s->type === 'vps' ? 'VPS' : 'Lokal' }}</span></td>
      <td>{{ $s->location }}</td>
      <td class="mono small">{{ $s->host ?: ($s->last_data['ip'] ?? '-') }}</td>
      <td><span class="badge {{ $c['status'] }}">{{ ['online'=>'Online','warning'=>'Peringatan','offline'=>'Offline','pending'=>'Menunggu','disabled'=>'Nonaktif'][$c['status']] }}</span></td>
      <td>{{ $c['cpu'] !== null ? $c['cpu'].'%' : '-' }}</td>
      <td>{{ $c['mem'] !== null ? $c['mem'].'%' : '-' }}</td>
      <td class="muted small">{{ $s->last_seen?->diffForHumans() ?? 'belum pernah' }}</td>
      <td>{{ $s->is_public ? '✔' : '—' }}</td>
      <td style="white-space:nowrap"><a class="btn sm" href="{{ route('admin.servers.edit', $s) }}">Edit</a></td>
    </tr>
  @endforeach
  </tbody>
</table>
@endif
</div>
@endsection
