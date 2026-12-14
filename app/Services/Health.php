<?php

namespace App\Services;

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

        return ['status' => $issues ? 'warning' : 'online', 'issues' => $issues];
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
            'kernel' => $d['kernel'] ?? null, 'cpu_model' => $d['cpu_model'] ?? null,
            'reboot' => ! empty($d['reboot_required']),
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
            'cpu_count' => $d['cpu_count'] ?? null, 'arch' => $d['arch'] ?? null,
            'mem_total' => $d['mem_total'] ?? null, 'mem_used' => isset($d['mem_total']) ? $d['mem_total'] - $d['mem_free'] : null,
            'hdd' => isset($d['hdd_total']) ? self::pct($d['hdd_total'] - $d['hdd_free'], $d['hdd_total']) : null,
            'voltage' => $d['voltage'] ?? null,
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
        $count = fn ($st) => count(array_filter($all, fn ($x) => $x['status'] === $st));
        return [
            'generated_at' => now()->timestamp,
            'summary' => [
                'total' => count($all), 'online' => $count('online'), 'warning' => $count('warning'),
                'offline' => $count('offline'), 'pending' => $count('pending'),
            ],
            'servers' => $servers,
            'mikrotiks' => $mikrotiks,
        ];
    }
}
