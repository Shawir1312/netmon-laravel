<?php

namespace App\Http\Controllers;

use App\Models\MetricHistory;
use App\Models\Server;
use App\Models\Setting;
use App\Services\AlertManager;
use App\Services\Health;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Endpoint untuk agent Python yang terpasang di server Ubuntu (lokal / VPS). */
class AgentController extends Controller
{
    public function report(Request $request, AlertManager $alerts)
    {
        $token = $request->bearerToken();
        $server = $token ? Server::where('token', $token)->first() : null;
        if (! $server) {
            return response()->json(['error' => 'Token agent tidak valid'], 401);
        }
        if (! $server->enabled) {
            return response()->json(['error' => 'Server dinonaktifkan di dashboard', 'interval' => 300], 403);
        }

        $d = $request->validate([
            'agent_version' => 'nullable|string|max:20', 'hostname' => 'nullable|string|max:255',
            'os' => 'nullable|string|max:255', 'kernel' => 'nullable|string|max:255', 'cpu_model' => 'nullable|string|max:255',
            'uptime' => 'nullable|numeric', 'cpu' => 'nullable|numeric', 'cores' => 'nullable|integer',
            'load' => 'nullable|array|max:3', 'load.*' => 'numeric',
            'mem_total' => 'nullable|numeric', 'mem_used' => 'nullable|numeric',
            'swap_total' => 'nullable|numeric', 'swap_used' => 'nullable|numeric',
            'disks' => 'nullable|array|max:50', 'disks.*.mount' => 'required|string|max:255', 'disks.*.fs' => 'nullable|string|max:30',
            'disks.*.total' => 'required|numeric', 'disks.*.used' => 'required|numeric',
            'net_rx' => 'nullable|numeric', 'net_tx' => 'nullable|numeric', 'temp' => 'nullable|numeric',
            'disk_read' => 'nullable|numeric', 'disk_write' => 'nullable|numeric',
            'ips' => 'nullable|array|max:20', 'ips.*.if' => 'nullable|string|max:50', 'ips.*.addr' => 'nullable|string|max:64',
            'procs' => 'nullable|integer', 'tcp_conn' => 'nullable|integer', 'reboot_required' => 'nullable|boolean',
            'hw' => 'nullable|array',
            'ping' => 'nullable|array', 'ping.target' => 'nullable|string|max:100', 'ping.avg' => 'nullable|numeric', 'ping.min' => 'nullable|numeric',
            'ping.max' => 'nullable|numeric', 'ping.loss' => 'nullable|numeric|min:0|max:100', 'ping.method' => 'nullable|string|max:10',
            'services' => 'nullable|array|max:100', 'services.*.name' => 'required|string|max:100', 'services.*.state' => 'required|string|max:30',
        ]);
        $d['hw'] = self::hardware($d['hw'] ?? null);
        if ($d['hw'] === null) unset($d['hw']);
        if (isset($d['ping'])) {
            $d['ping'] = array_intersect_key($d['ping'], array_flip(['target', 'avg', 'min', 'max', 'loss', 'method']));
            if (isset($d['ping']['loss'])) $d['ping']['loss'] = round((float) $d['ping']['loss']);
        }
        $d['ip'] = $request->ip();

        $server->forceFill(['last_seen' => now(), 'last_data' => $d])->save();

        // Simpan riwayat maksimal 1x per ~25 detik per server
        if (Cache::add("netmon.hist.srv.{$server->id}", 1, 25)) {
            MetricHistory::add('server', $server->id, [
                'cpu' => $d['cpu'] ?? null, 'mem' => Health::pct($d['mem_used'] ?? 0, $d['mem_total'] ?? 0),
                'rx' => $d['net_rx'] ?? null, 'tx' => $d['net_tx'] ?? null,
                'disk_r' => $d['disk_read'] ?? null, 'disk_w' => $d['disk_write'] ?? null,
                'lat' => $d['ping']['avg'] ?? null,
            ]);
        }
        $alerts->process($server, $server->label(), Health::server($server));

        return response()->json([
            'ok' => true,
            'interval' => (int) Setting::num('agent_interval'),
            'services' => $server->serviceList(),
            'ping_target' => (string) Setting::get('ping_target', '8.8.8.8'),
        ]);
    }

    /** Ambil hanya field spesifikasi yang dikenal, dengan tipe & panjang yang aman. */
    private static function hardware(mixed $hw): ?array
    {
        if (! is_array($hw)) return null;
        $str = fn ($v, $n = 120) => is_scalar($v) && $v !== '' ? mb_substr((string) $v, 0, $n) : null;
        $num = fn ($v) => is_numeric($v) ? $v + 0 : null;
        $c = is_array($hw['cpu'] ?? null) ? $hw['cpu'] : [];
        $m = is_array($hw['mem'] ?? null) ? $hw['mem'] : [];
        $v = is_array($hw['virt'] ?? null) ? $hw['virt'] : [];
        $blk = [];
        foreach (array_slice(is_array($hw['blk'] ?? null) ? $hw['blk'] : [], 0, 16) as $b) {
            if (! is_array($b) || ! $str($b['name'] ?? null, 40)) continue;
            $blk[] = ['name' => $str($b['name'], 40), 'size' => $num($b['size'] ?? null), 'model' => $str($b['model'] ?? null, 80), 'type' => $str($b['type'] ?? null, 12)];
        }
        return [
            'cpu' => [
                'model' => $str($c['model'] ?? null), 'vendor' => $str($c['vendor'] ?? null, 40), 'arch' => $str($c['arch'] ?? null, 20),
                'threads' => $num($c['threads'] ?? null), 'cores' => $num($c['cores'] ?? null), 'sockets' => $num($c['sockets'] ?? null),
                'mhz' => $num($c['mhz'] ?? null), 'max_mhz' => $num($c['max_mhz'] ?? null), 'cache' => $str($c['cache'] ?? null, 30),
            ],
            'mem' => array_map($num, array_intersect_key($m, array_flip(['total', 'free', 'available', 'buffers', 'cached', 'shared', 'swap_total', 'swap_free']))),
            'blk' => $blk,
            'virt' => ['virtual' => isset($v['virtual']) ? (bool) $v['virtual'] : null, 'platform' => $str($v['platform'] ?? null, 120)],
        ];
    }

    public function installScript(Request $request)
    {
        $server = Server::where('token', (string) $request->query('token'))->first();
        abort_unless($server, 404, 'Token tidak valid');
        $script = str_replace(
            ['__NETMON_URL__', '__NETMON_TOKEN__'],
            [rtrim(url('/'), '/'), $server->token],
            file_get_contents(resource_path('agent/install.sh'))
        );
        return response($script, 200, ['Content-Type' => 'text/x-shellscript; charset=utf-8']);
    }

    public function agentFile()
    {
        return response(file_get_contents(resource_path('agent/netmon-agent.py')), 200, ['Content-Type' => 'text/x-python; charset=utf-8']);
    }
}
