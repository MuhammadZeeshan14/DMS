<?php

namespace Tests\Feature;

use App\Models\{DocumentApproval, Employee, File, Folder, Permission};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class DocumentApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Employee $admin;
    private Employee $author;
    private Employee $reviewer;
    private File $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();

        $this->admin = Employee::where('email', 'admin@dms.local')->firstOrFail();
        $this->author = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-WF-AUTH',
            'name' => 'Workflow Author',
            'email' => 'workflow.author@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);
        $this->reviewer = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-WF-REV',
            'name' => 'Workflow Reviewer',
            'email' => 'workflow.reviewer@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        Permission::whereIn('permission_name', ['view_files', 'edit_files', 'approve_files'])->get()
            ->each(function (Permission $permission) {
                $scope = $permission->permission_name === 'approve_files' ? 'own_dept' : 'own_dept';
                $this->reviewer->permissions()->attach($permission->id, ['data_scope' => $scope]);
            });
        Permission::whereIn('permission_name', ['view_files', 'edit_files'])->get()
            ->each(fn (Permission $permission) => $this->author->permissions()->attach($permission->id, ['data_scope' => 'own_dept']));

        $folder = Folder::create([
            'name' => 'Workflow Documents',
            'visibility_scope' => 'dept',
            'created_by' => $this->author->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/workflow/source.txt', 'approval text');
        $this->file = File::create([
            'folder_id' => $folder->id,
            'name' => 'Approval Memo',
            'file_path' => 'documents/workflow/source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Memo',
            'file_size' => 13,
            'checksum' => hash('sha256', 'approval text'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->author->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: document approval workflow regression coverage
    public function test_author_can_submit_document_and_reviewer_sees_it_in_inbox(): void
    {
        $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'assigned_to' => $this->reviewer->id,
                'comments' => 'Ready for policy review.',
                'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.assigned_to.id', $this->reviewer->id)
            ->assertJsonPath('data.revision_notes', null);

        $this->assertDatabaseHas('document_approvals', [
            'file_id' => $this->file->id,
            'requested_by' => $this->author->id,
            'assigned_to' => $this->reviewer->id,
            'status' => 'pending',
        ]);
        $this->assertSame('pending_approval', $this->file->fresh()->getMeta('status'));

        $this->actingAs($this->reviewer, 'sanctum')
            ->getJson('/api/v1/workflows/approvals')
            ->assertOk()
            ->assertJsonPath('data.0.file.name', 'Approval Memo');
    }

    public function test_due_approval_reminders_escalate_overdue_requests(): void
    {
        $approvalId = $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'assigned_to' => $this->reviewer->id,
                'due_at' => now()->subHour()->format('Y-m-d H:i:s'),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->reviewer, 'sanctum')
            ->postJson('/api/v1/workflows/approvals/reminders')
            ->assertOk()
            ->assertJsonPath('data.reminded', 1)
            ->assertJsonPath('data.escalated', 1);

        $approval = DocumentApproval::findOrFail($approvalId);
        $this->assertNotNull($approval->reminder_sent_at);
        $this->assertNotNull($approval->escalated_at);
        $this->assertDatabaseHas('dms_notifications', ['employee_id' => $this->reviewer->id, 'type' => 'approval_due_reminder']);
        $this->assertDatabaseHas('dms_notifications', ['type' => 'approval_escalated']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'approval_reminder_escalation_run']);
    }

    public function test_reviewer_can_request_revision_from_pending_approval(): void
    {
        $approvalId = $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'assigned_to' => $this->reviewer->id,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->reviewer, 'sanctum')
            ->postJson("/api/v1/approvals/{$approvalId}/revision", ['decision_notes' => 'Please attach the signed annex.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.revision_notes', 'Please attach the signed annex.');

        $this->assertSame('rejected', $this->file->fresh()->getMeta('status'));
        $this->assertSame('Please attach the signed annex.', $this->file->fresh()->getMeta('revision_notes'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'request_revision']);
        $this->assertDatabaseHas('dms_notifications', ['employee_id' => $this->author->id, 'type' => 'approval_revision_requested']);
    }

    public function test_reviewer_can_approve_and_reject_pending_approval_requests(): void
    {
        $approval = $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'assigned_to' => $this->reviewer->id,
            ])
            ->json('data.id');

        $this->actingAs($this->reviewer, 'sanctum')
            ->postJson("/api/v1/approvals/{$approval}/approve", ['decision_notes' => 'Looks good.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.decided_by.id', $this->reviewer->id);

        $this->assertSame('approved', $this->file->fresh()->getMeta('status'));

        $secondApproval = $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'comments' => 'Please review the revised draft.',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->reviewer, 'sanctum')
            ->postJson("/api/v1/approvals/{$secondApproval}/reject", ['decision_notes' => 'Needs correction.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertSame('rejected', $this->file->fresh()->getMeta('status'));
    }

    public function test_preview_and_workflow_inbox_render_approval_controls(): void
    {
        $this->actingAs($this->author, 'sanctum')
            ->get(route('files.show', $this->file->id))
            ->assertOk()
            ->assertSee('Approval workflow')
            ->assertSee('Submit for Approval');

        DocumentApproval::create([
            'file_id' => $this->file->id,
            'requested_by' => $this->author->id,
            'assigned_to' => $this->reviewer->id,
            'status' => 'pending',
            'requested_at' => now(),
        ]);

        $this->actingAs($this->reviewer, 'sanctum')
            ->get(route('workflow.inbox'))
            ->assertOk()
            ->assertSee('Workflow inbox')
            ->assertSee('Approval Memo')
            ->assertSee('Approve');
    }
    // UI-REDESIGN END
}
