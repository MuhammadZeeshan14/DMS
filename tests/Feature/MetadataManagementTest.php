<?php

namespace Tests\Feature;

use App\Models\{CustomFieldDefinition, Employee, File, Folder, SearchIndex};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MetadataManagementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private File $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $folder = Folder::create([
            'name' => 'Metadata Tests',
            'visibility_scope' => 'all_org',
            'created_by' => $this->admin->id,
            'is_deleted' => false,
        ]);

        $this->file = File::create([
            'folder_id' => $folder->id,
            'name' => 'metadata-source.txt',
            'file_path' => 'documents/metadata-source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Contract',
            'file_size' => 256,
            'checksum' => hash('sha256', 'metadata'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: metadata management regression coverage
    public function test_web_metadata_editor_updates_complete_srs_fields_and_reindexes(): void
    {
        $definition = CustomFieldDefinition::create([
            'document_type' => 'Contract',
            'field_name' => 'contract_value',
            'field_label' => 'Contract Value',
            'field_type' => 'number',
            'is_required' => true,
            'is_searchable' => true,
            'sort_order' => 1,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin, 'sanctum')->put("/files/{$this->file->id}", [
            'name' => 'Master Services Agreement',
            'document_type' => 'Contract',
            'file_id' => 'FILE-META-001',
            'document_number' => 'DOC-META-001',
            'reference_number' => 'REF-META-001',
            'subject' => 'Supplier onboarding',
            'department' => 'Legal',
            'category' => 'Contracts',
            'subcategory' => 'MSA',
            'author' => 'Legal Team',
            'owner' => 'Procurement',
            'status' => 'approved',
            'classification' => 'restricted',
            'confidentiality' => 'confidential',
            'effective_date' => '2026-07-01',
            'expiry_date' => '2027-07-01',
            'retention_date' => '2031-07-01',
            'barcode_value' => 'BAR-META-001',
            'qr_code_value' => 'QR-META-001',
            'tags' => 'legal, supplier, legal',
            'keywords' => 'msa, onboarding',
            'description' => 'Primary supplier contract.',
            'remarks' => 'Reviewed by legal operations.',
            'custom_fields' => [$definition->id => '125000'],
        ])->assertRedirect(route('files.show', $this->file->id));

        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $this->file->id,
            'meta_key' => 'document_number',
            'meta_value' => 'DOC-META-001',
        ]);
        $this->assertDatabaseHas('files_metadata', [
            'file_id' => $this->file->id,
            'meta_key' => 'tags',
            'meta_value' => 'legal, supplier',
        ]);
        $this->assertDatabaseHas('custom_field_values', [
            'file_id' => $this->file->id,
            'custom_field_definition_id' => $definition->id,
            'field_value' => '125000',
        ]);
        $this->assertStringContainsString('DOC-META-001', SearchIndex::where('file_id', $this->file->id)->value('searchable_text'));
        $this->assertStringContainsString('125000', SearchIndex::where('file_id', $this->file->id)->value('searchable_text'));
    }

    public function test_metadata_views_render_saved_srs_and_custom_fields(): void
    {
        $definition = CustomFieldDefinition::create([
            'document_type' => 'Contract',
            'field_name' => 'renewal_owner',
            'field_label' => 'Renewal Owner',
            'field_type' => 'text',
            'is_required' => false,
            'is_searchable' => true,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $this->file->setMeta('document_number', 'DOC-VIEW-001');
        $this->file->customFieldValues()->create([
            'custom_field_definition_id' => $definition->id,
            'field_key' => 'renewal_owner',
            'field_value' => 'Amina Khan',
            'value' => 'Amina Khan',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->get(route('files.edit', $this->file->id))
            ->assertOk()
            ->assertSee('Document Number')
            ->assertSee('DOC-VIEW-001')
            ->assertSee('Renewal Owner');

        $this->actingAs($this->admin, 'sanctum')
            ->get(route('files.show', $this->file->id))
            ->assertOk()
            ->assertSee('DOC-VIEW-001')
            ->assertSee('Amina Khan');
    }

    public function test_api_metadata_update_accepts_srs_fields_and_removes_blank_values(): void
    {
        $this->file->setMeta('remarks', 'Remove me');

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/v1/files/{$this->file->id}/metadata", [
                'document_number' => 'DOC-API-001',
                'classification' => 'confidential',
                'remarks' => '',
                'custom_contract_region' => 'EMEA',
            ])
            ->assertOk()
            ->assertJsonPath('data.metadata.document_number', 'DOC-API-001')
            ->assertJsonPath('data.metadata.classification', 'confidential');

        $this->assertDatabaseMissing('files_metadata', [
            'file_id' => $this->file->id,
            'meta_key' => 'remarks',
        ]);
        $this->assertDatabaseHas('custom_field_values', [
            'file_id' => $this->file->id,
            'field_key' => 'contract_region',
            'field_value' => 'EMEA',
        ]);
        $this->assertStringContainsString('EMEA', SearchIndex::where('file_id', $this->file->id)->value('searchable_text'));
    }

    public function test_advanced_search_filters_by_structured_metadata(): void
    {
        $this->file->setMeta('category', 'Contracts');
        $this->file->setMeta('department', 'Legal');
        $this->file->setMeta('classification', 'restricted');

        $this->actingAs($this->admin, 'sanctum')
            ->get('/search/advanced?category=Contracts&department=Legal&classification=restricted')
            ->assertOk()
            ->assertSee('metadata-source.txt');
    }
    // UI-REDESIGN END
}
