<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('username')->nullable()->unique()->after('name');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
        });

        Schema::create('servers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 10)->default('local'); // local | vps
            $t->string('location')->default('');
            $t->string('host')->default('');
            $t->string('token', 64)->unique();
            $t->text('services')->nullable();          // daftar service systemd, dipisah koma
            $t->boolean('is_public')->default(true);
            $t->boolean('enabled')->default(true);
            $t->timestamp('last_seen')->nullable();
            $t->json('last_data')->nullable();
            $t->json('alert_state')->nullable();
            $t->timestamps();
        });

        Schema::create('mikrotiks', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('branch')->default('');
            $t->string('host');
            $t->unsignedInteger('port')->default(8728);
            $t->boolean('use_tls')->default(false);
            $t->string('username')->default('');
            $t->text('password')->nullable();           // terenkripsi APP_KEY
            $t->string('wan_interface')->default('');
            $t->boolean('is_public')->default(true);
            $t->boolean('enabled')->default(true);
            $t->timestamp('last_seen')->nullable();
            $t->timestamp('last_poll')->nullable();
            $t->text('last_error')->nullable();
            $t->json('last_data')->nullable();
            $t->json('counters')->nullable();
            $t->json('alert_state')->nullable();
            $t->timestamps();
        });

        Schema::create('metric_histories', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);                     // server | mikrotik
            $t->unsignedBigInteger('ref_id');
            $t->unsignedInteger('ts');                  // unix time
            $t->float('cpu')->nullable();
            $t->float('mem')->nullable();
            $t->double('rx')->nullable();
            $t->double('tx')->nullable();
            $t->index(['kind', 'ref_id', 'ts']);
            $t->index('ts');
        });

        Schema::create('event_logs', function (Blueprint $t) {
            $t->id();
            $t->string('level', 10);                    // down | up | warn | ok
            $t->string('subject');
            $t->text('message');
            $t->timestamp('created_at')->useCurrent();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_logs');
        Schema::dropIfExists('metric_histories');
        Schema::dropIfExists('mikrotiks');
        Schema::dropIfExists('servers');
        Schema::dropIfExists('settings');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('username'));
    }
};
