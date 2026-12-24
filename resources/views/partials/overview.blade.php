{{-- Kerangka overview: diisi oleh NM.dashboard() dari JSON status --}}
<div class="kpis" data-nm="kpis"></div>

<div class="g3">
  <div class="panel">
    <div class="ph"><x-icon name="heart-pulse" /><span class="t">Availability</span></div>
    <div class="gauge semi" data-nm="avail"><canvas></canvas><div class="gv"></div></div>
    <div class="gauge-sub">perangkat aktif yang online</div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="layout-grid" /><span class="t">Status per Kelompok</span></div>
    <div data-nm="breakdown"></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="triangle-alert" /><span class="t">Masalah Aktif</span><span class="r" data-nm="problems-count"></span></div>
    <div data-nm="problems"></div>
  </div>
</div>

<div class="g2">
  <div class="panel">
    <div class="ph"><x-icon name="activity" /><span class="t">Trafik WAN Semua Cabang (24 jam)</span></div>
    <div class="legend"><span><i style="background:var(--rx)"></i>Download (RX)</span><span><i style="background:var(--tx)"></i>Upload (TX)</span></div>
    <div class="chartbox"><canvas data-nm="trend-traffic"></canvas></div>
  </div>
  <div class="panel">
    <div class="ph"><x-icon name="cpu" /><span class="t">CPU Rata-rata &amp; Ping Internet (24 jam)</span></div>
    <div class="legend"><span><i style="background:var(--cpu)"></i>CPU Server %</span><span><i style="background:var(--mem)"></i>CPU MikroTik %</span><span><i style="background:var(--lat)"></i>Ping ms (MikroTik &amp; server lokal)</span></div>
    <div class="chartbox"><canvas data-nm="trend-cpu"></canvas></div>
  </div>
</div>
