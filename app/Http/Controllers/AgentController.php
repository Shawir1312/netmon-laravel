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
            'services' => 'nullable|array|max:100', 'services.*.name' => 'required|string|max:100', 'services.*.state' => 'required|string|max:30',
        ]);
        $d['ip'] = $request->ip();

        $server->forceFill(['last_seen' => now(), 'last_data' => $d])->save();

        // Simpan riwayat maksimal 1x per ~25 detik per server
        if (Cache::add("netmon.hist.srv.{$server->id}", 1, 25)) {
            MetricHistory::add('server', $server->id, [
                'cpu' => $d['cpu'] ?? null, 'mem' => Health::pct($d['mem_used'] ?? 0, $d['mem_total'] ?? 0),
                'rx' => $d['net_rx'] ?? null, 'tx' => $d['net_tx'] ?? null,
                'disk_r' => $d['disk_read'] ?? null, 'disk_w' => $d['disk_write'] ?? null,
            ]);
        }
        $alerts->process($server, $server->label(), Health::server($server));

        return response()->json([
            'ok' => true,
            'interval' => (int) Setting::num('agent_interval'),
            'services' => $server->serviceList(),
        ]);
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
