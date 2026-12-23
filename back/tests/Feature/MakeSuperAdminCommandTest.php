<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_make_superadmin_command_creates_admin_in_admins_table_only(): void
    {
        $this->artisan('make:superadmin', [
            '--name' => 'Root Administrator',
            '--email' => 'root@vertex.app',
            '--password' => 'secret123',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('admins', [
            'name' => 'Root Administrator',
            'email' => 'root@vertex.app',
        ]);
        $this->assertDatabaseMissing('users', [
            'email' => 'root@vertex.app',
        ]);
        $this->assertSame(0, Subscription::count());

        $admin = Admin::where('email', 'root@vertex.app')->firstOrFail();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue(Hash::check('secret123', $admin->password));
    }

    public function test_make_superadmin_command_updates_existing_admin(): void
    {
        $admin = Admin::factory()->create([
            'email' => 'existing@vertex.app',
            'name' => 'Old Admin',
        ]);

        $this->artisan('make:superadmin', [
            '--email' => 'existing@vertex.app',
            '--name' => 'Updated Admin',
            '--password' => 'updated123',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $admin->refresh();
        $this->assertSame('Updated Admin', $admin->name);
        $this->assertTrue(Hash::check('updated123', $admin->password));
        $this->assertDatabaseMissing('users', ['email' => 'existing@vertex.app']);
    }
}
