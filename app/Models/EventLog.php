<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventLog extends Model
{
    public const UPDATED_AT = null;
    protected $fillable = ['level', 'subject', 'message'];
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
