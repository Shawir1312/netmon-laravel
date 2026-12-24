<?php

namespace App\Services;

use App\Models\InterfaceHistory;
use App\Models\MetricHistory;
use App\Models\Setting;
use App\Models\Mikrotik;
use Throwable;

class MikrotikPoller
{
    /** Ambil data lengkap dari satu router lalu simpan. */
    public function poll(Mikrotik $m): array
    {
        $t0 = microtime(true);
        $api = new RouterOsClient($m->host, $m->port ?: ($m->use_tls ? 8729 : 8728), $m->use_tls, 10);
        try {
            $api->connect();
            $api->login($m->username, (string) $m->password);
            $latency = (int) round((microtime(true) - $t0) * 1000);

            $res = $api->print('/system/resource/print')[0] ?? [];
            $ident = $api->print('/system/identity/print')[0] ?? [];

            [$temperature, $voltage] = $this->health($api);

            $ifs = $api->print('/interface/print', ['=.proplist=name,type,running,disabled,rx-byte,tx-byte,comment']);
            $dhcp = $api->count('/ip/dhcp-server/lease/print');
            // Daftar user PPPoE & Hotspot (gagal = paket/izin tidak ada, abaikan)
            $pppActive = $this->safe(fn () => $api->print('/ppp/active/print', ['=.proplist=name,service,caller-id,address,uptime,encoding']));
            $pppSecret = $this->safe(fn () => $api->print('/ppp/secret/print', ['=.proplist=name,service,profile,disabled,comment,remote-address,last-logged-out,last-caller-id,last-disconnect-reason']));
            $hsActive = $this->safe(fn () => $api->print('/ip/hotspot/active/print', ['=.proplist=user,address,mac-address,uptime,bytes-in,bytes-out,login-by,server,comment']));
            $hsUsers = $api->count('/ip/hotspot/user/print');
            $target = (string) Setting::get('ping_target', '8.8.8.8');
            try {
                $ping = ['target' => $target] + $api->ping($target, 3);
            } catch (RouterOsTrap $e) {
                $ping = ['target' => $target, 'avg' => null, 'loss' => null, 'error' => $e->getMessage()];
            }
            $api->close();
            $ppp = $pppActive !== null ? count($pppActive) : null;
            $hotspot = $hsActive !== null ? count($hsActive) : null;

            // Kecepatan trafik (bps) dari selisih counter poll sebelumnya
            $now = microtime(true);
            $prev = $m->counters;
            $map = [];
            $interfaces = [];
            $pppIf = [];   // kecepatan per user PPP dari interface dinamis <pppoe-NAMA>
            foreach ($ifs as $i) {
                if (($i['disabled'] ?? 'false') === 'true') continue;
                $isPpp = in_array($i['type'] ?? '', self::PPP_TYPES, true);
                $rx = (float) ($i['rx-byte'] ?? 0);
                $tx = (float) ($i['tx-byte'] ?? 0);
                $map[$i['name']] = [$rx, $tx];
                $rxBps = $txBps = null;
                if ($prev && isset($prev['map'][$i['name']])) {
                    $dt = $now - $prev['ts'];
                    $drx = $rx - $prev['map'][$i['name']][0];
                    $dtx = $tx - $prev['map'][$i['name']][1];
                    if ($dt > 0 && $drx >= 0 && $dtx >= 0) {
                        $rxBps = (int) round($drx * 8 / $dt);
                        $txBps = (int) round($dtx * 8 / $dt);
                    }
                }
                if ($isPpp) {
                    // sisi router: rx = upload pelanggan, tx = download pelanggan
                    $user = preg_replace('/^<[a-z0-9]+-(.*)>$/i', '$1', $i['name']);
                    $pppIf[$user] = ['up' => $rxBps, 'down' => $txBps];
                    continue;
                }
                $interfaces[] = [
                    'name' => $i['name'], 'type' => $i['type'] ?? '', 'running' => ($i['running'] ?? '') === 'true',
                    'comment' => $i['comment'] ?? '', 'rx_bps' => $rxBps, 'tx_bps' => $txBps,
                ];
            }

            $names = array_column($interfaces, 'name');
            $wanName = $m->wan_interface ?: (in_array('ether1', $names) ? 'ether1' : ($names[0] ?? null));
            $wan = collect($interfaces)->firstWhere('name', $wanName);

            $sessions = $this->sessions($pppActive, $pppSecret, $hsActive, $pppIf, $prev, $now, $map);

            $data = [
                'identity'       => $ident['name'] ?? '',
                'board'          => $res['board-name'] ?? '',
                'version'        => $res['version'] ?? '',
                'arch'           => $res['architecture-name'] ?? '',
                'uptime'         => RouterOsClient::parseUptime($res['uptime'] ?? null),
                'cpu'            => isset($res['cpu-load']) ? (float) $res['cpu-load'] : null,
                'cpu_count'      => (int) ($res['cpu-count'] ?? 1),
                'cpu_freq'       => (int) ($res['cpu-frequency'] ?? 0),
                'mem_total'      => (float) ($res['total-memory'] ?? 0),
                'mem_free'       => (float) ($res['free-memory'] ?? 0),
                'hdd_total'      => (float) ($res['total-hdd-space'] ?? 0),
                'hdd_free'       => (float) ($res['free-hdd-space'] ?? 0),
                'temperature'    => $temperature,
                'voltage'        => $voltage,
                'latency'        => $latency,      // waktu koneksi+login API dari dashboard
                'ping'           => $ping,         // ping dari router ke internet
                'ppp_active'     => $ppp,
                'hotspot_active' => $hotspot,
                'dhcp_leases'    => $dhcp,
                'ppp_secrets'    => $pppSecret !== null ? count($pppSecret) : null,
                'ppp_offline'    => $sessions['ppp_offline'],
                'hotspot_users'  => $hsUsers,
                'wan'            => $wan,
                'interfaces'     => $interfaces,
            ];

            $m->forceFill([
                'last_seen' => now(), 'last_poll' => now(), 'last_error' => null,
                'last_data' => $data, 'counters' => ['ts' => $now, 'map' => $map],
                'sessions' => ['ts' => time(), 'ppp' => $sessions['ppp'], 'hotspot' => $sessions['hotspot']],
            ])->save();

            MetricHistory::add('mikrotik', $m->id, [
                'cpu' => $data['cpu'],
                'mem' => Health::pct($data['mem_total'] - $data['mem_free'], $data['mem_total']),
                'rx' => $wan['rx_bps'] ?? null, 'tx' => $wan['tx_bps'] ?? null,
                'lat' => $ping['avg'] ?? null,
            ]);

            // Riwayat trafik per interface (untuk Net Monitor)
            $watch = $m->watchedInterfaces();
            $ts = time();
            $rows = [];
            foreach ($interfaces as $i) {
                if ($i['rx_bps'] === null) continue;
                if ($watch ? ! in_array($i['name'], $watch) : ! $i['running']) continue;
                $rows[] = ['mikrotik_id' => $m->id, 'name' => $i['name'], 'ts' => $ts, 'rx' => $i['rx_bps'], 'tx' => $i['tx_bps']];
            }
            foreach (array_chunk($rows, 200) as $chunk) InterfaceHistory::insert($chunk);

            return ['ok' => true, 'data' => $data];
        } catch (Throwable $e) {
            $api->close();
            $m->forceFill(['last_poll' => now(), 'last_error' => $e->getMessage()])->save();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** Tipe interface dinamis untuk sesi PPP (tidak ditampilkan sebagai interface biasa). */
    public const PPP_TYPES = ['pppoe-in', 'l2tp-in', 'pptp-in', 'sstp-in', 'ovpn-in', 'ppp-in'];
    private const MAX_ROWS = 3000;

    private function safe(callable $fn): ?array
    {
        try {
            return $fn();
        } catch (RouterOsTrap) {
            return null;
        }
    }

    /**
     * Gabungkan secret + active PPP, dan hotspot active (dengan kecepatan dari selisih byte).
     * Menambahkan counter hotspot ke $map (kunci "hs:<mac|user>").
     */
    private function sessions(?array $active, ?array $secrets, ?array $hs, array $pppIf, ?array $prev, float $now, array &$map): array
    {
        $ppp = [];
        $on = [];
        foreach (array_slice($active ?? [], 0, self::MAX_ROWS) as $a) {
            $n = $a['name'] ?? '';
            $on[$n] = true;
            $ppp[] = [
                'name' => $n, 'online' => true, 'service' => $a['service'] ?? null,
                'address' => $a['address'] ?? null, 'caller' => $a['caller-id'] ?? null,
                'uptime' => RouterOsClient::parseUptime($a['uptime'] ?? null),
                'down' => $pppIf[$n]['down'] ?? null, 'up' => $pppIf[$n]['up'] ?? null,
            ];
        }
        $byName = [];
        foreach ($ppp as $k => $p) $byName[$p['name']] = $k;
        $offline = 0;
        foreach (array_slice($secrets ?? [], 0, self::MAX_ROWS) as $sc) {
            $n = $sc['name'] ?? '';
            $extra = [
                'profile' => $sc['profile'] ?? null, 'comment' => $sc['comment'] ?? null,
                'disabled' => ($sc['disabled'] ?? 'false') === 'true',
                'last_out' => $sc['last-logged-out'] ?? null, 'last_reason' => $sc['last-disconnect-reason'] ?? null,
            ];
            if (isset($byName[$n])) {
                $ppp[$byName[$n]] += $extra;
                continue;
            }
            if (! $extra['disabled']) $offline++;
            $ppp[] = ['name' => $n, 'online' => false, 'service' => $sc['service'] ?? null, 'address' => $sc['remote-address'] ?? null,
                'caller' => $sc['last-caller-id'] ?? null, 'uptime' => null, 'down' => null, 'up' => null] + $extra;
        }

        $hotspot = [];
        foreach (array_slice($hs ?? [], 0, self::MAX_ROWS) as $h) {
            $key = 'hs:'.($h['mac-address'] ?? $h['user'] ?? '');
            $in = (float) ($h['bytes-in'] ?? 0);
            $out = (float) ($h['bytes-out'] ?? 0);
            $map[$key] = [$in, $out];
            $down = $up = null;
            if ($prev && isset($prev['map'][$key])) {
                $dt = $now - $prev['ts'];
                [$pi, $po] = $prev['map'][$key];
                if ($dt > 0 && $in >= $pi && $out >= $po) {
                    $up = (int) round(($in - $pi) * 8 / $dt);     // bytes-in = dari pelanggan
                    $down = (int) round(($out - $po) * 8 / $dt);  // bytes-out = ke pelanggan
                }
            }
            $hotspot[] = [
                'user' => $h['user'] ?? '', 'address' => $h['address'] ?? null, 'mac' => $h['mac-address'] ?? null,
                'uptime' => RouterOsClient::parseUptime($h['uptime'] ?? null), 'login_by' => $h['login-by'] ?? null,
                'server' => $h['server'] ?? null, 'bytes_in' => $in, 'bytes_out' => $out, 'down' => $down, 'up' => $up,
                'comment' => $h['comment'] ?? null,
            ];
        }
        return ['ppp' => $ppp, 'hotspot' => $hotspot, 'ppp_offline' => $secrets !== null ? $offline : null];
    }

    /** Trafik real-time (bps) beberapa interface langsung dari router: /interface/monitor-traffic once. */
    public function live(Mikrotik $m, array $names): array
    {
        $api = new RouterOsClient($m->host, $m->port ?: ($m->use_tls ? 8729 : 8728), $m->use_tls, 6);
        try {
            $t0 = microtime(true);
            $api->connect();
            $api->login($m->username, (string) $m->password);
            $lat = (int) round((microtime(true) - $t0) * 1000);
            $out = [];
            foreach (array_chunk($names, 20) as $chunk) {
                foreach ($api->print('/interface/monitor-traffic', ['=interface='.implode(',', $chunk), '=once=']) as $r) {
                    $out[$r['name'] ?? ''] = ['rx' => (float) ($r['rx-bits-per-second'] ?? 0), 'tx' => (float) ($r['tx-bits-per-second'] ?? 0)];
                }
            }
            $api->close();
            return ['ok' => true, 'ts' => time(), 'latency' => $lat, 'data' => $out];
        } catch (Throwable $e) {
            $api->close();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** Uji koneksi dari form admin (tidak menyimpan apa pun). */
    public function test(string $host, int $port, bool $tls, string $user, string $pass): array
    {
        $api = new RouterOsClient($host, $port, $tls, 8);
        try {
            $api->connect();
            $api->login($user, $pass);
            $res = $api->print('/system/resource/print')[0] ?? [];
            $ident = $api->print('/system/identity/print')[0] ?? [];
            $ifs = $api->print('/interface/print', ['=.proplist=name,type,running']);
            $api->close();
            return [
                'ok' => true, 'identity' => $ident['name'] ?? '', 'board' => $res['board-name'] ?? '',
                'version' => $res['version'] ?? '', 'interfaces' => array_column($ifs, 'name'),
            ];
        } catch (Throwable $e) {
            $api->close();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function health(RouterOsClient $api): array
    {
        $temperature = $voltage = null;
        try {
            foreach ($api->print('/system/health/print') as $e) {
                if (isset($e['name'])) { // RouterOS v7: daftar name/value
                    if (str_contains($e['name'], 'temperature') && $temperature === null) $temperature = (float) $e['value'];
                    if ($e['name'] === 'voltage') $voltage = (float) $e['value'];
                } else { // RouterOS v6
                    if (isset($e['temperature'])) $temperature = (float) $e['temperature'];
                    if (isset($e['cpu-temperature']) && $temperature === null) $temperature = (float) $e['cpu-temperature'];
                    if (isset($e['voltage'])) $voltage = (float) $e['voltage'];
                }
            }
        } catch (Throwable) {
            // tidak semua board punya sensor
        }
        return [$temperature, $voltage];
    }
}
