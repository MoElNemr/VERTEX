<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeSuperAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:superadmin 
                            {--name= : Name of the super admin}
                            {--email= : Email of the super admin}
                            {--password= : Password for the super admin}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create or update a platform Super Admin inside the dedicated admins table';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('==================================================');
        $this->info('   VERTEX PLATFORM - SYSTEM SUPERADMIN CREATION   ');
        $this->info('==================================================');

        $name = $this->option('name') ?: ($this->input->isInteractive() ? $this->ask('Enter Super Admin Full Name', 'System Superadmin') : 'System Superadmin');
        $email = strtolower(trim((string) ($this->option('email') ?: ($this->input->isInteractive() ? $this->ask('Enter Super Admin Email', 'admin@vertex.app') : 'admin@vertex.app'))));
        $password = $this->option('password');

        if (! $password) {
            $password = $this->input->isInteractive()
                ? ($this->secret('Enter Password (minimum 6 characters, or press enter for "password123")') ?: 'password123')
                : 'password123';
        }

        if (strlen((string) $password) < 6) {
            $this->error('Password must be at least 6 characters.');

            return self::FAILURE;
        }

        $admin = Admin::where('email', $email)->first();

        if ($admin) {
            $admin->update([
                'name' => $name,
                'password' => Hash::make((string) $password),
            ]);
            $this->info("Updated existing Super Admin [{$email}].");
        } else {
            $admin = Admin::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make((string) $password),
            ]);
            $this->info("Created new Super Admin [{$email}] in admins table.");
        }

        $this->newLine();
        $this->table(
            ['Field', 'Value'],
            [
                ['ID', $admin->id],
                ['Table', 'admins'],
                ['Name', $admin->name],
                ['Email', $admin->email],
                ['Role', 'Super Admin (Master Control)'],
                ['Admin URL', url('/admin/login')],
            ]
        );

        $this->info('Super Admin created and configured successfully!');

        return self::SUCCESS;
    }
}
