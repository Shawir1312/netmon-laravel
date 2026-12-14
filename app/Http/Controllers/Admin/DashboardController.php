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
            'overview' => Health::overview(false),
            'events' => EventLog::latest('id')->limit(15)->get(),
            'schedulerOk' => $lastPoll && time() - $lastPoll < 180,
            'lastPoll' => $lastPoll,
        ]);
    }

    public function status()
    {
        return response()->json(Health::overview(false));
    }

    public function events()
    {
        return view('admin.events', ['events' => EventLog::latest('id')->paginate(50)]);
    }
}
