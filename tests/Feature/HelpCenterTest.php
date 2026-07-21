<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpCenterTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
    }

    // UI-REDESIGN START: help center regression coverage
    public function test_help_center_page_renders_for_authenticated_users(): void
    {
        $this->actingAs($this->admin)
            ->get(route('help.index'))
            ->assertOk()
            ->assertSee('Help center')
            ->assertSee('Document workspace')
            ->assertSee('Your available actions');
    }

    public function test_help_api_returns_role_aware_available_actions(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/help')
            ->assertOk()
            ->assertJsonPath('data.product', 'DMS Pro')
            ->assertJsonPath('data.available_actions.upload_documents', true)
            ->assertJsonPath('data.available_actions.administer_system', true)
            ->assertJsonStructure(['data' => ['sections', 'available_actions']]);
    }

    public function test_guest_cannot_access_help_center(): void
    {
        $this->get(route('help.index'))->assertRedirect(route('login'));
    }
    // UI-REDESIGN END
}
