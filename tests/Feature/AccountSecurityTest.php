<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: account lock and password expiry regression coverage
    public function test_repeated_failed_api_logins_temporarily_lock_account(): void
    {
        $this->seed();
        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $admin->email,
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $admin->refresh();
        $this->assertSame(5, $admin->failed_login_count);
        $this->assertNotNull($admin->account_locked_at);

        $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'Admin@12345',
        ])->assertStatus(423);
    }

    public function test_successful_login_resets_failed_counter_after_lock_window(): void
    {
        $this->seed();
        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $admin->update(['failed_login_count' => 5, 'account_locked_at' => now()->subMinutes(16)]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'Admin@12345',
        ])->assertOk()->assertJsonStructure(['token']);

        $admin->refresh();
        $this->assertSame(0, $admin->failed_login_count);
        $this->assertNull($admin->account_locked_at);
        $this->assertNotNull($admin->last_login_ip);
    }

    public function test_expired_password_blocks_login_without_incrementing_failures(): void
    {
        $this->seed();
        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $admin->update(['password_expires_at' => now()->subDay()]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'Admin@12345',
        ])->assertForbidden()->assertJsonPath('message', 'Password expired. Please contact administrator or reset your password.');

        $this->assertSame(0, $admin->fresh()->failed_login_count);
    }
    // UI-REDESIGN END
}
