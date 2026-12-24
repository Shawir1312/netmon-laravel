@extends('layouts.admin')
@section('title', 'MikroTik Cabang')
@section('content')
<div class="pagehead"><h1>MikroTik Cabang</h1><div class="spacer"></div><a class="btn primary" href="{{ route('admin.mikrotiks.create') }}">+ Tambah MikroTik</a></div>
<div class="panel table-wrap">
@if ($mikrotiks->isEmpty())
  <div class="empty">Belum ada MikroTik. Tambahkan router cabang dengan IP, port API & user read-only.</div>
@else
<table>
  <thead><tr><th>Nama</th><th>Cabang</th><th>Alamat API</th><th>Status</th><th>CPU</th><th>RAM</th><th>WAN</th><th>Board / Versi</th><th>Publik</th><th></th></tr></thead>
  <tbody>
  @foreach ($mikrotiks as $m)
    @php $c = \App\Services\Health::mikrotikCard($m); @endphp
    <tr>
      <td><a href="{{ route('admin.mikrotiks.show', $m) }}"><b>{{ $m->name }}</b></a></td>
      <td>{{ $m->branch }}</td>
      <td class="mono small">{{ $m->host }}:{{ $m->port }}{{ $m->use_tls ? ' (SSL)' : '' }}</td>
      <td><span class="badge {{ $c['status'] }}">{{ ['online'=>'Online','warning'=>'Peringatan','offline'=>'Offline','pending'=>'Menunggu','disabled'=>'Nonaktif'][$c['status']] }}</span></td>
      <td>{{ $c['cpu'] !== null ? $c['cpu'].'%' : '-' }}</td>
      <td>{{ $c['mem'] !== null ? $c['mem'].'%' : '-' }}</td>
      <td>@if ($c['wan'])<span class="dot {{ $c['wan']['running'] ? 'up' : 'down' }}"></span> {{ $c['wan']['name'] }}@else - @endif</td>
      <td class="small muted">{{ $c['board'] }} {{ $c['version'] }}</td>
      <td>{{ $m->is_public ? '✔' : '—' }}</td>
      <td style="white-space:nowrap"><a class="btn sm" href="{{ route('admin.mikrotiks.edit', $m) }}">Edit</a></td>
    </tr>
  @endforeach
  </tbody>
</table>
@endif
</div>
<div class="panel">
  <h2>Persiapan di MikroTik</h2>
  <p class="muted">Buat user khusus <b>read-only</b> dan aktifkan service API di setiap router cabang (Terminal / Winbox):</p>
  <pre class="code mono">/user group add name=monitor policy=read,api,test,!write,!policy,!sensitive,!ftp,!reboot,!winbox,!web,!sniff,!romon,!password
/user add name=netmon group=monitor password=PasswordKuat123
/ip service set api disabled=no port=8728 address={{ request()->server('SERVER_ADDR') ?: 'IP-dashboard' }}/32</pre>
  <p class="muted small">Policy <b>test</b> diperlukan agar router bisa melakukan ping ke internet ({{ \App\Models\Setting::get('ping_target') }}). Untuk user yang sudah ada: <span class="mono">/user group set monitor policy=read,api,test</span></p>
  <p class="muted small">Ganti <i>address</i> dengan IP publik / IP VPN server dashboard agar port API hanya bisa diakses dari dashboard. Jika router cabang di belakang NAT, gunakan VPN (WireGuard/L2TP/SSTP) ke kantor pusat atau port-forward. Untuk API-SSL gunakan port 8729 dan centang "Gunakan API-SSL".</p>
</div>
@endsection
