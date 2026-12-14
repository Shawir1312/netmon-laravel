<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Server extends Model
{
    protected $fillable = ['name', 'type', 'location', 'host', 'services', 'is_public', 'enabled'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'is_public'   => 'boolean',
            'enabled'     => 'boolean',
            'last_seen'   => 'datetime',
            'last_data'   => 'array',
            'alert_state' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Server $s) {
            $s->token ??= self::newToken();
        });
        static::deleting(fn (Server $s) => MetricHistory::where('kind', 'server')->where('ref_id', $s->id)->delete());
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }

    public function serviceList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $this->services))));
    }

    public function label(): string
    {
        return 'Server '.$this->name.($this->location ? " ({$this->location})" : '');
    }
}
