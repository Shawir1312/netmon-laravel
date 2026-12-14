<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EventLog;
use App\Services\Health;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function index()
    {
        $lastPoll = Cache::get('netmon.last_poll');
        return view('admin.dashboard', [
            'schedulerOk' => $lastPoll && time() - $lastPoll < 180,
            'lastPoll' => $lastPoll,
        ]);
    }

    public function status()
    {
        $o = Health::overview(false);
        foreach (['servers' => 'server', 'mikrotiks' => 'mikrotik'] as $list => $kind) {
            foreach ($o[$list] as &$item) {
                $item['spark'] = array_map(fn ($r) => $r[1], \App\Models\MetricHistory::series($kind, $item['id'], 1, 40));
            }
            unset($item);
        }
        $o['trend'] = Health::trend($o);
        $o['events'] = \App\Models\EventLog::latest('id')->limit(10)->get()
            ->map(fn ($e) => ['level' => $e->level, 'subject' => $e->subject, 'message' => $e->message, 'created_at' => $e->created_at?->toIso8601String()])->all();
        return response()->json($o);
    }

    public function events()
    {
        return view('admin.events', ['events' => EventLog::latest('id')->paginate(50)]);
    }
}
