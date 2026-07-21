<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Folder;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
    }

    // UI-REDESIGN START: category management regression coverage
    public function test_manager_can_create_update_list_and_delete_unused_categories(): void
    {
        $orgId = Organization::query()->value('id');

        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/categories', [
                'name' => 'Finance',
                'color' => '#4F46E5',
                'icon' => 'bi-cash-stack',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Finance')
            ->assertJsonPath('data.org_id', $orgId)
            ->json('data');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/categories/{$created['id']}", [
                'name' => 'Finance Records',
                'color' => '#0F766E',
                'icon' => 'bi-archive-fill',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Finance Records');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Finance Records']);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/categories/{$created['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('categories', ['id' => $created['id']]);
    }

    public function test_folder_create_and_update_support_category_assignment(): void
    {
        $category = Category::create([
            'name' => 'Legal',
            'color' => '#7C3AED',
            'icon' => 'bi-shield-lock',
            'org_id' => Organization::query()->value('id'),
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/folders', [
                'name' => 'Contracts',
                'category_id' => $category->id,
                'visibility_scope' => 'all_org',
            ])
            ->assertCreated()
            ->assertJsonPath('data.category_id', $category->id);

        $folderId = $response->json('data.id');
        $this->assertDatabaseHas('folders', ['id' => $folderId, 'category_id' => $category->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/folders/{$folderId}", ['category_id' => null])
            ->assertOk()
            ->assertJsonPath('data.category_id', null);
    }

    public function test_category_in_use_cannot_be_deleted_until_folders_are_reassigned(): void
    {
        $category = Category::create([
            'name' => 'Operations',
            'color' => '#EA580C',
            'icon' => 'bi-diagram-3-fill',
            'org_id' => Organization::query()->value('id'),
        ]);
        $folder = Folder::create([
            'name' => 'SOPs',
            'category_id' => $category->id,
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/categories/{$category->id}")
            ->assertUnprocessable();

        $folder->update(['category_id' => null]);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/categories/{$category->id}")
            ->assertOk();
    }

    public function test_category_management_page_renders_for_folder_managers(): void
    {
        Category::create([
            'name' => 'Human Resources',
            'color' => '#DB2777',
            'icon' => 'bi-person-badge-fill',
            'org_id' => Organization::query()->value('id'),
        ]);

        $this->actingAs($this->admin)
            ->get('/categories')
            ->assertOk()
            ->assertSee('Folder categories')
            ->assertSee('Human Resources');
    }
    // UI-REDESIGN END
}
