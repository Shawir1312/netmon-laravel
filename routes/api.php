<?php

use App\Http\Controllers\AgentController;
use Illuminate\Support\Facades\Route;

// Agent Ubuntu mengirim data ke sini (autentikasi: Authorization: Bearer <token server>)
Route::post('/agent/report', [AgentController::class, 'report'])->middleware('throttle:120,1');
