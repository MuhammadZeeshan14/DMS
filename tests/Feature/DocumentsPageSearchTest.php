<?php

namespace Tests\Feature;

use App\Models\{Employee, File, Folder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentsPageSearchTest extends TestCase
{
    use RefreshDatabase;

    // UI-REDESIGN START: My Documents scoped search regression coverage
    public function test_employee_my_documents_shows_their_assigned_folder_entry(): void
    {
        $this->seed();

        $marketingOfficer = Employee::where('email', 'hamson.marketing.officer@dms.local')->firstOrFail();

        $this->actingAs($marketingOfficer, 'sanctum')
            ->get(route('documents.index'))
            ->assertOk()
            ->assertSee('Marketing Officer')
            ->assertDontSee('Create First Folder')
            ->assertDontSee('No folders yet');
    }

    public function test_my_documents_search_is_scoped_to_visible_files(): void
    {
        $this->seed();

        $root = Folder::whereNull('parent_id')->where('name', 'A Hamson')->firstOrFail();
        $financeFolder = Folder::where('parent_id', $root->id)->where('name', 'Finance')->firstOrFail();
        $marketingFolder = Folder::where('parent_id', $root->id)->where('name', 'Marketing')->firstOrFail();

        $accountsOfficer = Employee::where('email', 'hamson.accounts.officer@dms.local')->firstOrFail();
        $marketingOfficer = Employee::where('email', 'hamson.marketing.officer@dms.local')->firstOrFail();

        $this->makeFile($financeFolder, $accountsOfficer, 'Accounts Visible Note.pdf');
        $this->makeFile($marketingFolder, $marketingOfficer, 'Marketing Hidden Note.pdf');

        $this->actingAs($accountsOfficer, 'sanctum')
            ->get(route('documents.index', ['title' => 'Note']))
            ->assertOk()
            ->assertSee('Accounts Visible Note.pdf')
            ->assertDontSee('Marketing Hidden Note.pdf');
    }

    private function makeFile(Folder $folder, Employee $uploader, string $name): File
    {
        return File::create([
            'folder_id' => $folder->id,
            'name' => $name,
            'file_path' => 'documents/test/'.$name,
            'file_type' => 'application/pdf',
            'document_type' => 'PDF',
            'file_size' => 100,
            'checksum' => hash('sha256', $name),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $uploader->id,
            'is_deleted' => false,
        ]);
    }
    // UI-REDESIGN END
}
