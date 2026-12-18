<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'wasser:create-admin {email} {--name=Admin} {--password= : Leave empty to generate one}';

    protected $description = 'Create or update an admin user for /admin';

    public function handle(): int
    {
        $password = $this->option('password') ?: Str::password(16, symbols: false);
        User::updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->option('name'),
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);
        $this->info('Admin ready: '.$this->argument('email'));
        if (! $this->option('password')) {
            $this->line('Password: '.$password);
        }

        return self::SUCCESS;
    }
}
