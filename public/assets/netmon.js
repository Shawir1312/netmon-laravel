/* NetMon - helper front-end (tanpa dependensi) */
const NM = (() => {
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const bytes = (b) => {
    if (b == null) return '-';
    const u = ['B', 'KB', 'MB', 'GB', 'TB']; let i = 0; b = Number(b);
    while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
    return (i ? b.toFixed(b < 10 ? 1 : 0) : b) + ' ' + u[i];
  };
  const bps = (v) => {
    if (v == null) return '-';
    const u = ['bps', 'Kbps', 'Mbps', 'Gbps']; let i = 0; v = Number(v);
    while (v >= 1000 && i < u.length - 1) { v /= 1000; i++; }
    return v.toFixed(v < 10 && i ? 1 : 0) + ' ' + u[i];
  };
  const uptime = (s) => {
    if (s == null) return '-';
    const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
    return d ? `${d} hari ${h} jam` : h ? `${h} jam ${m} mnt` : `${m} mnt`;
  };
  const ago = (ts) => {
    if (!ts) return 'belum pernah';
    const s = Math.max(0, Math.round(Date.now() / 1000 - ts));
    return s < 60 ? `${s} dtk lalu` : s < 3600 ? `${Math.floor(s / 60)} mnt lalu` : s < 86400 ? `${Math.floor(s / 3600)} jam lalu` : `${Math.floor(s / 86400)} hari lalu`;
  };
  const STATUS = { online: 'Online', warning: 'Peringatan', offline: 'Offline', pending: 'Menunggu', disabled: 'Nonaktif' };
  const lvl = (p, w = 80, b = 90) => (p == null ? '' : p >= b ? 'bad' : p >= w ? 'warn' : '');
  const meter = (label, p, text) => `<div class="meter"><span class="muted">${label}</span><div class="bar"><i class="${lvl(p)}" style="width:${Math.min(100, p ?? 0)}%"></i></div><span class="val">${text ?? (p == null ? '-' : p + '%')}</span></div>`;

  function spark(values, color = '#3b82f6') {
    const v = (values || []).map((x) => (x == null ? null : Number(x)));
    if (v.filter((x) => x != null).length < 2) return '';
    const w = 300, h = 34, n = v.length;
    let d = '', started = false;
    v.forEach((y, i) => {
      if (y == null) { started = false; return; }
      const X = (i / (n - 1)) * w, Y = h - 2 - (Math.min(100, y) / 100) * (h - 4);
      d += (started ? 'L' : 'M') + X.toFixed(1) + ',' + Y.toFixed(1); started = true;
    });
    return `<svg class="spark" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none"><path d="${d}" fill="none" stroke="${color}" stroke-width="1.5" vector-effect="non-scaling-stroke"/></svg>`;
  }

  function issues(c) {
    const list = (c.issues || []).filter((i) => i.key !== 'pending');
    return list.length ? `<div class="issues">⚠ ${list.map((i) => esc(i.msg)).join(' · ')}</div>` : '';
  }

  function serverCard(c, href) {
    const tag = href ? 'a' : 'div';
    const svc = (c.services || []).length ? `<div class="svc">${c.services.map((s) => `<span class="${s.state === 'active' ? '' : 'down'}">${esc(s.name)}</span>`).join('')}</div>` : '';
    return `<${tag} class="card ${c.status}" ${href ? `href="${href}"` : ''}>
      <div class="head"><div style="flex:1;min-width:0"><div class="title">${esc(c.name)}</div>
        <div class="sub">${c.type === 'vps' ? '<span class="tag">VPS</span>' : '<span class="tag">Lokal</span>'} ${esc(c.location || '')} ${c.host ? '· <span class="mono">' + esc(c.host) + '</span>' : ''}</div></div>
        <span class="badge ${c.status}">${STATUS[c.status] || c.status}</span></div>
      <div class="meters">${meter('CPU', c.cpu)}${meter('RAM', c.mem)}${meter('Disk', c.disk)}</div>
      <div class="kv"><span>Up <b>${uptime(c.uptime)}</b></span><span>Load <b>${c.load ? c.load[0] : '-'}</b></span>
        <span>↓ <b>${bps(c.rx)}</b></span><span>↑ <b>${bps(c.tx)}</b></span>${c.temp != null ? `<span>🌡 <b>${c.temp}°C</b></span>` : ''}</div>
      ${svc}${spark(c.spark)}${issues(c)}
      <div class="sub" style="margin-top:6px">${[esc(c.os || ''), 'update ' + ago(c.last_seen)].filter(Boolean).join(' · ')}</div>
    </${tag}>`;
  }

  function mikrotikCard(c, href) {
    const tag = href ? 'a' : 'div';
    const wan = c.wan ? `<span>WAN <b>${esc(c.wan.name)}</b> <span class="dot ${c.wan.running ? 'up' : 'down'}"></span></span><span>↓ <b>${bps(c.wan.rx_bps)}</b></span><span>↑ <b>${bps(c.wan.tx_bps)}</b></span>` : '';
    const extra = [c.ppp != null ? `<span>PPP <b>${c.ppp}</b></span>` : '', c.hotspot != null ? `<span>Hotspot <b>${c.hotspot}</b></span>` : '', c.dhcp != null ? `<span>DHCP <b>${c.dhcp}</b></span>` : ''].join('');
    return `<${tag} class="card ${c.status}" ${href ? `href="${href}"` : ''}>
      <div class="head"><div style="flex:1;min-width:0"><div class="title">${esc(c.name)}</div>
        <div class="sub"><span class="tag">MikroTik</span> ${esc(c.branch || '')} ${c.host ? '· <span class="mono">' + esc(c.host) + '</span>' : ''}</div></div>
        <span class="badge ${c.status}">${STATUS[c.status] || c.status}</span></div>
      <div class="meters">${meter('CPU', c.cpu)}${meter('RAM', c.mem)}</div>
      <div class="kv">${wan}</div>
      <div class="kv" style="margin-top:4px"><span>Up <b>${uptime(c.uptime)}</b></span>${c.latency != null ? `<span>API <b>${c.latency} ms</b></span>` : ''}${c.temp != null ? `<span>🌡 <b>${c.temp}°C</b></span>` : ''}${extra}</div>
      ${spark(c.spark, '#a78bfa')}${issues(c)}
      <div class="sub" style="margin-top:6px">${[esc([c.board, c.version].filter(Boolean).join(' · ')), 'update ' + ago(c.last_seen)].filter(Boolean).join(' · ')}</div>
    </${tag}>`;
  }

  function summary(s) {
    return `<div class="sum"><div class="k">Total</div><div class="v">${s.total}</div></div>
      <div class="sum ok"><div class="k">Online</div><div class="v">${s.online}</div></div>
      <div class="sum warn"><div class="k">Peringatan</div><div class="v">${s.warning}</div></div>
      <div class="sum bad"><div class="k">Offline</div><div class="v">${s.offline}</div></div>
      <div class="sum idle"><div class="k">Menunggu</div><div class="v">${s.pending}</div></div>`;
  }

  /* Grafik garis SVG sederhana. series: [{name,color,values:[...]}], ts: [unix...] */
  function lineChart(el, ts, series, { max = null, fmt = (v) => v } = {}) {
    const W = el.clientWidth || 600, H = 220, pl = 58, pr = 10, pt = 10, pb = 24;
    const all = series.flatMap((s) => s.values).filter((v) => v != null);
    if (ts.length < 2 || !all.length) { el.innerHTML = '<div class="empty">Belum ada data riwayat</div>'; return; }
    const ymax = max ?? Math.max(1, ...all) * 1.1;
    const t0 = ts[0], t1 = ts[ts.length - 1] || t0 + 1;
    const X = (t) => pl + ((t - t0) / (t1 - t0 || 1)) * (W - pl - pr);
    const Y = (v) => pt + (1 - v / ymax) * (H - pt - pb);
    let g = '';
    for (let i = 0; i <= 4; i++) {
      const v = (ymax / 4) * i, y = Y(v);
      g += `<line x1="${pl}" x2="${W - pr}" y1="${y}" y2="${y}" stroke="#22304f"/><text x="${pl - 6}" y="${y + 4}" fill="#8b9abb" font-size="11" text-anchor="end">${fmt(v)}</text>`;
    }
    for (let i = 0; i <= 5; i++) {
      const t = t0 + ((t1 - t0) / 5) * i, d = new Date(t * 1000);
      const lbl = (t1 - t0 > 86400 ? d.getDate() + '/' + (d.getMonth() + 1) + ' ' : '') + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
      g += `<text x="${X(t)}" y="${H - 6}" fill="#8b9abb" font-size="11" text-anchor="${i === 0 ? 'start' : i === 5 ? 'end' : 'middle'}">${lbl}</text>`;
    }
    for (const s of series) {
      let d = '', on = false;
      s.values.forEach((v, i) => { if (v == null) { on = false; return; } d += (on ? 'L' : 'M') + X(ts[i]).toFixed(1) + ',' + Y(v).toFixed(1); on = true; });
      g += `<path d="${d}" fill="none" stroke="${s.color}" stroke-width="1.8"/>`;
    }
    el.innerHTML = `<div class="legend">${series.map((s) => `<span><i style="background:${s.color}"></i>${esc(s.name)}</span>`).join('')}</div><svg class="chart" viewBox="0 0 ${W} ${H}">${g}</svg>`;
  }

  function clock(el) {
    const tick = () => { el.textContent = new Date().toLocaleString('id-ID', { weekday: 'long', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }); };
    tick(); setInterval(tick, 1000);
  }

  return { esc, bytes, bps, uptime, ago, serverCard, mikrotikCard, summary, lineChart, clock, STATUS, meter };
})();
