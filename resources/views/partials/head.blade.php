@php $v = @filemtime(public_path('assets/netmon.css')) . @filemtime(public_path('assets/netmon.js')); @endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>
  // pasang tema sebelum halaman digambar (tidak berkedip)
  (function () {
    var t = localStorage.getItem('nm-theme') || (window.matchMedia && matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
    document.documentElement.dataset.theme = t;
  })();
</script>
<link rel="stylesheet" href="{{ asset('assets/netmon.css') }}?v={{ $v }}">
<script src="{{ asset('assets/netmon.js') }}?v={{ $v }}"></script>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📡</text></svg>">
