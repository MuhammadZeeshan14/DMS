<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentFavoriteTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: document favorite regression coverage
    public function test_user_can_favorite_list_and_unfavorite_visible_document(): void
    {
        Storage::fake('local');
        $this->seed();

        $admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $folder = Folder::create([
            'name' => 'Favorite Docs',
            'visibility_scope' => 'all_org',
            'created_by' => $admin->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/favorites/doc.txt', 'favorite text');
        $file = File::create([
            'folder_id' => $folder->id,
            'name' => 'Pinned Procedure',
            'file_path' => 'documents/favorites/doc.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Procedure',
            'file_size' => 13,
            'checksum' => hash('sha256', 'favorite text'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $admin->id,
            'is_deleted' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/files/{$file->id}/favorite")
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/files/favorites')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Pinned Procedure');

        $this->actingAs($admin, 'sanctum')
            ->get(route('files.show', $file->id))
            ->assertOk()
            ->assertSee('Favorited');

        $this->actingAs($admin, 'sanctum')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Favorite documents')
            ->assertSee('Pinned Procedure');

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/files/{$file->id}/favorite")
            ->assertOk()
            ->assertJsonPath('is_favorite', false);

        $this->assertDatabaseMissing('document_favorites', ['file_id' => $file->id, 'employee_id' => $admin->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'unfavorite_document']);
    }
    // UI-REDESIGN END
}
