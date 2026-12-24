<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Telegram;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function edit()
    {
        return view('admin.settings', ['s' => Setting::allValues()]);
    }

    public function update(Request $request)
    {
        $v = $request->validate([
            'site_title' => 'required|string|max:100',
            'public_refresh' => 'required|integer|min:5|max:3600',
            'poll_interval' => 'required|integer|min:5|max:3600',
            'agent_interval' => 'required|integer|min:5|max:3600',
            'offline_after' => 'required|integer|min:30|max:86400',
            'warn_cpu' => 'required|integer|min:1|max:100',
            'warn_mem' => 'required|integer|min:1|max:100',
            'warn_disk' => 'required|integer|min:1|max:100',
            'warn_temp' => 'required|integer|min:1|max:150',
            'ping_target' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'warn_ping' => 'required|integer|min:1|max:10000',
            'warn_loss' => 'required|integer|min:1|max:100',
            'history_hours' => 'required|integer|min:1|max:720',
            'telegram_token' => 'nullable|string|max:200',
            'telegram_chat' => 'nullable|string|max:100',
        ]);
        $v['public_show_events'] = $request->boolean('public_show_events') ? '1' : '0';
        Setting::setMany($v);
        return back()->with('ok', 'Pengaturan disimpan.');
    }

    public function testTelegram(Request $request, Telegram $tg)
    {
        $r = $tg->send('✅ Tes notifikasi dari <b>'.e(Setting::get('site_title')).'</b> berhasil.', $request->input('telegram_token') ?: null, $request->input('telegram_chat') ?: null);
        return response()->json($r);
    }
}
