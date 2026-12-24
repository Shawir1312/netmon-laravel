<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $fillable = ['key', 'value'];

    public const DEFAULTS = [
        'site_title'     => 'NOC Monitor',
        'public_refresh' => '10',   // detik, refresh halaman monitor publik
        'poll_interval'  => '30',   // detik, polling MikroTik
        'agent_interval' => '30',   // detik, interval kirim agent server
        'offline_after'  => '120',  // detik tanpa laporan -> offline
        'warn_cpu'       => '85',
        'warn_mem'       => '90',
        'warn_disk'      => '90',
        'warn_temp'      => '75',
        'ping_target'    => '8.8.8.8', // dipakai MikroTik & agent server untuk cek internet
        'warn_ping'      => '150',     // ms
        'warn_loss'      => '20',      // % packet loss
        'history_hours'  => '48',
        'public_show_events' => '1',
        'telegram_token' => '',
        'telegram_chat'  => '',
    ];

    public static function allValues(): array
    {
        return Cache::remember('netmon.settings', 60, function () {
            $out = self::DEFAULTS;
            foreach (self::query()->get() as $row) {
                $out[$row->key] = $row->value;
            }
            return $out;
        });
    }

    public static function get(string $key, $default = null)
    {
        return self::allValues()[$key] ?? $default;
    }

    public static function num(string $key): float
    {
        $v = self::get($key);
        return is_numeric($v) ? (float) $v : (float) (self::DEFAULTS[$key] ?? 0);
    }

    public static function setMany(array $values): void
    {
        foreach ($values as $k => $v) {
            if (array_key_exists($k, self::DEFAULTS)) {
                self::query()->updateOrCreate(['key' => $k], ['value' => (string) ($v ?? '')]);
            }
        }
        Cache::forget('netmon.settings');
    }
}
