@extends('layouts.admin')
@section('title', 'Log Kejadian')
@section('content')
<div class="pagehead"><h1>Log Kejadian</h1></div>
<div class="panel">
  @if ($events->isEmpty())
    <div class="muted">Belum ada kejadian.</div>
  @else
  <ul class="events">
    @foreach ($events as $e)
      <li><span class="t">{{ $e->created_at->format('d M Y H:i:s') }}</span><span class="lv {{ $e->level }}">{{ strtoupper($e->level) }}</span><span><b>{{ $e->subject }}</b> — {{ $e->message }}</span></li>
    @endforeach
  </ul>
  @endif
</div>
@if ($events->hasPages())
  <div style="display:flex;gap:8px">
    @if ($events->previousPageUrl())<a class="btn sm" href="{{ $events->previousPageUrl() }}">← Sebelumnya</a>@endif
    <span class="muted small" style="align-self:center">Halaman {{ $events->currentPage() }} / {{ $events->lastPage() }}</span>
    @if ($events->nextPageUrl())<a class="btn sm" href="{{ $events->nextPageUrl() }}">Berikutnya →</a>@endif
  </div>
@endif
@endsection
