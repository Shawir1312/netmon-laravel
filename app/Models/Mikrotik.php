<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mikrotik extends Model
{
    protected $fillable = ['name', 'branch', 'host', 'port', 'use_tls', 'username', 'password', 'wan_interface', 'monitored_interfaces', 'is_public', 'enabled'];

    protected $hidden = ['password', 'counters'];

    protected function casts(): array
    {
        return [
            'port'        => 'integer',
            'use_tls'     => 'boolean',
            'is_public'   => 'boolean',
            'enabled'     => 'boolean',
            'password'    => 'encrypted',
            'last_seen'   => 'datetime',
            'last_poll'   => 'datetime',
            'last_data'   => 'array',
            'counters'    => 'array',
            'sessions'    => 'array',
            'alert_state' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Mikrotik $m) {
            MetricHistory::where('kind', 'mikrotik')->where('ref_id', $m->id)->delete();
            InterfaceHistory::where('mikrotik_id', $m->id)->delete();
        });
    }

    /** Interface yang direkam riwayatnya. Kosong = semua interface yang running. */
    public function watchedInterfaces(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->monitored_interfaces))));
    }

    public function label(): string
    {
        return 'MikroTik '.$this->name.($this->branch ? " ({$this->branch})" : '');
    }
}
