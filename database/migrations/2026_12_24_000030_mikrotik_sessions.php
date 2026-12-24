<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mikrotiks', function (Blueprint $t) {
            // daftar user PPPoE (secret + active) & Hotspot active hasil poll terakhir
            $t->json('sessions')->nullable()->after('counters');
        });
    }

    public function down(): void
    {
        Schema::table('mikrotiks', fn (Blueprint $t) => $t->dropColumn('sessions'));
    }
};
