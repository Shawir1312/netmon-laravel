<?php

namespace App\Services;

use App\Models\MetricHistory;
use App\Models\Mikrotik;
use App\Models\Server;
use App\Models\Setting;

/** Menilai status kesehatan server & MikroTik berdasarkan ambang batas di Pengaturan. */
class Health
{
    public static function pct($used, $total): ?float
    {
        return $total > 0 ? round($used / $total * 100, 1) : null;
    }

    /** @return array{status:string, issues:array<int,array{key:string,msg:string,soft?:bool}>} */
    public static function server(Server $s): array
    {
        $d = $s->last_data;
        $issues = [];
        if (! $s->enabled) return ['status' => 'disabled', 'issues' => []];
        if (! $s->last_seen || ! $d) return ['status' => 'pending', 'issues' => [['key' => 'pending', 'msg' => 'Menunggu data agent']]];
        if ($s->last_seen->diffInSeconds(now(), true) > Setting::num('offline_after')) {
            return ['status' => 'offline', 'issues' => [['key' => 'offline', 'msg' => 'Agent tidak melapor sejak '.$s->last_seen->diffForHumans()]]];
        }
        if (($d['cpu'] ?? null) !== null && $d['cpu'] >= Setting::num('warn_cpu')) $issues[] = ['key' => 'cpu', 'msg' => "CPU tinggi {$d['cpu']}%"];
        $mem = self::pct($d['mem_used'] ?? 0, $d['mem_total'] ?? 0);
        if ($mem !== null && $mem >= Setting::num('warn_mem')) $issues[] = ['key' => 'mem', 'msg' => "RAM tinggi {$mem}%"];
        foreach ($d['disks'] ?? [] as $disk) {
            $p = self::pct($disk['used'], $disk['total']);
            if ($p !== null && $p >= Setting::num('warn_disk')) $issues[] = ['key' => 'disk:'.$disk['mount'], 'msg' => "Disk {$disk['mount']} {$p}%"];
        }
        if (($d['temp'] ?? null) !== null && $d['temp'] >= Setting::num('warn_temp')) $issues[] = ['key' => 'temp', 'msg' => "Suhu {$d['temp']}°C"];
        foreach ($d['services'] ?? [] as $sv) {
            if ($sv['state'] !== 'active') $issues[] = ['key' => 'svc:'.$sv['name'], 'msg' => "Service {$sv['name']} {$sv['state']}"];
        }
        if (! empty($d['reboot_required'])) $issues[] = ['key' => 'reboot', 'msg' => 'Perlu reboot (update kernel)', 'soft' => true];
        if ($s->type !== 'vps') self::pingIssues($d['ping'] ?? null, $issues);

        $hard = array_filter($issues, fn ($i) => empty($i['soft']));
        return ['status' => $hard ? 'warning' : 'online', 'issues' => $issues];
    }

    public static function mikrotik(Mikrotik $m): array
    {
        $d = $m->last_data;
        $issues = [];
        if (! $m->enabled) return ['status' => 'disabled', 'issues' => []];
        if ($m->last_error) return ['status' => 'offline', 'issues' => [['key' => 'offline', 'msg' => 'Router tidak dapat dihubungi: '.$m->last_error]]];
        if (! $d) return ['status' => 'pending', 'issues' => [['key' => 'pending', 'msg' => 'Menunggu polling pertama']]];
        if ($m->last_poll && $m->last_poll->diffInSeconds(now(), true) > max(Setting::num('offline_after'), Setting::num('poll_interval') * 4)) {
            return ['status' => 'offline', 'issues' => [['key' => 'offline', 'msg' => 'Polling berhenti (cek scheduler/cron)']]];
        }
        if (($d['cpu'] ?? null) !== null && $d['cpu'] >= Setting::num('warn_cpu')) $issues[] = ['key' => 'cpu', 'msg' => "CPU tinggi {$d['cpu']}%"];
        $mem = self::pct($d['mem_total'] - $d['mem_free'], $d['mem_total']);
        if ($mem !== null && $mem >= Setting::num('warn_mem')) $issues[] = ['key' => 'mem', 'msg' => "RAM tinggi {$mem}%"];
        if (($d['temperature'] ?? null) !== null && $d['temperature'] >= Setting::num('warn_temp')) $issues[] = ['key' => 'temp', 'msg' => "Suhu {$d['temperature']}°C"];
        if (! empty($d['wan']) && $d['wan']['running'] === false) $issues[] = ['key' => 'wan', 'msg' => "WAN {$d['wan']['name']} down"];
        self::pingIssues($d['ping'] ?? null, $issues);

        return ['status' => $issues ? 'warning' : 'online', 'issues' => $issues];
    }

    /** Peringatan kualitas internet dari hasil ping perangkat itu sendiri. */
    private static function pingIssues(?array $p, array &$issues): void
    {
        if (! $p || ($p['loss'] ?? null) === null) return;
        $t = $p['target'] ?? 'internet';
        if ($p['loss'] >= 100) {
            $issues[] = ['key' => 'ping', 'msg' => "Internet putus: ping ke {$t} gagal (100% loss)"];
        } elseif ($p['loss'] >= Setting::num('warn_loss')) {
            $issues[] = ['key' => 'ping', 'msg' => "Packet loss {$p['loss']}% ke {$t}"];
        } elseif (($p['avg'] ?? null) !== null && $p['avg'] >= Setting::num('warn_ping')) {
            $issues[] = ['key' => 'ping', 'msg' => "Ping ke {$t} tinggi {$p['avg']} ms"];
        }
    }

    /** Ringkasan untuk kartu (dipakai halaman publik & admin). */
    public static function serverCard(Server $s, bool $public = false): array
    {
        $ev = self::server($s);
        $d = $s->last_data ?? [];
        $disk = collect($d['disks'] ?? [])->map(fn ($x) => self::pct($x['used'], $x['total']))->max();
        return [
            'id' => $s->id, 'kind' => 'server', 'name' => $s->name, 'type' => $s->type,
            'location' => $s->location, 'host' => $public ? null : $s->host,
            'status' => $ev['status'], 'issues' => $ev['issues'],
            'hostname' => $d['hostname'] ?? null, 'os' => $d['os'] ?? null,
            'uptime' => $d['uptime'] ?? null, 'cpu' => $d['cpu'] ?? null, 'cores' => $d['cores'] ?? null,
            'load' => $d['load'] ?? null,
            'mem' => self::pct($d['mem_used'] ?? 0, $d['mem_total'] ?? 0), 'mem_total' => $d['mem_total'] ?? null,
            'disk' => $disk, 'temp' => $d['temp'] ?? null,
            'rx' => $d['net_rx'] ?? null, 'tx' => $d['net_tx'] ?? null,
            'services' => $d['services'] ?? [],
            'mem_used' => $d['mem_used'] ?? null,
            'swap' => self::pct($d['swap_used'] ?? 0, $d['swap_total'] ?? 0), 'swap_total' => $d['swap_total'] ?? null,
            'disks' => collect($d['disks'] ?? [])->map(fn ($x) => ['mount' => $x['mount'], 'total' => $x['total'], 'used' => $x['used'], 'pct' => self::pct($x['used'], $x['total'])])->values()->all(),
            'procs' => $d['procs'] ?? null, 'tcp' => $d['tcp_conn'] ?? null,
            'disk_r' => $d['disk_read'] ?? null, 'disk_w' => $d['disk_write'] ?? null,
            'ips' => $public ? [] : ($d['ips'] ?? []), 'agent' => $d['agent_version'] ?? null,
            'kernel' => $d['kernel'] ?? null, 'cpu_model' => $d['cpu_model'] ?? null,
            'reboot' => ! empty($d['reboot_required']),
            'hw' => $d['hw'] ?? null,
            'ping' => $s->type === 'vps' ? null : ($d['ping'] ?? null),
            'last_seen' => $s->last_seen?->timestamp,
        ];
    }

    public static function mikrotikCard(Mikrotik $m, bool $public = false): array
    {
        $ev = self::mikrotik($m);
        $d = $m->last_data ?? [];
        return [
            'id' => $m->id, 'kind' => 'mikrotik', 'name' => $m->name, 'branch' => $m->branch,
            'host' => $public ? null : $m->host,
            'status' => $ev['status'], 'issues' => $ev['issues'],
            'identity' => $d['identity'] ?? null, 'board' => $d['board'] ?? null, 'version' => $d['version'] ?? null,
            'uptime' => $d['uptime'] ?? null, 'cpu' => $d['cpu'] ?? null,
            'mem' => isset($d['mem_total']) ? self::pct($d['mem_total'] - $d['mem_free'], $d['mem_total']) : null,
            'temp' => $d['temperature'] ?? null, 'latency' => $d['latency'] ?? null,
            'wan' => $d['wan'] ?? null,
            'ppp' => $d['ppp_active'] ?? null, 'hotspot' => $d['hotspot_active'] ?? null, 'dhcp' => $d['dhcp_leases'] ?? null,
            'ppp_secrets' => $d['ppp_secrets'] ?? null, 'ppp_offline' => $d['ppp_offline'] ?? null, 'hotspot_users' => $d['hotspot_users'] ?? null,
            'cpu_count' => $d['cpu_count'] ?? null, 'arch' => $d['arch'] ?? null,
            'mem_total' => $d['mem_total'] ?? null, 'mem_used' => isset($d['mem_total']) ? $d['mem_total'] - $d['mem_free'] : null,
            'hdd' => isset($d['hdd_total']) ? self::pct($d['hdd_total'] - $d['hdd_free'], $d['hdd_total']) : null,
            'voltage' => $d['voltage'] ?? null,
            'ping' => $d['ping'] ?? null,
            'if_up' => collect($d['interfaces'] ?? [])->where('running', true)->count(),
            'if_total' => count($d['interfaces'] ?? []),
            'last_seen' => $m->last_seen?->timestamp,
        ];
    }

    /** Status lengkap semua perangkat + ringkasan. */
    public static function overview(bool $publicOnly): array
    {
        $sq = Server::query()->orderBy('type')->orderBy('name');
        $mq = Mikrotik::query()->orderBy('branch')->orderBy('name');
        if ($publicOnly) {
            $sq->where('is_public', true)->where('enabled', true);
            $mq->where('is_public', true)->where('enabled', true);
        }
        $servers = $sq->get()->map(fn ($s) => self::serverCard($s, $publicOnly))->all();
        $mikrotiks = $mq->get()->map(fn ($m) => self::mikrotikCard($m, $publicOnly))->all();

        $all = array_merge($servers, $mikrotiks);
        $count = fn ($st, $list = null) => count(array_filter($list ?? $all, fn ($x) => $x['status'] === $st));
        $active = array_filter($all, fn ($x) => in_array($x['status'], ['online', 'warning', 'offline']));
        $up = count(array_filter($active, fn ($x) => $x['status'] !== 'offline'));
        $lat = array_filter(array_column($mikrotiks, 'latency'), fn ($v) => $v !== null);
        // ping ke internet dari MikroTik & server lokal (bukan dari VPS)
        $pings = array_values(array_filter(array_map(fn ($x) => $x['status'] !== 'offline' ? ($x['ping'] ?? null) : null, $all), fn ($p) => $p && ($p['loss'] ?? null) !== null));
        $pAvg = array_filter(array_column($pings, 'avg'), fn ($v) => $v !== null);
        $rx = array_sum(array_map(fn ($m) => $m['wan']['rx_bps'] ?? 0, array_filter($mikrotiks, fn ($m) => $m['status'] !== 'offline')));
        $tx = array_sum(array_map(fn ($m) => $m['wan']['tx_bps'] ?? 0, array_filter($mikrotiks, fn ($m) => $m['status'] !== 'offline')));

        $groups = [
            'local' => array_values(array_filter($servers, fn ($x) => $x['type'] !== 'vps')),
            'vps' => array_values(array_filter($servers, fn ($x) => $x['type'] === 'vps')),
            'mikrotik' => $mikrotiks,
        ];
        $breakdown = [];
        foreach ($groups as $g => $list) {
            $breakdown[$g] = ['total' => count($list), 'online' => $count('online', $list), 'warning' => $count('warning', $list), 'offline' => $count('offline', $list), 'pending' => $count('pending', $list)];
        }

        // Daftar masalah aktif, offline dulu
        $problems = [];
        foreach ($all as $x) {
            if (! in_array($x['status'], ['offline', 'warning'])) continue;
            foreach ($x['issues'] as $i) {
                if (! empty($i['soft'])) continue;
                $problems[] = ['name' => $x['name'], 'kind' => $x['kind'], 'group' => $x['kind'] === 'mikrotik' ? ($x['branch'] ?? '') : ($x['location'] ?? ''), 'status' => $x['status'], 'msg' => $i['msg']];
            }
        }
        usort($problems, fn ($a, $b) => ($a['status'] === 'offline' ? 0 : 1) <=> ($b['status'] === 'offline' ? 0 : 1));

        return [
            'generated_at' => now()->timestamp,
            'summary' => [
                'total' => count($all), 'online' => $count('online'), 'warning' => $count('warning'),
                'offline' => $count('offline'), 'pending' => $count('pending'),
                'availability' => $active ? round($up / count($active) * 100, 1) : null,
                'up' => $up, 'monitored' => count($active),
                'avg_latency' => $lat ? round(array_sum($lat) / count($lat)) : null,
                'ping_avg' => $pAvg ? round(array_sum($pAvg) / count($pAvg), 1) : null,
                'ping_loss' => $pings ? max(array_column($pings, 'loss')) : null,
                'ping_count' => count($pings), 'ping_down' => count(array_filter($pings, fn ($p) => $p['loss'] >= 100)),
                'ping_target' => Setting::get('ping_target'),
                'wan_rx' => $rx, 'wan_tx' => $tx,
                'avg_cpu' => ($c = array_filter(array_column($all, 'cpu'), fn ($v) => $v !== null)) ? round(array_sum($c) / count($c), 1) : null,
            ],
            'breakdown' => $breakdown,
            'problems' => array_slice($problems, 0, 12),
            'servers' => $servers,
            'mikrotiks' => $mikrotiks,
        ];
    }

    /** Trend 24 jam: CPU rata-rata server & MikroTik, total trafik WAN, latency rata-rata. */
    public static function trend(array $overview, float $hours = 24): array
    {
        $sid = array_column($overview['servers'], 'id');
        $mid = array_column($overview['mikrotiks'], 'id');
        return [
            'server' => MetricHistory::aggregate('server', $sid, $hours, 144, true),
            'mikrotik' => MetricHistory::aggregate('mikrotik', $mid, $hours, 144, true),
            'local' => MetricHistory::aggregate('server', array_column(array_filter($overview['servers'], fn ($s) => $s['type'] !== 'vps'), 'id'), $hours, 144, true),
        ];
    }
}
