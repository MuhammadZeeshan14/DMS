<?php

use App\Http\Controllers\Api\{AiController, AuthController, FileController, FolderController, OrganizationController, EmployeeController, ProfileController, SearchController};
use App\Support\UserDataScope;
use Illuminate\Support\Facades\Route;

// ── Public ────────────────────────────────────────────────────────────────────
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login');

    Route::middleware('throttle:auth-password-reset')->group(function () {
        Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.email');
        Route::post('/auth/reset-password',  [AuthController::class, 'resetPassword'])->name('password.reset');
    });
    // Note: files.stream signed URL is handled by web.php route

    // ── Public cascade dropdowns for registration page (no auth required) ──
    // These use the dropdown helpers which return plain arrays (not paginated)
    // URL: /api/v1/public/organizations
    //      /api/v1/public/companies?organization_id=1
    //      /api/v1/public/offices?company_id=1
    //      /api/v1/public/departments?office_id=1
    //      /api/v1/public/sub-departments?department_id=1
    Route::prefix('public')->middleware('throttle:public-api')->group(function () {
        Route::get('/organizations',    [OrganizationController::class, 'dropdownOrganizations']);
        Route::get('/companies',        [OrganizationController::class, 'dropdownCompanies']);
        Route::get('/offices',          [OrganizationController::class, 'dropdownOffices']);
        Route::get('/departments',      [OrganizationController::class, 'dropdownDepartments']);
        Route::get('/sub-departments',  [OrganizationController::class, 'dropdownSubDepartments']);
    });
});

// ── Authenticated ─────────────────────────────────────────────────────────────
Route::prefix('v1')->middleware(['auth:sanctum','employee.active','throttle:api'])->group(function () {

    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me',      [AuthController::class, 'me']);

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
            \App\Support\EmployeeScope::dropdownEmployees($r->user())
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
    Route::get('/folders/{folder}',[FolderController::class,'show']);
    Route::middleware('permission:manage_folders')->group(function () {
        Route::post('/folders',                    [FolderController::class,'store']);
        Route::put('/folders/{folder}',            [FolderController::class,'update']);
        Route::patch('/folders/{folder}/move',     [FolderController::class,'move']);
        Route::delete('/folders/{folder}',         [FolderController::class,'destroy']);
    });

    // Form 3 — Document Upload
    Route::middleware('permission:upload_files')->middleware('throttle:uploads')->group(function () {
        Route::post('/files', [FileController::class,'upload']);
    });
    Route::get('/files',                         [FileController::class,'index']);
    Route::get('/files/{file}',                  [FileController::class,'show']);
    Route::get('/files/{file}/download',         [FileController::class,'download']);
    Route::get('/files/{file}/versions',         [FileController::class,'versions']);
    Route::get('/files/{file}/compare',          [FileController::class,'compare']);
    Route::middleware('permission:edit_files')->group(function () {
        Route::patch('/files/{file}/metadata',   [FileController::class,'updateMetadata']);
        Route::post('/files/{file}/ai/apply-tags', [AiController::class, 'applyTags']);
        Route::post('/files/{file}/ai/reprocess',  [AiController::class, 'reprocess']);
    });
    Route::middleware('permission:manage_permissions')->group(function () {
        Route::post('/files/{file}/permissions', [FileController::class,'updatePermissions']);
    });
    Route::middleware('permission:delete_files')->group(function () {
        Route::delete('/files/{file}',           [FileController::class,'destroy']);
    });

    // Check-In / Check-Out (FIXED: these routes were missing from the API)
    Route::post('/files/{file}/checkout',        [FileController::class,'checkout']);
    Route::post('/files/{file}/checkin',         [FileController::class,'checkin']);
    Route::post('/files/{file}/rollback',        [FileController::class,'rollback'])->middleware('permission:edit_files');

    // File ID helpers (used by upload modal)
    Route::get('/files/check-id',   [\App\Http\Controllers\FileController::class,'checkId']);
    Route::get('/files/generate-id',[\App\Http\Controllers\FileController::class,'generateId']);

    // Profile (self-service)
    Route::get('/profile',            [ProfileController::class, 'show']);
    Route::put('/profile',            [ProfileController::class, 'update']);
    Route::put('/profile/password',   [ProfileController::class, 'changePassword']);
    Route::delete('/profile/account', [ProfileController::class, 'destroy']);

    // Search (Basic + Advanced)
    Route::get('/search', [SearchController::class,'index']);

    // Saved Searches (FIXED: these routes were completely missing from the API)
    Route::post('/search/save',             [SearchController::class,'store']);
    Route::get('/search/saved',             [SearchController::class,'saved']);
    Route::delete('/search/saved/{id}',     [SearchController::class,'destroy']);

});