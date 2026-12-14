<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PublicMonitorController;
use Illuminate\Support\Facades\Route;

// ---------- Monitor publik (tanpa login) ----------
Route::get('/', [PublicMonitorController::class, 'index'])->name('monitor');
Route::get('/status.json', [PublicMonitorController::class, 'status'])->name('monitor.status');

// ---------- Agent server Ubuntu ----------
Route::get('/agent/install.sh', [AgentController::class, 'installScript'])->name('agent.install');
Route::get('/agent/netmon-agent.py', [AgentController::class, 'agentFile'])->name('agent.file');

// ---------- Login admin ----------
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.post');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// ---------- Admin ----------
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/status.json', [Admin\DashboardController::class, 'status'])->name('status');
    Route::get('/events', [Admin\DashboardController::class, 'events'])->name('events');

    Route::resource('servers', Admin\ServerController::class);
    Route::post('servers/{server}/token', [Admin\ServerController::class, 'regenerateToken'])->name('servers.token');
    Route::get('servers/{server}/history', [Admin\ServerController::class, 'history'])->name('servers.history');

    Route::post('mikrotiks/test', [Admin\MikrotikController::class, 'test'])->name('mikrotiks.test');
    Route::resource('mikrotiks', Admin\MikrotikController::class);
    Route::post('mikrotiks/{mikrotik}/poll', [Admin\MikrotikController::class, 'pollNow'])->name('mikrotiks.poll');
    Route::get('mikrotiks/{mikrotik}/history', [Admin\MikrotikController::class, 'history'])->name('mikrotiks.history');

    Route::get('netmon', [Admin\NetMonitorController::class, 'index'])->name('netmon');
    Route::get('netmon/{mikrotik}/series', [Admin\NetMonitorController::class, 'series'])->name('netmon.series');
    Route::get('netmon/{mikrotik}/live', [Admin\NetMonitorController::class, 'live'])->name('netmon.live')->middleware('throttle:120,1');

    Route::get('settings', [Admin\SettingController::class, 'edit'])->name('settings');
    Route::put('settings', [Admin\SettingController::class, 'update'])->name('settings.update');
    Route::post('settings/telegram-test', [Admin\SettingController::class, 'testTelegram'])->name('settings.telegram');

    Route::get('account', [Admin\AccountController::class, 'edit'])->name('account');
    Route::put('account', [Admin\AccountController::class, 'update'])->name('account.update');
    Route::post('account/users', [Admin\AccountController::class, 'storeUser'])->name('account.users.store');
    Route::delete('account/users/{user}', [Admin\AccountController::class, 'destroyUser'])->name('account.users.destroy');
});
