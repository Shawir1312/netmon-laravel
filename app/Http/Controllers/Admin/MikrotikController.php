<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetricHistory;
use App\Models\Mikrotik;
use App\Services\Health;
use App\Services\MikrotikPoller;
use Illuminate\Http\Request;

class MikrotikController extends Controller
{
    public function index()
    {
        $mikrotiks = Mikrotik::orderBy('branch')->orderBy('name')->get();
        return view('admin.mikrotiks.index', compact('mikrotiks'));
    }

    public function create()
    {
        return view('admin.mikrotiks.form', ['mikrotik' => new Mikrotik(['port' => 8728, 'is_public' => true, 'enabled' => true])]);
    }

    public function store(Request $request, MikrotikPoller $poller)
    {
        $m = Mikrotik::create($this->validated($request, true));
        $r = $poller->poll($m);
        return redirect()->route('admin.mikrotiks.show', $m)->with($r['ok'] ? 'ok' : 'err', $r['ok'] ? 'MikroTik ditambahkan & berhasil dihubungi.' : 'MikroTik disimpan, tapi gagal terhubung: '.$r['error']);
    }

    public function show(Mikrotik $mikrotik)
    {
        return view('admin.mikrotiks.show', ['m' => $mikrotik, 'card' => Health::mikrotikCard($mikrotik)]);
    }

    public function edit(Mikrotik $mikrotik)
    {
        return view('admin.mikrotiks.form', compact('mikrotik'));
    }

    public function update(Request $request, Mikrotik $mikrotik)
    {
        $v = $this->validated($request, false);
        if (($v['password'] ?? '') === '') unset($v['password']); // kosong = tidak diubah
        $mikrotik->fill($v);
        if ($mikrotik->isDirty(['host', 'port', 'use_tls'])) $mikrotik->counters = null;
        $mikrotik->save();
        return redirect()->route('admin.mikrotiks.show', $mikrotik)->with('ok', 'Perubahan disimpan.');
    }

    public function destroy(Mikrotik $mikrotik)
    {
        $mikrotik->delete();
        return redirect()->route('admin.mikrotiks.index')->with('ok', "MikroTik {$mikrotik->name} dihapus.");
    }

    public function pollNow(Mikrotik $mikrotik, MikrotikPoller $poller)
    {
        $r = $poller->poll($mikrotik);
        return back()->with($r['ok'] ? 'ok' : 'err', $r['ok'] ? 'Polling berhasil.' : 'Polling gagal: '.$r['error']);
    }

    /** Uji koneksi dari form (AJAX). Jika password kosong & sedang edit, pakai password tersimpan. */
    public function test(Request $request, MikrotikPoller $poller)
    {
        $v = $request->validate([
            'host' => 'required|string|max:255', 'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'required|string|max:100', 'password' => 'nullable|string|max:255', 'id' => 'nullable|integer',
        ]);
        $tls = $request->boolean('use_tls');
        $pass = $v['password'] ?? '';
        if ($pass === '' && ! empty($v['id'])) $pass = (string) Mikrotik::find($v['id'])?->password;
        return response()->json($poller->test($v['host'], (int) ($v['port'] ?: ($tls ? 8729 : 8728)), $tls, $v['username'], $pass));
    }

    public function history(Request $request, Mikrotik $mikrotik)
    {
        $hours = min(168, max(0.25, (float) $request->query('hours', 6)));
        return response()->json(['card' => Health::mikrotikCard($mikrotik), 'data' => $mikrotik->last_data, 'series' => MetricHistory::series('mikrotik', $mikrotik->id, $hours), 'sessions' => $mikrotik->sessions]);
    }

    private function validated(Request $request, bool $creating): array
    {
        $v = $request->validate([
            'name' => 'required|string|max:100',
            'branch' => 'nullable|string|max:100',
            'host' => 'required|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'required|string|max:100',
            'password' => ($creating ? 'required' : 'nullable').'|string|max:255',
            'wan_interface' => 'nullable|string|max:100',
            'monitored_interfaces' => 'nullable|string|max:2000',
        ]);
        $v['monitored_interfaces'] = implode(',', array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($v['monitored_interfaces'] ?? '')))));
        $v['use_tls'] = $request->boolean('use_tls');
        $v['port'] = $v['port'] ?? ($v['use_tls'] ? 8729 : 8728);
        $v['branch'] ??= '';
        $v['wan_interface'] ??= '';
        $v['is_public'] = $request->boolean('is_public');
        $v['enabled'] = $request->boolean('enabled');
        return $v;
    }
}
