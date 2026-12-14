@php $v = substr(md5(@filemtime(public_path('assets/netmon.css')) . @filemtime(public_path('assets/netmon.js')) . @filemtime(public_path('assets/icons.js'))), 0, 8); @endphp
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
<script src="{{ asset('assets/vendor/chart.umd.min.js') }}"></script>
<script src="{{ asset('assets/icons.js') }}?v={{ $v }}"></script>
<script src="{{ asset('assets/netmon.js') }}?v={{ $v }}"></script>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%234f7cff' stroke-width='2.2' stroke-linecap='round'><path d='M22 12h-4l-3 9L9 3l-3 9H2'/></svg>">
