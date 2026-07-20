<?php

namespace Tests\Feature;

use Tests\TestCase;

// UI-REDESIGN START: guest shell rendering regression coverage
class UiRenderingTest extends TestCase
{
    public function test_login_page_renders_the_themed_guest_shell(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertSee('data-theme-toggle', false)
            ->assertSee('/build/assets/app-', false);
    }

    public function test_password_recovery_page_uses_the_guest_shell(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('Reset your password')
            ->assertSee('Back to sign in');
    }
}
// UI-REDESIGN END
