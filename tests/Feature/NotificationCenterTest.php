<?php

namespace Tests\Feature;

use App\Models\{DmsNotification, Employee, File, Folder, Permission};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class NotificationCenterTest extends TestCase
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
            'employee_code' => 'EMP-NOT-AUTH',
            'name' => 'Notification Author',
            'email' => 'notification.author@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);
        $this->reviewer = Employee::create([
            'sub_department_id' => $this->admin->sub_department_id,
            'employee_code' => 'EMP-NOT-REV',
            'name' => 'Notification Reviewer',
            'email' => 'notification.reviewer@dms.local',
            'password' => Hash::make('Password123!'),
            'employment_status' => 'active',
            'is_active' => true,
            'is_deleted' => false,
        ]);

        Permission::whereIn('permission_name', ['view_files', 'edit_files'])->get()
            ->each(fn (Permission $permission) => $this->author->permissions()->attach($permission->id, ['data_scope' => 'own_dept']));
        Permission::whereIn('permission_name', ['view_files', 'edit_files', 'approve_files'])->get()
            ->each(fn (Permission $permission) => $this->reviewer->permissions()->attach($permission->id, ['data_scope' => 'own_dept']));

        $folder = Folder::create([
            'name' => 'Notification Documents',
            'visibility_scope' => 'dept',
            'created_by' => $this->author->id,
            'is_deleted' => false,
        ]);
        Storage::disk('local')->put('documents/notifications/source.txt', 'notification text');
        $this->file = File::create([
            'folder_id' => $folder->id,
            'name' => 'Notification Memo',
            'file_path' => 'documents/notifications/source.txt',
            'file_type' => 'text/plain',
            'document_type' => 'Memo',
            'file_size' => 17,
            'checksum' => hash('sha256', 'notification text'),
            'version' => 1,
            'virus_scan_status' => 'clean',
            'uploaded_by' => $this->author->id,
            'is_deleted' => false,
        ]);
    }

    // UI-REDESIGN START: notification center regression coverage
    public function test_approval_submission_creates_unread_reviewer_notification(): void
    {
        $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'assigned_to' => $this->reviewer->id,
                'comments' => 'Please review.',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('dms_notifications', [
            'employee_id' => $this->reviewer->id,
            'type' => 'approval_requested',
            'title' => 'Document approval requested',
            'read_at' => null,
        ]);

        $notificationId = DmsNotification::where('employee_id', $this->reviewer->id)->firstOrFail()->id;
        $this->actingAs($this->reviewer, 'sanctum')
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('count', 1);

        $this->actingAs($this->reviewer, 'sanctum')
            ->postJson("/api/v1/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_approval_decision_notifies_requester_and_center_can_mark_all_read(): void
    {
        $approvalId = $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/approval/submit", [
                'assigned_to' => $this->reviewer->id,
            ])
            ->json('data.id');

        $this->actingAs($this->reviewer, 'sanctum')
            ->postJson("/api/v1/approvals/{$approvalId}/approve", ['decision_notes' => 'Approved.'])
            ->assertOk();

        $this->assertDatabaseHas('dms_notifications', [
            'employee_id' => $this->author->id,
            'type' => 'approval_decided',
            'title' => 'Document approved',
            'read_at' => null,
        ]);

        $this->actingAs($this->author, 'sanctum')
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notification center')
            ->assertSee('Document approved');

        $this->actingAs($this->author, 'sanctum')
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, DmsNotification::where('employee_id', $this->author->id)->whereNull('read_at')->count());
    }

    public function test_document_sharing_creates_recipient_notification(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/files/{$this->file->id}/permissions", [
                'mode' => 'sync',
                'permissions' => [['employee_id' => $this->reviewer->id, 'permission' => 'view']],
            ])
            ->assertOk();

        $this->assertDatabaseHas('dms_notifications', [
            'employee_id' => $this->reviewer->id,
            'type' => 'document_shared',
            'title' => 'Document shared with you',
            'read_at' => null,
        ]);

        $this->actingAs($this->reviewer, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'document_shared')
            ->assertJsonPath('meta.unread_count', 1);
    }
    // UI-REDESIGN END
}
