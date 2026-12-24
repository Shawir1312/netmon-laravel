/* NetMon - helper front-end (Chart.js dimuat lokal dari /assets/vendor) */
const NM = (() => {
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const bytes = (b, suf = '') => {
    if (b == null) return '-';
    const u = ['B', 'KB', 'MB', 'GB', 'TB']; let i = 0; b = Number(b);
    while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
    return (i ? b.toFixed(b < 10 ? 1 : 0) : Math.round(b)) + ' ' + u[i] + suf;
  };
  const bps = (v) => {
    if (v == null) return '-';
    const u = ['bps', 'Kbps', 'Mbps', 'Gbps']; let i = 0; v = Number(v);
    while (v >= 1000 && i < u.length - 1) { v /= 1000; i++; }
    return (i ? v.toFixed(v < 10 ? 2 : v < 100 ? 1 : 0) : Math.round(v)) + ' ' + u[i];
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
  const hm = (ts, withDate) => {
    const d = new Date(ts * 1000);
    return (withDate ? d.getDate() + '/' + (d.getMonth() + 1) + ' ' : '') + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
  };
  const STATUS = { online: 'Online', warning: 'Peringatan', offline: 'Offline', pending: 'Menunggu', disabled: 'Nonaktif' };
  const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
  const icon = (n, s = 16) => `<svg class="ic" xmlns="http://www.w3.org/2000/svg" width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${(window.NMI || {})[n] || ''}</svg>`;
  const lvl = (p, w = 80, b = 90) => (p == null ? '' : p >= b ? 'bad' : p >= w ? 'warn' : '');
  const lvlColor = (p, base) => (p == null ? 'var(--idle)' : base === 'good' ? (p >= 99 ? 'var(--ok)' : p >= 90 ? 'var(--warn)' : 'var(--bad)') : p >= 90 ? 'var(--bad)' : p >= 80 ? 'var(--warn)' : base);
  const meter = (label, p, text) => `<div class="meter"><span class="muted">${label}</span><div class="bar"><i class="${lvl(p)}" style="width:${Math.min(100, p ?? 0)}%"></i></div><span class="val">${text ?? (p == null ? '-' : p + '%')}</span></div>`;

  /* ---------------- Update DOM tanpa menggambar ulang (morph) ----------------
     Elemen lama dipertahankan sehingga transisi CSS (ring, bar) berjalan halus
     dan angka yang berubah diberi efek kilat singkat. */
  function flash(node) {
    const el = node.nodeType === 3 ? node.parentElement : node;
    const t = el && el.closest('.v, .val, .gv b, .uk b, .n, td.num, .rs');
    if (!t) return;
    t.classList.remove('nm-flash'); void t.offsetWidth; t.classList.add('nm-flash');
  }
  function syncAttrs(a, b) {
    for (const { name } of [...a.attributes]) if (!b.hasAttribute(name)) a.removeAttribute(name);
    for (const { name, value } of [...b.attributes]) if (a.getAttribute(name) !== value) a.setAttribute(name, value);
  }
  const keyOf = (n) => (n.nodeType === 1 ? n.getAttribute('data-key') : null);
  function morphChildren(a, b) {
    const old = [...a.childNodes], neu = [...b.childNodes];
    const keyed = new Map(old.filter(keyOf).map((n) => [keyOf(n), n]));
    let i = 0;
    neu.forEach((nb) => {
      let na = keyOf(nb) ? keyed.get(keyOf(nb)) : old[i];
      if (na && keyOf(nb) && na !== a.childNodes[i]) a.insertBefore(na, a.childNodes[i] || null);
      na = a.childNodes[i];
      if (!na) { a.appendChild(nb); }
      else if (na.nodeType !== nb.nodeType || na.nodeName !== nb.nodeName || keyOf(na) !== keyOf(nb)) { a.replaceChild(nb, na); }
      else morph(na, nb);
      i++;
    });
    while (a.childNodes.length > neu.length) a.removeChild(a.lastChild);
  }
  function morph(a, b) {
    if (a.nodeType === 3 || a.nodeType === 8) { if (a.nodeValue !== b.nodeValue) { a.nodeValue = b.nodeValue; flash(a); } return; }
    if (a.tagName === 'CANVAS') return; // grafik dikelola Chart.js
    syncAttrs(a, b);
    morphChildren(a, b);
  }
  /** Ganti isi elemen dengan HTML baru, hanya bagian yang berubah. */
  function patch(el, html) {
    if (!el) return;
    if (!el.firstChild) { el.innerHTML = html; return; }
    const t = document.createElement(el.tagName === 'TBODY' ? 'tbody' : 'div');
    t.innerHTML = html;
    morphChildren(el, t);
  }

  /* ring meter SVG (dipakai di kartu) */
  function ring(p, label, sub, base = 'var(--accent)') {
    const r = 30, c = 2 * Math.PI * r, v = Math.max(0, Math.min(100, p ?? 0));
    return `<div class="ring"><svg viewBox="0 0 72 72"><circle cx="36" cy="36" r="${r}" fill="none" style="stroke:var(--panel2)" stroke-width="7"/>
      <circle cx="36" cy="36" r="${r}" fill="none" style="stroke:${lvlColor(p, base)}" stroke-width="7" stroke-linecap="round" stroke-dasharray="${(v / 100) * c} ${c}" transform="rotate(-90 36 36)"/>
      <text x="36" y="40" text-anchor="middle" style="fill:var(--text);font-weight:800;font-size:14px">${p == null ? '–' : Math.round(p) + '%'}</text></svg>
      <div class="rl">${label}</div><div class="rs">${sub || '&nbsp;'}</div></div>`;
  }

  function spark(values, color = 'var(--accent)') {
    const v = (values || []).map((x) => (x == null ? null : Number(x)));
    if (v.filter((x) => x != null).length < 2) return '';
    const w = 300, h = 36, n = v.length;
    let d = '', started = false, first = null, lastX = 0;
    v.forEach((y, i) => {
      if (y == null) { started = false; return; }
      const X = (i / (n - 1)) * w, Y = h - 2 - (Math.min(100, y) / 100) * (h - 4);
      if (first == null) first = X;
      d += (started ? 'L' : 'M') + X.toFixed(1) + ',' + Y.toFixed(1); started = true; lastX = X;
    });
    return `<svg class="spark" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none"><path d="${d}L${lastX},${h}L${first},${h}Z" style="fill:${color};opacity:.12"/><path d="${d}" fill="none" style="stroke:${color}" stroke-width="1.6" vector-effect="non-scaling-stroke"/></svg>`;
  }

  const issues = (c) => {
    const list = (c.issues || []).filter((i) => i.key !== 'pending');
    return list.length ? `<div class="issues">${icon('triangle-alert', 14)}<span>${list.map((i) => esc(i.msg)).join(' · ')}</span></div>` : '';
  };
  const stat = (k, v, cls = '') => `<div class="stat ${cls}"><div class="k">${k}</div><div class="v">${v}</div></div>`;
  const pctCls = (p, w = 80, b = 90) => (p == null ? '' : p >= b ? 'bad' : p >= w ? 'warn' : '');
  const foot = (left, ts) => `<div class="foot"><span>${left}</span><span>${icon('refresh-cw', 11)} ${ago(ts)}</span></div>`;
  const head = (c, ic, sub) => `<div class="head"><div class="dev-ic">${icon(ic, 19)}</div><div style="flex:1;min-width:0"><div class="title">${esc(c.name)}</div><div class="sub">${sub}</div></div><span class="badge ${c.status}">${STATUS[c.status] || c.status}</span></div>`;

  /* ---------------- Spesifikasi hardware server ---------------- */
  const cpuName = (m) => String(m || '').replace(/\((R|TM|tm|r)\)/g, '').replace(/\bCPU\b/g, '').replace(/\s+Processor\b/g, '').replace(/\s*@\s*[\d.]+\s*GHz/i, '').replace(/\s{2,}/g, ' ').trim();
  const ghz = (mhz) => (mhz ? (mhz / 1000).toFixed(2).replace(/0$/, '') + ' GHz' : '');
  function cpuSpec(c) {
    const h = (c.hw && c.hw.cpu) || {};
    const t = h.threads || c.cores;
    const virt = c.hw && c.hw.virt && c.hw.virt.virtual;
    const topo = h.cores && t && h.cores !== t ? `${h.cores} core / ${t} thread` : t ? `${t} ${virt ? 'vCPU' : 'thread'}` : '';
    return { name: cpuName(h.model || c.cpu_model) || '-', topo, freq: ghz(h.max_mhz || h.mhz), sockets: h.sockets, cache: h.cache, arch: h.arch, threads: t };
  }
  function diskSpec(c) {
    const b = (c.hw && c.hw.blk) || [];
    return b.map((x) => `${esc(x.name)} ${bytes(x.size)}${x.type ? ' ' + esc(x.type) : ''}`).join(', ');
  }
  function loadBars(c) {
    if (!c.load) return '';
    const t = cpuSpec(c).threads || 1;
    return `<div class="loadbars">${['1m', '5m', '15m'].map((k, i) => {
      const v = Number(c.load[i] ?? 0), p = Math.round((v / t) * 100);
      return `<div class="lb"><span>${k}</span><b>${v.toFixed(2)}</b><div class="bar"><i class="${p >= 120 ? 'bad' : p >= 80 ? 'warn' : ''}" style="width:${Math.min(100, p)}%"></i></div><em>${p}%</em></div>`;
    }).join('')}</div>`;
  }
  function specBlock(c) {
    const p = cpuSpec(c), m = (c.hw && c.hw.mem) || null;
    const ram = c.mem_total ? `${bytes(c.mem_total)}${m && m.available ? ` <small>· pakai ${bytes(c.mem_used)} · cache ${bytes((m.cached || 0) + (m.buffers || 0))} · bebas ${bytes(m.available)}</small>` : ` <small>· pakai ${bytes(c.mem_used)}</small>`}` : '-';
    const virt = c.hw && c.hw.virt && c.hw.virt.virtual ? `<span class="tag">${esc(c.hw.virt.platform && c.hw.virt.platform.length < 28 ? c.hw.virt.platform : 'Virtual')}</span>` : '';
    const disk = diskSpec(c) || ((c.disks || []).length ? c.disks.map((d) => `${bytes(d.total)} <small>(${esc(d.mount)})</small>`).join(', ') : '-');
    return `<div class="spec">
      <div><span>${icon('cpu', 13)} Prosesor</span><b title="${esc(p.name)}">${esc(p.name)}</b><small>${[p.topo, p.freq].filter(Boolean).join(' @ ')} ${virt}</small></div>
      <div><span>${icon('memory-stick', 13)} RAM</span><b>${ram}</b></div>
      <div><span>${icon('hard-drive', 13)} Disk</span><b title="${disk.replace(/<[^>]+>/g, '')}">${disk}</b></div>
      <div><span>${icon('gauge', 13)} Load</span>${loadBars(c) || '<b>-</b>'}</div>
    </div>`;
  }

  /* ping ke internet dari perangkat itu sendiri */
  const pingCls = (p) => (!p || p.loss == null ? '' : p.loss >= 100 ? 'bad' : p.loss >= 20 || (p.avg ?? 0) >= 150 ? 'warn' : 'good');
  const pingTxt = (p) => (!p ? '-' : p.error ? `<small>${/permission/i.test(p.error) ? 'butuh policy test' : 'gagal: ' + esc(p.error)}</small>` : p.loss >= 100 ? 'PUTUS' : p.avg != null ? `${Math.round(p.avg)} ms${p.loss ? `<small> ${Math.round(p.loss)}% loss</small>` : ''}` : '-');
  const pingStat = (c) => {
    let v = pingTxt(c.ping);
    if (!c.ping && c.status !== 'pending') v = c.kind === 'server' ? '<small>update agent v1.3</small>' : '<small>menunggu poll</small>';
    return stat(`Ping ${c.ping && c.ping.target ? esc(c.ping.target) : 'internet'}`, v, c.ping && c.ping.error ? 'warn' : pingCls(c.ping));
  };
  const svcBad = (c) => (c.services || []).some((x) => x.state !== 'active');
  const svcCount = (c) => ((c.services || []).length ? `${c.services.filter((x) => x.state === 'active').length}<small>/${c.services.length} aktif</small>` : '-');
  function serverCard(c, href) {
    const tag = href ? 'a' : 'div';
    const svc = (c.services || []).length ? `<div class="svc">${c.services.map((s) => `<span class="${s.state === 'active' ? '' : 'down'}">${s.state === 'active' ? '●' : '✖'} ${esc(s.name)}</span>`).join('')}</div>` : '';
    const d0 = (c.disks || [])[0];
    const disks = (c.disks || []).length > 1 ? `<div class="disks">${c.disks.map((d) => meter(esc(d.mount), d.pct, `${d.pct ?? '-'}% · ${bytes(d.total)}`)).join('')}</div>` : '';
    const sub = `<span class="tag">${c.type === 'vps' ? 'VPS' : 'LOKAL'}</span> ${esc(c.location || '')}${c.host ? ' · <span class="mono">' + esc(c.host) + '</span>' : ''}`;
    return `<${tag} class="card ${c.status}" data-key="s${c.id}" ${href ? `href="${href}"` : ''}>
      ${head(c, c.type === 'vps' ? 'cloud' : 'server', sub)}
      <div class="rings">
        ${ring(c.cpu, 'CPU', c.cores ? c.cores + ' core' : '', 'var(--cpu)')}
        ${ring(c.mem, 'RAM', c.mem_total ? bytes(c.mem_used) + '/' + bytes(c.mem_total) : '', 'var(--mem)')}
        ${ring(c.disk, 'Disk', d0 ? bytes(d0.used) + '/' + bytes(d0.total) : '', 'var(--disk)')}
      </div>${specBlock(c)}${disks}
      <div class="stats">
        ${stat('⬇ RX', bps(c.rx), 'rx')}${stat('⬆ TX', bps(c.tx), 'tx')}${stat('Disk R/W', c.disk_r != null ? `${bytes(c.disk_r)}<small>/${bytes(c.disk_w)}</small>` : '-')}
        ${stat('Suhu', c.temp != null ? c.temp + '°C' : '-', pctCls(c.temp, 65, 75))}${stat('Swap', c.swap_total ? `${c.swap ?? 0}%<small> ${bytes(c.swap_total)}</small>` : '-', pctCls(c.swap, 50, 80))}${stat('Uptime', uptime(c.uptime))}
        ${c.type === 'vps' ? stat('Proses', c.procs ?? '-') : pingStat(c)}${stat('TCP conn', c.tcp ?? '-')}${stat('Service', svcCount(c), svcBad(c) ? 'bad' : '')}
      </div>
      ${svc}${spark(c.spark, 'var(--cpu)')}${issues(c)}
      ${foot(esc([c.os, c.kernel].filter(Boolean).join(' · ') || c.hostname || ''), c.last_seen)}
    </${tag}>`;
  }

  function mikrotikCard(c, href) {
    const tag = href ? 'a' : 'div';
    const w = c.wan;
    const sub = `<span class="tag">MIKROTIK</span> ${esc(c.branch || '')}${c.identity ? ' · ' + esc(c.identity) : ''}${c.host ? ' · <span class="mono">' + esc(c.host) + '</span>' : ''}`;
    return `<${tag} class="card ${c.status}" data-key="m${c.id}" ${href ? `href="${href}"` : ''}>
      ${head(c, 'router', sub)}
      <div class="rings">
        ${ring(c.cpu, 'CPU', c.cpu_count ? c.cpu_count + ' core' : '', 'var(--cpu)')}
        ${ring(c.mem, 'RAM', c.mem_total ? bytes(c.mem_used) + '/' + bytes(c.mem_total) : '', 'var(--mem)')}
        ${ring(c.hdd, 'HDD', '', 'var(--disk)')}
      </div>
      <div class="stats">
        ${stat('WAN ' + (w ? esc(w.name) : ''), w ? (w.running ? '● UP' : '✖ DOWN') : '-', w ? (w.running ? 'good' : 'bad') : '')}
        ${stat('⬇ RX', bps(w && w.rx_bps), 'rx')}${stat('⬆ TX', bps(w && w.tx_bps), 'tx')}
        ${stat('PPPoE online', c.ppp != null ? `${c.ppp}${c.ppp_secrets ? `<small>/${c.ppp_secrets}</small>` : ''}` : '-', c.ppp_offline ? 'warnv' : '')}${stat('Hotspot aktif', c.hotspot != null ? `${c.hotspot}${c.hotspot_users ? `<small>/${c.hotspot_users}</small>` : ''}` : '-')}${stat('DHCP lease', c.dhcp ?? '-')}
        ${pingStat(c)}${stat('Suhu / Volt', `${c.temp != null ? c.temp + '°' : '-'} <small>${c.voltage != null ? c.voltage + 'V' : ''}</small>`, pctCls(c.temp, 65, 75))}${stat('Interface', c.if_total ? `${c.if_up}<small>/${c.if_total} up</small>` : '-')}
      </div>
      ${spark(c.spark, 'var(--mem)')}${issues(c)}
      ${foot(esc([c.board, c.version ? 'ROS ' + c.version : '', c.uptime != null ? 'up ' + uptime(c.uptime) : ''].filter(Boolean).join(' · ')), c.last_seen)}
    </${tag}>`;
  }

  const mini = (p) => `<span class="mini"><i class="${lvl(p)}" style="width:${Math.min(100, p ?? 0)}%"></i></span>${p == null ? '-' : p + '%'}`;
  const svcInfo = (list) => {
    if (!list || !list.length) return '-';
    const down = list.filter((s) => s.state !== 'active');
    return down.length ? `<span style="color:var(--bad)">✖ ${down.map((s) => esc(s.name)).join(', ')}</span>` : `<span style="color:var(--ok)">✔ ${list.length} service</span>`;
  };
  function table(servers, mikrotiks, hrefFn) {
    const nm = (c) => hrefFn ? `<a href="${hrefFn(c)}"><b>${esc(c.name)}</b></a>` : `<b>${esc(c.name)}</b>`;
    const rows = [
      ...servers.map((c) => `<tr class="${c.status}"><td><span class="badge ${c.status}">${STATUS[c.status]}</span></td><td>${nm(c)}</td><td>${c.type === 'vps' ? 'VPS' : 'Server Lokal'}</td><td>${esc(c.location || '')}</td>
        <td>${mini(c.cpu)}</td><td>${mini(c.mem)}</td><td>${mini(c.disk)}</td><td class="num">${c.load ? Number(c.load[0]).toFixed(2) : '-'}</td><td class="num">${c.temp != null ? c.temp + '°' : '-'}</td>
        <td class="num">${bps(c.rx)}</td><td class="num">${bps(c.tx)}</td><td class="num">${uptime(c.uptime)}</td><td>${svcInfo(c.services)}</td><td class="muted">${ago(c.last_seen)}</td></tr>`),
      ...mikrotiks.map((c) => `<tr class="${c.status}"><td><span class="badge ${c.status}">${STATUS[c.status]}</span></td><td>${nm(c)}</td><td>MikroTik</td><td>${esc(c.branch || '')}</td>
        <td>${mini(c.cpu)}</td><td>${mini(c.mem)}</td><td>${mini(c.hdd)}</td><td class="num">${c.wan ? (c.wan.running ? '<span style="color:var(--ok)">WAN UP</span>' : '<span style="color:var(--bad)">WAN DOWN</span>') : '-'}</td><td class="num">${c.temp != null ? c.temp + '°' : '-'}</td>
        <td class="num">${bps(c.wan && c.wan.rx_bps)}</td><td class="num">${bps(c.wan && c.wan.tx_bps)}</td><td class="num">${uptime(c.uptime)}</td><td>PPP ${c.ppp ?? '-'} · DHCP ${c.dhcp ?? '-'} · ping ${c.ping && c.ping.avg != null ? Math.round(c.ping.avg) + 'ms' : '-'}</td><td class="muted">${ago(c.last_seen)}</td></tr>`),
    ];
    return `<div class="panel table-wrap" style="padding:6px 10px"><table class="dense"><thead><tr><th>Status</th><th>Nama</th><th>Jenis</th><th>Lokasi</th><th>CPU</th><th>RAM</th><th>Disk</th><th>Load / WAN</th><th>Suhu</th><th>⬇ RX</th><th>⬆ TX</th><th>Uptime</th><th>Service / Info</th><th>Update</th></tr></thead><tbody>${rows.join('')}</tbody></table></div>`;
  }

  /* ---------------- KPI ---------------- */
  function kpi(label, value, ic, cls = '', sub = '', pct = null) {
    return `<div class="kpi ${cls}"><div class="k">${label}</div><div class="kpi-ic">${icon(ic, 18)}</div><div class="v">${value}</div>${sub ? `<div class="s">${sub}</div>` : ''}<div class="line"><i style="width:${pct == null ? 100 : Math.max(2, Math.min(100, pct))}%"></i></div></div>`;
  }
  function kpis(o) {
    const s = o.summary, t = s.total || 1;
    return kpi('Total Perangkat', s.total, 'layout-grid', 'info', `${o.servers.length} server · ${o.mikrotiks.length} MikroTik`)
      + kpi('Online', s.online, 'circle-check', 'ok', `${s.pending} menunggu data`, (s.online / t) * 100)
      + kpi('Peringatan', s.warning, 'triangle-alert', s.warning ? 'warn' : '', 'melewati ambang batas', (s.warning / t) * 100)
      + kpi('Offline', s.offline, 'circle-x', s.offline ? 'bad' : '', 'tidak dapat dihubungi', (s.offline / t) * 100)
      + kpi(`Ping ${esc(s.ping_target || 'internet')}`, s.ping_avg != null ? Math.round(s.ping_avg) + '<small>ms</small>' : '-', 'zap', s.ping_down ? 'bad' : 'lat',
          s.ping_count ? (s.ping_down ? `${s.ping_down} perangkat internet putus` : `rata-rata ${s.ping_count} perangkat · loss maks ${Math.round(s.ping_loss ?? 0)}%`) : 'dari MikroTik & server lokal', s.ping_avg != null ? Math.min(100, s.ping_avg / 2) : 0)
      + kpi('Trafik WAN', `<span style="font-size:20px">⬇ ${bps(s.wan_rx)}</span>`, 'activity', 'info', `⬆ ${bps(s.wan_tx)} · total semua cabang`);
  }

  /* ---------------- Chart.js ---------------- */
  const charts = new Set();
  function baseOpts(yFmt, max) {
    const grid = css('--grid'), axis = css('--axis');
    return {
      responsive: true, maintainAspectRatio: false, animation: { duration: 300 },
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: { backgroundColor: css('--panel2'), titleColor: css('--text'), bodyColor: css('--text'), borderColor: css('--line2'), borderWidth: 1, padding: 10,
          callbacks: { label: (c) => ` ${c.dataset.label}: ${c.parsed.y == null ? '-' : yFmt(c.parsed.y)}` } },
      },
      scales: {
        x: { grid: { color: grid, drawTicks: false }, border: { display: false }, ticks: { color: axis, maxTicksLimit: 8, maxRotation: 0, font: { size: 10.5 }, padding: 6 } },
        y: { min: 0, max, grid: { color: grid, drawTicks: false }, border: { display: false }, ticks: { color: axis, maxTicksLimit: 5, font: { size: 10.5 }, padding: 8, callback: (v) => yFmt(v) } },
      },
      elements: { point: { radius: 0, hoverRadius: 4 }, line: { tension: 0.35, borderWidth: 1.8 } },
    };
  }
  function grad(ctx, color) {
    const g = ctx.createLinearGradient(0, 0, 0, ctx.canvas.clientHeight || 200);
    g.addColorStop(0, color + '55'); g.addColorStop(1, color + '00');
    return g;
  }
  const resolve = (c) => (c.startsWith('var(') ? css(c.slice(4, -1)) : c);
  /** area(canvas, ts[], [{label,color,data}], {fmt,max,dates}) */
  function area(canvas, ts, sets, o = {}) {
    if (!window.Chart) return null;
    const span = ts.length > 1 ? ts[ts.length - 1] - ts[0] : 0;
    const labels = ts.map((t) => hm(t, o.dates ?? span > 86400 * 1.5));
    const ctx = canvas.getContext('2d');
    const has = sets.some((s) => (s.data || []).some((v) => v != null));
    const old = Chart.getChart(canvas);
    if (old && old._nm && old._nm.kind === 'area' && old.data.datasets.length === sets.length && !o.fresh) {
      // perbarui di tempat: tanpa kedip / animasi ulang dari nol
      old.data.labels = labels;
      sets.forEach((s, i) => { old.data.datasets[i].data = s.data; old.data.datasets[i].label = s.label; });
      old.options.scales.x.display = has; old.options.scales.y.display = has;
      if (canvas.parentElement) canvas.parentElement.classList.toggle('nodata', !has);
      old._nm = { ts, sets, o, kind: 'area' };
      old.update('none');
      return old;
    }
    if (old) old.destroy();
    const ch = new Chart(ctx, {
      type: 'line',
      data: { labels, datasets: sets.map((s) => { const col = resolve(s.color); return { label: s.label, data: s.data, borderColor: col, backgroundColor: grad(ctx, col), fill: s.fill ?? true, spanGaps: true }; }) },
      options: baseOpts(o.fmt || ((v) => v), o.max),
    });
    if (canvas.parentElement) canvas.parentElement.classList.toggle('nodata', !has);
    if (!has) { ch.options.scales.x.display = false; ch.options.scales.y.display = false; ch.update('none'); }
    ch._nm = { ts, sets, o, kind: 'area' }; charts.add(ch);
    return ch;
  }
  /** gauge(canvas, pct, color, semi) */
  function gauge(canvas, p, color, semi = false) {
    if (!window.Chart) return null;
    const v = Math.max(0, Math.min(100, p ?? 0));
    const old = Chart.getChart(canvas);
    if (old && old._nm && old._nm.kind === 'gauge' && !gauge.fresh) {
      const ds = old.data.datasets[0];
      if (ds.data[0] !== v || old._nm.p !== p) {
        ds.data = [v, 100 - v]; ds.backgroundColor = [resolve(lvlColor(p, color)), css('--panel2')]; ds.borderRadius = v > 0 && v < 100 ? 8 : 0;
        old._nm = { p, color, semi, kind: 'gauge' };
        old.update(); // animasi halus dari nilai lama ke baru
      }
      return old;
    }
    if (old) old.destroy();
    const ch = new Chart(canvas.getContext('2d'), {
      type: 'doughnut',
      data: { datasets: [{ data: [v, 100 - v], backgroundColor: [resolve(lvlColor(p, color)), css('--panel2')], borderWidth: 0, borderRadius: v > 0 && v < 100 ? 8 : 0 }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: semi ? '78%' : '80%', rotation: semi ? -90 : -135, circumference: semi ? 180 : 270, animation: { duration: 500 }, plugins: { legend: { display: false }, tooltip: { enabled: false } } },
    });
    ch._nm = { p, color, semi, kind: 'gauge' }; charts.add(ch);
    return ch;
  }
  // gambar ulang semua grafik saat tema berubah
  window.addEventListener('nm-theme', () => {
    for (const ch of [...charts]) {
      if (!ch.canvas || !ch.canvas.isConnected) { charts.delete(ch); continue; }
      const m = ch._nm, cv = ch.canvas; charts.delete(ch); ch.destroy();
      if (m.kind === 'area') area(cv, m.ts, m.sets, m.o); else gauge(cv, m.p, m.color, m.semi);
    }
  });

  /* ---------------- Ringkasan status per kelompok ---------------- */
  function breakdown(b) {
    const names = { local: ['Server Lokal', 'server'], vps: ['VPS', 'cloud'], mikrotik: ['MikroTik Cabang', 'router'] };
    return Object.entries(b).map(([k, v]) => {
      const t = v.total || 1, seg = (n, c) => (n ? `<i style="width:${(n / t) * 100}%;background:var(${c})" title="${n}"></i>` : '');
      return `<div class="sbar"><span>${icon(names[k][1], 14)} ${names[k][0]}</span><div class="bar">${seg(v.online, '--ok')}${seg(v.warning, '--warn')}${seg(v.offline, '--bad')}${seg(v.pending, '--idle')}</div><span class="n">${v.total}</span></div>`;
    }).join('') + `<div class="legend" style="justify-content:flex-start;margin-top:14px"><span><i style="background:var(--ok)"></i>Online</span><span><i style="background:var(--warn)"></i>Peringatan</span><span><i style="background:var(--bad)"></i>Offline</span><span><i style="background:var(--idle)"></i>Menunggu</span></div>`;
  }
  function problems(list) {
    if (!list.length) return `<div class="empty" style="padding:30px">${icon('circle-check', 22)}<div style="margin-top:6px">Tidak ada masalah aktif</div></div>`;
    return `<ul class="plist">${list.map((p) => `<li><span class="sev ${p.status}">${p.status === 'offline' ? 'Down' : 'Warn'}</span><div><div class="nm">${esc(p.name)} <span class="g">${esc(p.group || '')}</span></div><div class="g">${esc(p.msg)}</div></div></li>`).join('')}</ul>`;
  }
  function events(list) {
    return list.map((e) => `<li><span class="t">${new Date(e.created_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span class="lv ${e.level}">${e.level.toUpperCase()}</span><span><b>${esc(e.subject)}</b> — ${esc(e.message)}</span></li>`).join('');
  }

  /**
   * Render overview lengkap ke elemen yang punya data-nm="..." di dalam root.
   * opts: { href: (card) => url|null, view: 'card'|'table', filter: 'all'|'problem' }
   */
  function dashboard(root, d, opts = {}) {
    const $ = (k) => root.querySelector(`[data-nm="${k}"]`);
    const s = d.summary;
    if ($('kpis')) patch($('kpis'), kpis(d));
    if ($('avail')) {
      const cv = $('avail').querySelector('canvas');
      gauge(cv, s.availability, 'good', true);
      patch($('avail').querySelector('.gv'), `<div><b>${s.availability == null ? '–' : s.availability + '%'}</b><span>${s.up} / ${s.monitored} online</span></div>`);
    }
    if ($('breakdown')) patch($('breakdown'), breakdown(d.breakdown));
    if ($('problems')) patch($('problems'), problems(d.problems || []));
    if ($('problems-count')) $('problems-count').textContent = (d.problems || []).length;
    if (d.trend && $('trend-traffic')) {
      const t = d.trend.mikrotik;
      area($('trend-traffic'), t.map((r) => r[0]), [{ label: 'Download (RX)', color: 'var(--rx)', data: t.map((r) => r[2]) }, { label: 'Upload (TX)', color: 'var(--tx)', data: t.map((r) => r[3]) }], { fmt: bps });
    }
    if (d.trend && $('trend-cpu')) {
      const a = d.trend.server, b = d.trend.mikrotik, l = d.trend.local || [];
      const ts = [...new Set([...a.map((r) => r[0]), ...b.map((r) => r[0]), ...l.map((r) => r[0])])].sort((x, y) => x - y);
      const pick = (arr, i) => { const m = new Map(arr.map((r) => [r[0], r[i]])); return ts.map((t) => m.get(t) ?? null); };
      const pb = pick(b, 4), pl = pick(l, 4);
      const ping = ts.map((_, i) => { const v = [pb[i], pl[i]].filter((x) => x != null); return v.length ? Math.round((v.reduce((x, y) => x + y, 0) / v.length) * 10) / 10 : null; });
      area($('trend-cpu'), ts, [{ label: 'CPU Server', color: 'var(--cpu)', data: pick(a, 1) }, { label: 'CPU MikroTik', color: 'var(--mem)', data: pick(b, 1) }, { label: 'Ping (ms)', color: 'var(--lat)', data: ping, fill: false }], { fmt: (v) => Math.round(v) });
    }
    if ($('events')) {
      const ev = d.events || [];
      patch($('events'), ev.length ? `<ul class="events">${events(ev)}</ul>` : '<div class="muted">Belum ada kejadian.</div>');
    }
    if ($('devices')) {
      const rank = { offline: 0, warning: 1, pending: 2, online: 3, disabled: 4 };
      const sort = (a) => [...a].sort((x, y) => rank[x.status] - rank[y.status] || x.name.localeCompare(y.name));
      const keep = (a) => (opts.filter === 'problem' ? a.filter((x) => x.status === 'offline' || x.status === 'warning') : a);
      const local = keep(sort(d.servers.filter((x) => x.type !== 'vps'))), vps = keep(sort(d.servers.filter((x) => x.type === 'vps'))), mt = keep(sort(d.mikrotiks));
      const href = opts.href || (() => null);
      const sec = (ic, title, items, fn) => items.length ? `<section class="dsec" data-key="sec-${ic}" style="--n:${items.length}"><div class="section-title"><span class="bar-l"></span>${icon(ic, 17)} ${title} <span class="count">${items.length} perangkat</span></div><div class="grid">${items.map((c) => fn(c, href(c))).join('')}</div></section>` : '';
      let html;
      if (!s.total) html = `<div class="empty-big">${icon('monitor', 28)}<div style="margin-top:8px">Belum ada perangkat yang ditampilkan.</div><div class="small">${opts.emptyHint || ''}</div></div>`;
      else if (!local.length && !vps.length && !mt.length) html = `<div class="empty-big">${icon('circle-check', 28)}<div style="margin-top:8px">Tidak ada perangkat bermasalah.</div></div>`;
      else if (opts.view === 'table') html = `<div style="margin-top:20px">${table([...local, ...vps], mt, opts.href)}</div>`;
      else html = `<div class="dsecs">${sec('server', 'Server Lokal', local, serverCard) + sec('cloud', 'VPS', vps, serverCard) + sec('router', 'MikroTik Cabang', mt, mikrotikCard)}</div>`;
      patch($('devices'), html);
    }
  }

  /* ---------------- Tema ---------------- */
  function setTheme(t) {
    document.documentElement.dataset.theme = t;
    localStorage.setItem('nm-theme', t);
    themeButtons();
    window.dispatchEvent(new Event('nm-theme'));
  }
  function themeButtons() {
    const cur = document.documentElement.dataset.theme || 'dark';
    document.querySelectorAll('[data-theme-btn]').forEach((b) => {
      b.innerHTML = cur === 'light' ? `${icon('moon', 15)}<span>Dark</span>` : `${icon('sun', 15)}<span>Light</span>`;
      b.onclick = (e) => { e.preventDefault(); setTheme((document.documentElement.dataset.theme || 'dark') === 'light' ? 'dark' : 'light'); };
    });
  }
  document.addEventListener('DOMContentLoaded', themeButtons);

  function clock(el) {
    const tick = () => { el.textContent = new Date().toLocaleString('id-ID', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }); };
    tick(); setInterval(tick, 1000);
  }
  /* indikator LIVE: update latar belakang tanpa memuat ulang halaman */
  function live(opts) {
    const { load, sec, pill, ago: agoEl } = opts;
    let lastOk = 0, timer = null, busy = false;
    const run = async () => {
      if (busy) return; busy = true;
      if (pill) pill.classList.add('sync');
      try { await load(); lastOk = Date.now(); if (pill) pill.classList.remove('err'); } catch (e) { console.error(e); if (pill) pill.classList.add('err'); }
      busy = false;
      if (pill) setTimeout(() => pill.classList.remove('sync'), 400);
    };
    const schedule = () => { clearInterval(timer); timer = setInterval(() => { if (!document.hidden) run(); }, sec * 1000); };
    setInterval(() => { if (agoEl) agoEl.textContent = lastOk ? Math.round((Date.now() - lastOk) / 1000) + ' dtk lalu' : 'memuat…'; }, 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { run(); schedule(); } });
    run(); schedule();
    return { run };
  }
  /* progress bar hitung mundur refresh */
  function countdown(bar, label, sec) {
    let left = sec;
    const tick = () => { left = left <= 0 ? sec : left - 1; if (bar) bar.style.width = ((sec - left) / sec) * 100 + '%'; if (label) label.textContent = left + ' dtk'; };
    return { reset: () => { left = sec; tick(); }, start: () => setInterval(tick, 1000) };
  }

  return { live, patch, pingTxt, pingCls, cpuSpec, cpuName, loadBars, esc, bytes, bps, uptime, ago, hm, icon, css, serverCard, mikrotikCard, table, kpis, dashboard, area, gauge, ring, clock, countdown, STATUS, meter, setTheme };
})();
