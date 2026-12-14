<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetricHistory;
use App\Models\Server;
use App\Services\Health;
use Illuminate\Http\Request;

class ServerController extends Controller
{
    public function index()
    {
        $servers = Server::orderBy('type')->orderBy('name')->get();
        return view('admin.servers.index', compact('servers'));
    }

    public function create()
    {
        return view('admin.servers.form', ['server' => new Server(['type' => 'local', 'is_public' => true, 'enabled' => true])]);
    }

    public function store(Request $request)
    {
        $server = Server::create($this->validated($request));
        return redirect()->route('admin.servers.show', $server)->with('ok', 'Server ditambahkan. Pasang agent dengan perintah di bawah.');
    }

    public function show(Server $server)
    {
        return view('admin.servers.show', [
            'server' => $server,
            'card' => Health::serverCard($server),
            'installCmd' => 'curl -fsSL "'.url('/agent/install.sh').'?token='.$server->token.'" | sudo bash',
        ]);
    }

    public function edit(Server $server)
    {
        return view('admin.servers.form', compact('server'));
    }

    public function update(Request $request, Server $server)
    {
        $server->update($this->validated($request));
        return redirect()->route('admin.servers.show', $server)->with('ok', 'Perubahan disimpan.');
    }

    public function destroy(Server $server)
    {
        $server->delete();
        return redirect()->route('admin.servers.index')->with('ok', "Server {$server->name} dihapus.");
    }

    public function regenerateToken(Server $server)
    {
        $server->forceFill(['token' => Server::newToken()])->save();
        return back()->with('ok', 'Token baru dibuat. Pasang ulang agent di server tersebut.');
    }

    public function history(Request $request, Server $server)
    {
        $hours = min(168, max(0.25, (float) $request->query('hours', 6)));
        return response()->json(['card' => Health::serverCard($server), 'data' => $server->last_data, 'series' => MetricHistory::series('server', $server->id, $hours)]);
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'name' => 'required|string|max:100',
            'type' => 'required|in:local,vps',
            'location' => 'nullable|string|max:100',
            'host' => 'nullable|string|max:255',
            'services' => 'nullable|string|max:1000',
        ]);
        $v['location'] ??= '';
        $v['host'] ??= '';
        $v['is_public'] = $request->boolean('is_public');
        $v['enabled'] = $request->boolean('enabled');
        return $v;
    }
}
