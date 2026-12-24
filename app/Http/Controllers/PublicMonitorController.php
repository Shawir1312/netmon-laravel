<?php

namespace App\Http\Controllers;

use App\Models\EventLog;
use App\Models\MetricHistory;
use App\Models\Setting;
use App\Services\Health;
use Illuminate\Support\Facades\Cache;

/** Halaman monitor tanpa login (cocok untuk layar NOC / TV). */
class PublicMonitorController extends Controller
{
    public function index()
    {
        return view('public.monitor', [
            'title' => Setting::get('site_title'),
            'refresh' => min(10, max(3, (int) Setting::num('public_refresh'))),
        ]);
    }

    public function status()
    {
        $data = Cache::remember('netmon.public.status', 5, function () {
            $o = Health::overview(true);
            $o['trend'] = Health::trend($o);
            foreach (['servers' => 'server', 'mikrotiks' => 'mikrotik'] as $list => $kind) {
                foreach ($o[$list] as &$item) {
                    $item['spark'] = array_map(fn ($r) => $r[1], MetricHistory::series($kind, $item['id'], 1, 40));
                }
                unset($item);
            }
            // simpan sebagai array biasa (Laravel 13 tidak mengizinkan objek model di cache)
            $o['events'] = Setting::get('public_show_events')
                ? EventLog::latest('id')->limit(10)->get(['level', 'subject', 'message', 'created_at'])
                    ->map(fn ($e) => ['level' => $e->level, 'subject' => $e->subject, 'message' => $e->message, 'created_at' => $e->created_at?->toIso8601String()])->all()
                : [];
            return $o;
        });
        return response()->json($data);
    }
}
