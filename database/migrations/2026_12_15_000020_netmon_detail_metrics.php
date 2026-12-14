<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metric_histories', function (Blueprint $t) {
            $t->double('disk_r')->nullable();   // byte/detik
            $t->double('disk_w')->nullable();
            $t->float('lat')->nullable();       // ms (MikroTik)
        });

        Schema::table('mikrotiks', function (Blueprint $t) {
            $t->text('monitored_interfaces')->nullable(); // dipisah koma, kosong = semua
        });

        Schema::create('interface_histories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mikrotik_id');
            $t->string('name', 100);
            $t->unsignedInteger('ts');
            $t->double('rx')->nullable();       // bps
            $t->double('tx')->nullable();
            $t->index(['mikrotik_id', 'name', 'ts']);
            $t->index('ts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interface_histories');
        Schema::table('mikrotiks', fn (Blueprint $t) => $t->dropColumn('monitored_interfaces'));
        Schema::table('metric_histories', fn (Blueprint $t) => $t->dropColumn(['disk_r', 'disk_w', 'lat']));
    }
};
