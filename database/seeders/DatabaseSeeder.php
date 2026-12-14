<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! User::query()->exists()) {
            User::create([
                'name' => 'Administrator',
                'username' => env('NETMON_ADMIN_USER', 'admin'),
                'email' => 'admin@netmon.local',
                'password' => Hash::make(env('NETMON_ADMIN_PASSWORD', 'admin123')),
            ]);
            $this->command?->warn('Admin awal: admin / admin123  (SEGERA ganti password di menu Akun)');
        }
    }
}
