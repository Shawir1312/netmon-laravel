<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class AdminCommand extends Command
{
    protected $signature = 'netmon:admin {username=admin} {--password=}';
    protected $description = 'Buat admin baru atau reset password admin';

    public function handle(): int
    {
        $username = $this->argument('username');
        $password = $this->option('password') ?: $this->secret('Password baru');
        if (strlen((string) $password) < 6) {
            $this->error('Password minimal 6 karakter');
            return self::FAILURE;
        }
        $user = User::firstOrNew(['username' => $username]);
        $user->name ??= $username;
        $user->email ??= $username.'@netmon.local';
        $user->password = Hash::make($password);
        $user->save();
        $this->info("Admin '$username' disimpan.");
        return self::SUCCESS;
    }
}
