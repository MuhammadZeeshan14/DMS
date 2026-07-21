<?php

use App\Http\Controllers\Api\{ArchiveController, AuthController, BackupController, CategoryController, DocumentCommentController, ExternalDocumentLinkController, FileController, FolderController, HelpController, OrganizationController, EmployeeController, NotificationController, ReportController, SearchController};
use App\Support\UserDataScope;
use Illuminate\Support\Facades\Route;

// ── Public ────────────────────────────────────────────────────────────────────
Route::prefix('v1')->group(function () {
    Route::post('/auth/login',           [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.email');
    Route::post('/auth/reset-password',  [AuthController::class, 'resetPassword'])->name('password.reset');
    // Note: files.stream signed URL is handled by web.php route

    // ── Public cascade dropdowns for registration page (no auth required) ──
    // These use the dropdown helpers which return plain arrays (not paginated)
    // URL: /api/v1/public/organizations
    //      /api/v1/public/companies?organization_id=1
    //      /api/v1/public/offices?company_id=1
    //      /api/v1/public/departments?office_id=1
    //      /api/v1/public/sub-departments?department_id=1
    Route::prefix('public')->group(function () {
        Route::get('/organizations',    [OrganizationController::class, 'dropdownOrganizations']);
        Route::get('/companies',        [OrganizationController::class, 'dropdownCompanies']);
        Route::get('/offices',          [OrganizationController::class, 'dropdownOffices']);
        Route::get('/departments',      [OrganizationController::class, 'dropdownDepartments']);
        Route::get('/sub-departments',  [OrganizationController::class, 'dropdownSubDepartments']);
    });
});

// ── Authenticated ─────────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum','employee.active'])->group(function () {

    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me',      [AuthController::class, 'me']);
    // UI-REDESIGN: help center api endpoint
    Route::get('/help', [HelpController::class, 'index']);

    // Cascading dropdowns (used by all dynamic forms)
    Route::prefix('dropdowns')->group(function () {
        Route::get('/organizations',   [OrganizationController::class, 'dropdownOrganizations']);
        Route::get('/companies',       [OrganizationController::class, 'dropdownCompanies']);
        Route::get('/offices',         [OrganizationController::class, 'dropdownOffices']);
        Route::get('/departments',     [OrganizationController::class, 'dropdownDepartments']);
        Route::get('/sub-departments', [OrganizationController::class, 'dropdownSubDepartments']);
        Route::get('/roles', fn (\Illuminate\Http\Request $r) => response()->json(
            $r->user()->isAdmin()
                ? \App\Models\Role::all(['id', 'role_name'])
                : $r->user()->roles()->get(['roles.id', 'role_name'])
        ));
        Route::get('/permissions', fn (\Illuminate\Http\Request $r) => response()->json(
            $r->user()->isAdmin()
                ? \App\Models\Permission::all(['id', 'permission_name', 'description'])
                : $r->user()->permissions()->get(['permissions.id', 'permission_name', 'description'])
        ));
        Route::get('/employees', fn (\Illuminate\Http\Request $r) => response()->json(
            $r->user()->isAdmin()
                ? \App\Models\Employee::active()->select('id', 'name', 'employee_code', 'designation')->orderBy('name')->get()
                : collect([$r->user()->only(['id', 'name', 'employee_code', 'designation'])])
        ));
        Route::get('/folders', fn (\Illuminate\Http\Request $r) => response()->json(
            UserDataScope::folders($r->user())
                ->with('parent:id,name')
                ->select('id', 'name', 'parent_id')
                ->orderBy('name')
                ->get()
                ->map(fn ($f) => [
                    'id'        => $f->id,
                    'name'      => $f->parent ? $f->parent->name . ' / ' . $f->name : $f->name,
                    'parent_id' => $f->parent_id,
                ])
        ));
        // UI-REDESIGN START: category dropdown data
        Route::get('/categories', fn (\Illuminate\Http\Request $r) => response()->json(
            \App\Models\Category::query()
                ->where('org_id', (int) ($r->user()->loadMissing('subDepartment.department.office.company')->subDepartment?->department?->office?->company?->organization_id
                    ?? \App\Models\Organization::query()->value('id')))
                ->orderBy('name')
                ->get(['id', 'name', 'color', 'icon'])
        ));
        // UI-REDESIGN END
        Route::get('/document-types',  fn() => response()->json(['Contract','Policy','Invoice','Report','Memo','HR Document','Legal','Finance','Other']));
    });

    // Form 1 — Organization Hierarchy
    Route::middleware('permission:manage_organizations')->group(function () {
        Route::get('/organizations',                                                    [OrganizationController::class,'index']);
        Route::post('/organizations',                                                   [OrganizationController::class,'store']);
        Route::get('/organizations/{organization}',                                     [OrganizationController::class,'show']);
        Route::put('/organizations/{organization}',                                     [OrganizationController::class,'update']);
        Route::delete('/organizations/{organization}',                                  [OrganizationController::class,'destroy']);
        Route::get('/organizations/{organization}/companies',                           [OrganizationController::class,'indexCompanies']);
        Route::post('/organizations/{organization}/companies',                          [OrganizationController::class,'storeCompany']);
        Route::put('/organizations/{organization}/companies/{company}',                 [OrganizationController::class,'updateCompany']);
        Route::delete('/organizations/{organization}/companies/{company}',              [OrganizationController::class,'destroyCompany']);
        Route::get('/companies/{company}/offices',                                      [OrganizationController::class,'indexOffices']);
        Route::post('/companies/{company}/offices',                                     [OrganizationController::class,'storeOffice']);
        Route::put('/companies/{company}/offices/{office}',                             [OrganizationController::class,'updateOffice']);
        Route::delete('/companies/{company}/offices/{office}',                          [OrganizationController::class,'destroyOffice']);
        Route::get('/offices/{office}/departments',                                     [OrganizationController::class,'indexDepartments']);
        Route::post('/offices/{office}/departments',                                    [OrganizationController::class,'storeDepartment']);
        Route::put('/offices/{office}/departments/{department}',                        [OrganizationController::class,'updateDepartment']);
        Route::delete('/offices/{office}/departments/{department}',                     [OrganizationController::class,'destroyDepartment']);
        Route::get('/departments/{department}/sub-departments',                         [OrganizationController::class,'indexSubDepartments']);
        Route::post('/departments/{department}/sub-departments',                        [OrganizationController::class,'storeSubDepartment']);
        Route::put('/departments/{department}/sub-departments/{subDepartment}',         [OrganizationController::class,'updateSubDepartment']);
        Route::delete('/departments/{department}/sub-departments/{subDepartment}',      [OrganizationController::class,'destroySubDepartment']);
    });

    // UI-REDESIGN START: backup and restore api endpoints
    Route::middleware('permission:manage_organizations')->group(function () {
        Route::get('/backups', [BackupController::class, 'index']);
        Route::post('/backups', [BackupController::class, 'store']);
        Route::get('/backups/{filename}/download', [BackupController::class, 'download']);
        Route::post('/backups/restore', [BackupController::class, 'restore']);
    });
    // UI-REDESIGN END

    // Form 2 — Employees
    Route::get('/employees',            [EmployeeController::class,'index']);
    Route::get('/employees/{employee}', [EmployeeController::class,'show']);
    Route::middleware('permission:manage_employees')->group(function () {
        Route::post('/employees',                        [EmployeeController::class,'store']);
        Route::put('/employees/{employee}',              [EmployeeController::class,'update']);
        Route::delete('/employees/{employee}',           [EmployeeController::class,'destroy']);
        Route::patch('/employees/{employee}/deactivate', [EmployeeController::class,'deactivate']);
    });
    Route::middleware('permission:manage_roles')->group(function () {
        Route::post('/employees/{employee}/roles',       [EmployeeController::class,'assignRoles']);
        Route::post('/employees/{employee}/permissions', [EmployeeController::class,'assignPermissions']);
    });

    // Folders
    Route::get('/folders/tree',    [FolderController::class,'tree']);
    Route::get('/folders',         [FolderController::class,'index']);
    // UI-REDESIGN START: complete folder management endpoints
    Route::get('/folders/favorites', [FolderController::class,'favorites']);
    Route::post('/folders/{folder}/favorite', [FolderController::class,'favorite']);
    Route::delete('/folders/{folder}/favorite', [FolderController::class,'unfavorite']);
    Route::get('/folders/{folder}/statistics', [FolderController::class,'statistics']);
    // UI-REDESIGN END
    Route::get('/folders/{folder}',[FolderController::class,'show']);
    Route::middleware('permission:manage_folders')->group(function () {
        Route::post('/folders',                    [FolderController::class,'store']);
        Route::put('/folders/{folder}',            [FolderController::class,'update']);
        Route::patch('/folders/{folder}/move',     [FolderController::class,'move']);
        // UI-REDESIGN: recursive folder copy route
        Route::post('/folders/{folder}/copy',      [FolderController::class,'copy']);
        Route::delete('/folders/{folder}',         [FolderController::class,'destroy']);
    });
    Route::middleware('permission:manage_permissions')->group(function () {
        // UI-REDESIGN: explicit folder permission route
        Route::put('/folders/{folder}/permissions', [FolderController::class,'updatePermissions']);
    });

    // UI-REDESIGN START: category management api endpoints
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::middleware('permission:manage_folders')->group(function () {
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);
    });
    // UI-REDESIGN END

    // Form 3 — Document Upload
    Route::middleware('permission:upload_files')->group(function () {
        Route::post('/files', [FileController::class,'upload']);
        // UI-REDESIGN START: multiple and folder upload endpoints
        Route::post('/files/batch', [FileController::class,'uploadBatch']);
        Route::get('/files/batches/{batch}', [FileController::class,'batchStatus']);
        Route::get('/files/check-id',   [\App\Http\Controllers\FileController::class,'checkId']);
        Route::get('/files/generate-id',[\App\Http\Controllers\FileController::class,'generateId']);
        // UI-REDESIGN END
    });
    Route::get('/files',                         [FileController::class,'index']);
    // UI-REDESIGN START: document favorite api endpoints
    Route::get('/files/favorites',               [FileController::class,'favorites']);
    Route::post('/files/{file}/favorite',         [FileController::class,'favorite']);
    Route::delete('/files/{file}/favorite',       [FileController::class,'unfavorite']);
    // UI-REDESIGN END
    // UI-REDESIGN: document approval inbox endpoint
    Route::get('/workflows/approvals',           [FileController::class,'approvalInbox']);
    Route::post('/workflows/approvals/reminders',[FileController::class,'approvalReminders']);
    // UI-REDESIGN START: document viewer comments api endpoints
    Route::get('/files/{file}/comments',         [DocumentCommentController::class, 'index']);
    Route::post('/files/{file}/comments',        [DocumentCommentController::class, 'store']);
    Route::delete('/comments/{comment}',         [DocumentCommentController::class, 'destroy']);
    // UI-REDESIGN END
    Route::get('/files/{file}',                  [FileController::class,'show']);
    Route::get('/files/{file}/download',         [FileController::class,'download']);
    Route::get('/files/{file}/versions',         [FileController::class,'versions']);
    Route::middleware('permission:edit_files')->group(function () {
        Route::patch('/files/{file}/metadata',   [FileController::class,'updateMetadata']);
        // UI-REDESIGN: OCR retry endpoint preserves existing file permissions
        Route::post('/files/{file}/ocr/reprocess', [FileController::class,'reprocessOcr']);
        // UI-REDESIGN: version rollback endpoint preserves existing edit permissions
        Route::post('/files/{file}/rollback', [FileController::class,'rollback']);
        // UI-REDESIGN: document approval submission endpoint preserves existing edit permissions
        Route::post('/files/{file}/approval/submit', [FileController::class,'submitApproval']);
    });
    Route::middleware('permission:approve_files')->group(function () {
        // UI-REDESIGN START: document approval decision endpoints
        Route::post('/approvals/{approval}/approve', [FileController::class,'approve']);
        Route::post('/approvals/{approval}/reject',  [FileController::class,'reject']);
        Route::post('/approvals/{approval}/revision',[FileController::class,'requestRevision']);
        // UI-REDESIGN END
    });
    Route::middleware('permission:manage_permissions')->group(function () {
        Route::post('/files/{file}/permissions', [FileController::class,'updatePermissions']);
        // UI-REDESIGN START: external document sharing api endpoints
        Route::get('/external-links', [ExternalDocumentLinkController::class, 'index']);
        Route::post('/files/{file}/external-links', [ExternalDocumentLinkController::class, 'store']);
        Route::delete('/external-links/{externalLink}', [ExternalDocumentLinkController::class, 'destroy']);
        // UI-REDESIGN END
    });
    Route::middleware('permission:delete_files')->group(function () {
        Route::delete('/files/{file}',           [FileController::class,'destroy']);
    });

    // Check-In / Check-Out (FIXED: these routes were missing from the API)
    Route::post('/files/{file}/checkout',        [FileController::class,'checkout']);
    Route::post('/files/{file}/checkin',         [FileController::class,'checkin']);

    // Profile (self-service API — used by registration dropdowns)
    Route::get('/profile', fn(\Illuminate\Http\Request $r) => response()->json(['data' => $r->user()->load(['roles','permissions','subDepartment.department.office.company.organization'])]));
    Route::put('/profile', function (\Illuminate\Http\Request $r) {
        $d = $r->validate(['name'=>'required|string|max:255','email'=>'required|email|unique:employees,email,'.$r->user()->id,'phone'=>'nullable|string|max:20','designation'=>'nullable|string|max:255']);
        $r->user()->update($d);
        return response()->json(['message'=>'Profile updated.','data'=>$r->user()->fresh()]);
    });
    Route::put('/profile/password', function (\Illuminate\Http\Request $r) {
        $r->validate(['current_password'=>'required','password'=>'required|string|min:8|confirmed']);
        if (!\Illuminate\Support\Facades\Hash::check($r->current_password, $r->user()->password))
            return response()->json(['message'=>'Current password is incorrect.'],422);
        $r->user()->update([
            'password'=>\Illuminate\Support\Facades\Hash::make($r->password),
            // UI-REDESIGN: account security records API password change
            'password_changed_at' => now(),
            'password_expires_at' => null,
            'failed_login_count' => 0,
            'account_locked_at' => null,
        ]);
        $r->user()->tokens()->delete();
        return response()->json(['message'=>'Password changed. Please log in again.']);
    });

    // Search (Basic + Advanced)
    Route::get('/search', [SearchController::class,'index']);

    // UI-REDESIGN START: reports and analytics endpoint
    Route::get('/reports', [ReportController::class, 'index']);
    // UI-REDESIGN END

    // UI-REDESIGN START: archive management endpoints
    Route::get('/archive', [ArchiveController::class, 'index']);
    Route::get('/archive/retention-review', [ArchiveController::class, 'retentionReview']);
    Route::post('/archive/auto-archive', [ArchiveController::class, 'autoArchive']);
    Route::post('/files/{file}/archive', [ArchiveController::class, 'archive']);
    Route::post('/files/{file}/restore-archive', [ArchiveController::class, 'restore']);
    Route::post('/files/{file}/legal-hold', [ArchiveController::class, 'legalHold']);
    Route::post('/files/{file}/release-legal-hold', [ArchiveController::class, 'releaseLegalHold']);
    Route::delete('/files/{file}/permanent-delete', [ArchiveController::class, 'permanentDelete']);
    // UI-REDESIGN END

    // Saved Searches (FIXED: these routes were completely missing from the API)
    Route::post('/search/save',             [SearchController::class,'store']);
    Route::get('/search/saved',             [SearchController::class,'saved']);
    Route::delete('/search/saved/{id}',     [SearchController::class,'destroy']);

    // UI-REDESIGN START: notification center endpoints
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    // UI-REDESIGN END

});
