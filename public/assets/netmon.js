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

  function spark(values, color = 'var(--accent)') {
    const v = (values || []).map((x) => (x == null ? null : Number(x)));
    if (v.filter((x) => x != null).length < 2) return '';
    const w = 300, h = 34, n = v.length;
    let d = '', started = false;
    v.forEach((y, i) => {
      if (y == null) { started = false; return; }
      const X = (i / (n - 1)) * w, Y = h - 2 - (Math.min(100, y) / 100) * (h - 4);
      d += (started ? 'L' : 'M') + X.toFixed(1) + ',' + Y.toFixed(1); started = true;
    });
    return `<svg class="spark" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none"><path d="${d}" fill="none" style="stroke:${color}" stroke-width="1.5" vector-effect="non-scaling-stroke"/></svg>`;
  }

  function issues(c) {
    const list = (c.issues || []).filter((i) => i.key !== 'pending');
    return list.length ? `<div class="issues">⚠ ${list.map((i) => esc(i.msg)).join(' · ')}</div>` : '';
  }

  const stat = (k, v, cls = '') => `<div class="stat ${cls}"><div class="k">${k}</div><div class="v">${v}</div></div>`;
  const pctCls = (p, w = 80, b = 90) => (p == null ? '' : p >= b ? 'bad' : p >= w ? 'warn' : '');
  const foot = (left, ts) => `<div class="foot"><span>${left}</span><span>⟳ ${ago(ts)}</span></div>`;

  function serverCard(c, href) {
    const tag = href ? 'a' : 'div';
    const svc = (c.services || []).length ? `<div class="svc">${c.services.map((s) => `<span class="${s.state === 'active' ? '' : 'down'}">${s.state === 'active' ? '●' : '✖'} ${esc(s.name)}</span>`).join('')}</div>` : '';
    const disks = (c.disks || []).length > 1
      ? `<div class="disks">${c.disks.map((d) => meter('💾 ' + esc(d.mount), d.pct, `${d.pct ?? '-'}% · ${bytes(d.used)}/${bytes(d.total)}`)).join('')}</div>`
      : '';
    const d0 = (c.disks || [])[0];
    const load = c.load ? `${Number(c.load[0]).toFixed(2)} <small>${c.load.slice(1).map((x) => Number(x).toFixed(1)).join(' ')}</small>` : '-';
    const loadCls = c.load && c.cores ? pctCls((c.load[0] / c.cores) * 100, 80, 120) : '';
    return `<${tag} class="card ${c.status}" ${href ? `href="${href}"` : ''}>
      <div class="head"><div style="flex:1;min-width:0"><div class="title">${c.type === 'vps' ? '☁️' : '🖥️'} ${esc(c.name)}</div>
        <div class="sub"><span class="tag">${c.type === 'vps' ? 'VPS' : 'Lokal'}</span> ${esc(c.location || '')} ${c.host ? '· <span class="mono">' + esc(c.host) + '</span>' : ''}</div></div>
        <span class="badge ${c.status}">${STATUS[c.status] || c.status}</span></div>
      <div class="meters">
        ${meter('CPU', c.cpu, c.cpu == null ? '-' : `${c.cpu}%${c.cores ? ' · ' + c.cores + ' core' : ''}`)}
        ${meter('RAM', c.mem, c.mem == null ? '-' : `${c.mem}% · ${bytes(c.mem_used)}/${bytes(c.mem_total)}`)}
        ${(c.disks || []).length <= 1 ? meter('Disk', c.disk, d0 ? `${c.disk}% · ${bytes(d0.used)}/${bytes(d0.total)}` : '-') : ''}
        ${c.swap_total ? meter('Swap', c.swap, `${c.swap ?? 0}%`) : ''}
      </div>${disks}
      <div class="stats">
        ${stat('⬇ Download', bps(c.rx))}${stat('⬆ Upload', bps(c.tx))}${stat('Load 1/5/15', load, loadCls)}
        ${stat('Uptime', uptime(c.uptime))}${stat('Suhu', c.temp != null ? c.temp + '°C' : '-', pctCls(c.temp, 65, 75))}${stat('Proses / TCP', `${c.procs ?? '-'} <small>/ ${c.tcp ?? '-'}</small>`)}
      </div>
      ${svc}${spark(c.spark)}${issues(c)}
      ${foot(esc([c.os, c.kernel].filter(Boolean).join(' · ') || c.hostname || ''), c.last_seen)}
    </${tag}>`;
  }

  function mikrotikCard(c, href) {
    const tag = href ? 'a' : 'div';
    const w = c.wan;
    return `<${tag} class="card ${c.status}" ${href ? `href="${href}"` : ''}>
      <div class="head"><div style="flex:1;min-width:0"><div class="title">📶 ${esc(c.name)}</div>
        <div class="sub"><span class="tag">MikroTik</span> ${esc(c.branch || '')} ${c.identity ? '· ' + esc(c.identity) : ''} ${c.host ? '· <span class="mono">' + esc(c.host) + '</span>' : ''}</div></div>
        <span class="badge ${c.status}">${STATUS[c.status] || c.status}</span></div>
      <div class="meters">
        ${meter('CPU', c.cpu, c.cpu == null ? '-' : `${c.cpu}%${c.cpu_count ? ' · ' + c.cpu_count + ' core' : ''}`)}
        ${meter('RAM', c.mem, c.mem == null ? '-' : `${c.mem}% · ${bytes(c.mem_used)}/${bytes(c.mem_total)}`)}
        ${meter('HDD', c.hdd)}
      </div>
      <div class="stats">
        ${stat('WAN ' + (w ? esc(w.name) : ''), w ? (w.running ? '● UP' : '✖ DOWN') : '-', w ? (w.running ? 'good' : 'bad') : '')}
        ${stat('⬇ Download', bps(w && w.rx_bps))}${stat('⬆ Upload', bps(w && w.tx_bps))}
        ${stat('PPP aktif', c.ppp ?? '-')}${stat('Hotspot', c.hotspot ?? '-')}${stat('DHCP lease', c.dhcp ?? '-')}
        ${stat('Uptime', uptime(c.uptime))}${stat('Suhu / Volt', `${c.temp != null ? c.temp + '°C' : '-'} <small>${c.voltage != null ? c.voltage + 'V' : ''}</small>`, pctCls(c.temp, 65, 75))}
        ${stat('Interface / API', `${c.if_total ? c.if_up + '/' + c.if_total + ' up' : '-'} <small>${c.latency != null ? c.latency + 'ms' : ''}</small>`)}
      </div>
      ${spark(c.spark, 'var(--tx)')}${issues(c)}
      ${foot(esc([c.board, c.version ? 'ROS ' + c.version : ''].filter(Boolean).join(' · ')), c.last_seen)}
    </${tag}>`;
  }

  const mini = (p) => `<span class="mini"><i class="${lvl(p)}" style="width:${Math.min(100, p ?? 0)}%"></i></span>${p == null ? '-' : p + '%'}`;
  const svcInfo = (list) => {
    if (!list || !list.length) return '-';
    const down = list.filter((s) => s.state !== 'active');
    return down.length ? `<span style="color:var(--bad)">✖ ${down.map((s) => esc(s.name)).join(', ')}</span>` : `<span style="color:var(--ok)">✔ ${list.length} service</span>`;
  };
  function table(servers, mikrotiks) {
    const rows = [
      ...servers.map((c) => `<tr class="${c.status}"><td><span class="badge ${c.status}">${STATUS[c.status]}</span></td><td><b>${esc(c.name)}</b></td><td>${c.type === 'vps' ? 'VPS' : 'Server Lokal'}</td><td>${esc(c.location || '')}</td>
        <td>${mini(c.cpu)}</td><td>${mini(c.mem)}</td><td>${mini(c.disk)}</td><td class="num">${c.load ? c.load[0] : '-'}</td><td class="num">${c.temp != null ? c.temp + '°' : '-'}</td>
        <td class="num">${bps(c.rx)}</td><td class="num">${bps(c.tx)}</td><td class="num">${uptime(c.uptime)}</td><td>${svcInfo(c.services)}</td><td class="muted">${ago(c.last_seen)}</td></tr>`),
      ...mikrotiks.map((c) => `<tr class="${c.status}"><td><span class="badge ${c.status}">${STATUS[c.status]}</span></td><td><b>${esc(c.name)}</b></td><td>MikroTik</td><td>${esc(c.branch || '')}</td>
        <td>${mini(c.cpu)}</td><td>${mini(c.mem)}</td><td>${mini(c.hdd)}</td><td class="num">${c.wan ? (c.wan.running ? '<span style="color:var(--ok)">UP</span>' : '<span style="color:var(--bad)">DOWN</span>') : '-'}</td><td class="num">${c.temp != null ? c.temp + '°' : '-'}</td>
        <td class="num">${bps(c.wan && c.wan.rx_bps)}</td><td class="num">${bps(c.wan && c.wan.tx_bps)}</td><td class="num">${uptime(c.uptime)}</td><td>PPP ${c.ppp ?? '-'} · DHCP ${c.dhcp ?? '-'}</td><td class="muted">${ago(c.last_seen)}</td></tr>`),
    ];
    return `<div class="panel table-wrap" style="padding:6px 8px"><table class="dense"><thead><tr><th>Status</th><th>Nama</th><th>Jenis</th><th>Lokasi</th><th>CPU</th><th>RAM</th><th>Disk</th><th>Load/WAN</th><th>Suhu</th><th>⬇ RX</th><th>⬆ TX</th><th>Uptime</th><th>Service / Info</th><th>Update</th></tr></thead><tbody>${rows.join('')}</tbody></table></div>`;
  }

  function healthbar(s) {
    if (!s.total) return '';
    const seg = (n, c) => (n ? `<i style="width:${(n / s.total) * 100}%;background:var(${c})"></i>` : '');
    return `<div class="healthbar" title="Online ${s.online} · Peringatan ${s.warning} · Offline ${s.offline}">${seg(s.online, '--ok')}${seg(s.warning, '--warn')}${seg(s.offline, '--bad')}${seg(s.pending, '--idle')}</div>`;
  }

  /* Tema light/dark: tersimpan di localStorage, default ikut sistem */
  function setTheme(t) {
    document.documentElement.dataset.theme = t;
    localStorage.setItem('nm-theme', t);
    document.querySelectorAll('[data-theme-btn]').forEach((b) => (b.textContent = t === 'light' ? '🌙 Dark' : '☀️ Light'));
    window.dispatchEvent(new Event('nm-theme'));
  }
  function themeButtons() {
    const cur = document.documentElement.dataset.theme || 'dark';
    document.querySelectorAll('[data-theme-btn]').forEach((b) => {
      b.textContent = cur === 'light' ? '🌙 Dark' : '☀️ Light';
      b.onclick = (e) => { e.preventDefault(); setTheme((document.documentElement.dataset.theme || 'dark') === 'light' ? 'dark' : 'light'); };
    });
  }
  document.addEventListener('DOMContentLoaded', themeButtons);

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
      g += `<line x1="${pl}" x2="${W - pr}" y1="${y}" y2="${y}" style="stroke:var(--grid)"/><text x="${pl - 6}" y="${y + 4}" style="fill:var(--axis)" font-size="11" text-anchor="end">${fmt(v)}</text>`;
    }
    for (let i = 0; i <= 5; i++) {
      const t = t0 + ((t1 - t0) / 5) * i, d = new Date(t * 1000);
      const lbl = (t1 - t0 > 86400 ? d.getDate() + '/' + (d.getMonth() + 1) + ' ' : '') + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
      g += `<text x="${X(t)}" y="${H - 6}" style="fill:var(--axis)" font-size="11" text-anchor="${i === 0 ? 'start' : i === 5 ? 'end' : 'middle'}">${lbl}</text>`;
    }
    for (const s of series) {
      let d = '', on = false;
      s.values.forEach((v, i) => { if (v == null) { on = false; return; } d += (on ? 'L' : 'M') + X(ts[i]).toFixed(1) + ',' + Y(v).toFixed(1); on = true; });
      g += `<path d="${d}" fill="none" style="stroke:${s.color}" stroke-width="1.8"/>`;
    }
    el.innerHTML = `<div class="legend">${series.map((s) => `<span><i style="background:${s.color}"></i>${esc(s.name)}</span>`).join('')}</div><svg class="chart" viewBox="0 0 ${W} ${H}">${g}</svg>`;
  }

  function clock(el) {
    const tick = () => { el.textContent = new Date().toLocaleString('id-ID', { weekday: 'long', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }); };
    tick(); setInterval(tick, 1000);
  }

  return { esc, bytes, bps, uptime, ago, serverCard, mikrotikCard, table, summary, healthbar, lineChart, clock, STATUS, meter, setTheme };
})();
