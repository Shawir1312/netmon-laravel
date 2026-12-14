<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InterfaceHistory;
use App\Models\Mikrotik;
use App\Services\Health;
use App\Services\MikrotikPoller;
use Illuminate\Http\Request;

/** Grafik trafik per interface MikroTik (riwayat + mode Live langsung dari router). */
class NetMonitorController extends Controller
{
    public function index(Request $request)
    {
        $list = Mikrotik::orderBy('branch')->orderBy('name')->get();
        $sel = $list->firstWhere('id', (int) $request->query('id')) ?? $list->first();
        $devices = $list->map(fn (Mikrotik $m) => [
            'id' => $m->id, 'name' => $m->name, 'branch' => $m->branch,
            'status' => Health::mikrotik($m)['status'],
            'interfaces' => $this->interfaces($m),
        ]);
        return view('admin.netmon', ['devices' => $devices, 'sel' => $sel, 'card' => $sel ? Health::mikrotikCard($sel) : null]);
    }

    public function series(Request $request, Mikrotik $mikrotik)
    {
        $hours = min(24 * 30, max(0.25, (float) $request->query('hours', 1)));
        return response()->json([
            'card' => Health::mikrotikCard($mikrotik),
            'all' => collect($mikrotik->last_data['interfaces'] ?? [])->map(fn ($i) => ['name' => $i['name'], 'running' => $i['running'], 'type' => $i['type'], 'rx' => $i['rx_bps'], 'tx' => $i['tx_bps']])->values(),
            'watched' => $this->interfaces($mikrotik),
            'series' => InterfaceHistory::seriesFor($mikrotik->id, $hours),
        ]);
    }

    public function live(Request $request, Mikrotik $mikrotik, MikrotikPoller $poller)
    {
        $names = array_slice(array_values(array_filter(array_map('trim', explode(',', (string) $request->query('if'))))), 0, 40);
        if (! $names) $names = $this->interfaces($mikrotik);
        return response()->json($poller->live($mikrotik, $names));
    }

    /** Interface yang ditampilkan: pilihan admin, atau semua yang running. */
    private function interfaces(Mikrotik $m): array
    {
        $w = $m->watchedInterfaces();
        if ($w) return $w;
        return collect($m->last_data['interfaces'] ?? [])->where('running', true)->pluck('name')->values()->all();
    }
}
