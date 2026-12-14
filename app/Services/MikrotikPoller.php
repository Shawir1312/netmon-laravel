<?php

namespace App\Services;

use App\Models\InterfaceHistory;
use App\Models\MetricHistory;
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
            $ppp = $api->count('/ppp/active/print');
            $hotspot = $api->count('/ip/hotspot/active/print');
            $dhcp = $api->count('/ip/dhcp-server/lease/print');
            $api->close();

            // Kecepatan trafik (bps) dari selisih counter poll sebelumnya
            $now = microtime(true);
            $prev = $m->counters;
            $map = [];
            $interfaces = [];
            foreach ($ifs as $i) {
                if (($i['disabled'] ?? 'false') === 'true') continue;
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
                $interfaces[] = [
                    'name' => $i['name'], 'type' => $i['type'] ?? '', 'running' => ($i['running'] ?? '') === 'true',
                    'comment' => $i['comment'] ?? '', 'rx_bps' => $rxBps, 'tx_bps' => $txBps,
                ];
            }

            $names = array_column($interfaces, 'name');
            $wanName = $m->wan_interface ?: (in_array('ether1', $names) ? 'ether1' : ($names[0] ?? null));
            $wan = collect($interfaces)->firstWhere('name', $wanName);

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
                'latency'        => $latency,
                'ppp_active'     => $ppp,
                'hotspot_active' => $hotspot,
                'dhcp_leases'    => $dhcp,
                'wan'            => $wan,
                'interfaces'     => $interfaces,
            ];

            $m->forceFill([
                'last_seen' => now(), 'last_poll' => now(), 'last_error' => null,
                'last_data' => $data, 'counters' => ['ts' => $now, 'map' => $map],
            ])->save();

            MetricHistory::add('mikrotik', $m->id, [
                'cpu' => $data['cpu'],
                'mem' => Health::pct($data['mem_total'] - $data['mem_free'], $data['mem_total']),
                'rx' => $wan['rx_bps'] ?? null, 'tx' => $wan['tx_bps'] ?? null,
                'lat' => $latency,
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
