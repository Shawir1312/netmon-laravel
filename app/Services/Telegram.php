<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class Telegram
{
    public function send(string $html, ?string $token = null, ?string $chat = null): array
    {
        $token ??= Setting::get('telegram_token');
        $chat ??= Setting::get('telegram_chat');
        if (! $token || ! $chat) {
            return ['ok' => false, 'error' => 'Token/Chat ID Telegram belum diisi'];
        }
        try {
            $r = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
            ]);
            if ($r->json('ok')) return ['ok' => true];
            $err = $r->json('description') ?? 'HTTP '.$r->status();
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
        Log::warning('[telegram] '.$err);
        return ['ok' => false, 'error' => $err];
    }
}
