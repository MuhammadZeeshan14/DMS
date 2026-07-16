<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\DepartmentEmployeeController;
use App\Http\Controllers\DocumentApprovalController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\OcrController;
use App\Http\Controllers\AdminOcrController;
use App\Http\Controllers\AdminCustomFieldController;
use App\Http\Controllers\BarcodeLabelController;
use App\Http\Controllers\Web\AuthController as WebAuthController;
use App\Models\ActivityLog;

// Root - redirect based on auth state
Route::get('/', function () {
    if (Auth::check()) return redirect()->route('dashboard');
    return redirect()->route('login');
});

// ── Auth (guest) ──────────────────────────────────────────────────────────────
Route::get('/login', function () {
    if (Auth::check()) return redirect()->route('dashboard');
    return view('auth.login');
})->name('login');

// Registration (self-service — pending admin approval)
Route::middleware('throttle:auth-register')->group(function () {
    Route::get('/register', [RegisterController::class, 'showForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->name('register.submit');
});

// Password reset (stub — shows basic page)
Route::get('/forgot-password', function () {
    return view('auth.forgot-password');
})->name('password.request');

Route::post('/login', [WebAuthController::class, 'login'])
    ->middleware('throttle:auth-login')
    ->name('login.post');

// Logout — requires active session; revokes all API tokens
Route::post('/logout', function (\Illuminate\Http\Request $request) {
    if ($user = Auth::user()) {
        ActivityLog::record('logout', $user);
        $user->tokens()->delete();
    }
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect()->route('login');
})->middleware('auth:sanctum')->name('auth.logout');

// Signed download stream — no auth middleware, verified by signature
Route::get('/files/{file}/stream', [FileController::class, 'stream'])->name('files.stream');

// ── Protected web routes ──────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'employee.active'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/export.csv', [ReportsController::class, 'export'])->name('reports.export');

    // ── Profile Settings ───────────────────────────────────────────────────────
    Route::get('/profile',                [ProfileController::class, 'index'])->name('profile.index');
    Route::put('/profile',                [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password',       [ProfileController::class, 'changePassword'])->name('profile.password');
    Route::post('/profile/avatar',        [ProfileController::class, 'uploadAvatar'])->name('profile.avatar');
    Route::delete('/profile/avatar',      [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');
    Route::delete('/profile/account',   [ProfileController::class, 'deleteAccount'])->name('profile.account.delete');

    // ── Activity log (users see own; admins see all via same controller) ───────
    Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

    // ── Document approval workflow ─────────────────────────────────────────────
    Route::get('/approvals', [DocumentApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/approvals/{file}/approve-dept', [DocumentApprovalController::class, 'approveDept'])->name('approvals.approve-dept');
    Route::post('/approvals/{file}/approve-system', [DocumentApprovalController::class, 'approveSystem'])->name('approvals.approve-system');
    Route::post('/approvals/{file}/reject', [DocumentApprovalController::class, 'reject'])->name('approvals.reject');
    Route::post('/approvals/{file}/resubmit', [DocumentApprovalController::class, 'resubmit'])->name('approvals.resubmit');

    // ── Department manager: team within their department only ─────────────────
    Route::middleware('permission:manage_employees')->prefix('department')->group(function () {
        Route::get('/employees', [DepartmentEmployeeController::class, 'index'])->name('department.employees');
        Route::get('/employees/create', [DepartmentEmployeeController::class, 'create'])->name('department.employees.create');
        Route::post('/employees', [DepartmentEmployeeController::class, 'store'])->name('department.employees.store');
        Route::patch('/employees/{employee}/approve', [DepartmentEmployeeController::class, 'approve'])->name('department.employees.approve');
        Route::patch('/employees/{employee}/deactivate', [DepartmentEmployeeController::class, 'deactivate'])->name('department.employees.deactivate');
        Route::post('/employees/{employee}/reset-password', [DepartmentEmployeeController::class, 'resetPassword'])->name('department.employees.reset-password');
        Route::post('/employees/{employee}/roles', [DepartmentEmployeeController::class, 'updateRoles'])->name('department.employees.roles');
    });

    // Custom field definitions for upload/edit forms
    Route::get('/api/custom-fields', [AdminCustomFieldController::class, 'apiList'])->name('custom-fields.api');

    // ── Admin Panel ────────────────────────────────────────────────────────────
    Route::middleware(['admin'])->prefix('admin')->group(function () {
        Route::get('/employees/create',                               [AdminController::class, 'createEmployee'])->name('admin.employees.create');
        Route::post('/employees',                                     [AdminController::class, 'storeEmployee'])->name('admin.employees.store');
        Route::get('/employees',                                      [AdminController::class, 'employees'])->name('admin.employees');
        Route::get('/employees/pending',                              [AdminController::class, 'pendingEmployees'])->name('admin.pending');
        Route::patch('/employees/{employee}/approve',                 [AdminController::class, 'approveEmployee'])->name('admin.employees.approve');
        Route::patch('/employees/{employee}/deactivate',              [AdminController::class, 'deactivateEmployee'])->name('admin.employees.deactivate');
        Route::patch('/employees/{employee}/reject',                  [AdminController::class, 'rejectEmployee'])->name('admin.employees.reject');
        Route::post('/employees/{employee}/roles',                    [AdminController::class, 'updateEmployeeRoles'])->name('admin.employees.roles');
        Route::get('/employees/{employee}/permissions',               [AdminController::class, 'employeePermissions'])->name('admin.employees.permissions');
        Route::post('/employees/{employee}/permissions',              [AdminController::class, 'updateEmployeePermissions'])->name('admin.employees.permissions.update');
        Route::post('/employees/{employee}/reset-password',           [AdminController::class, 'resetEmployeePassword'])->name('admin.employees.reset-password');
        Route::get('/roles',                                          [AdminController::class, 'roles'])->name('admin.roles');
        Route::get('/activity',                                       [AdminController::class, 'activity'])->name('admin.activity');
        Route::get('/ocr',                                            [AdminOcrController::class, 'index'])->name('admin.ocr');
        Route::get('/custom-fields',                                  [AdminCustomFieldController::class, 'index'])->name('admin.custom-fields');
        Route::post('/custom-fields',                                 [AdminCustomFieldController::class, 'store'])->name('admin.custom-fields.store');
        Route::put('/custom-fields/{customField}',                    [AdminCustomFieldController::class, 'update'])->name('admin.custom-fields.update');
        Route::delete('/custom-fields/{customField}',                 [AdminCustomFieldController::class, 'destroy'])->name('admin.custom-fields.destroy');
        Route::get('/pending-count',                                  [AdminController::class, 'pendingCount'])->name('admin.pending-count');
        Route::get('/organizations',                                  [AdminController::class, 'organizations'])->name('admin.organizations');
        Route::post('/organizations',                                 [AdminController::class, 'storeOrganization'])->name('admin.organizations.store');
        Route::post('/organizations/{org}/companies',                 [AdminController::class, 'storeCompany'])->name('admin.organizations.company.store');
        Route::post('/companies/{company}/offices',                   [AdminController::class, 'storeOffice'])->name('admin.offices.store');
        Route::post('/offices/{office}/departments',                  [AdminController::class, 'storeDepartment'])->name('admin.departments.store');
        Route::post('/departments/{dept}/sub-departments',            [AdminController::class, 'storeSubDepartment'])->name('admin.subdepartments.store');
        Route::delete('/organizations/{org}',                         [AdminController::class, 'destroyOrganization'])->name('admin.organizations.destroy');
        Route::delete('/companies/{company}',                         [AdminController::class, 'destroyCompany'])->name('admin.companies.destroy');
        Route::delete('/offices/{office}',                            [AdminController::class, 'destroyOffice'])->name('admin.offices.destroy');
        Route::delete('/departments/{dept}',                          [AdminController::class, 'destroyDepartment'])->name('admin.departments.destroy');
        Route::delete('/sub-departments/{sub}',                       [AdminController::class, 'destroySubDepartment'])->name('admin.subdepartments.destroy');
    });

    // Documents / Folders
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/folders/create', [DocumentController::class, 'createFolder'])->name('folder.create');
    Route::get('/folders/{folder}',            [DocumentController::class, 'show'])->name('folder.show');
    Route::get('/folders/{folder}/files',      [DocumentController::class, 'subfolder'])->name('folder.subfolder');
    Route::get('/folders/{folder}/edit', [FolderController::class, 'edit'])->name('folder.edit');

    // Files
    Route::get('/files/recent',                [DocumentController::class, 'recent'])->name('files.recent');
    Route::get('/files/check-id',              [FileController::class, 'checkId'])->name('files.check-id');
    Route::get('/files/generate-id',           [FileController::class, 'generateId'])->name('files.generate-id');
    Route::get('/files/{file}',                [FileController::class, 'show'])->name('files.show');
    Route::get('/files/{file}/edit',           [FileController::class, 'edit'])->name('files.edit');
    Route::put('/files/{file}',                [FileController::class, 'update'])->name('files.update');
    Route::post('/files/upload',               [FileController::class, 'upload'])->middleware('throttle:uploads')->name('files.upload');
    Route::get('/files/{file}/download',       [FileController::class, 'download'])->name('files.download');
    Route::delete('/files/{file}',             [FileController::class, 'destroy'])->name('files.destroy');
    Route::post('/files/{file}/checkout',      [FileController::class, 'checkout'])->name('files.checkout');
    Route::post('/files/{file}/checkin',       [FileController::class, 'checkin'])->name('files.checkin');
    Route::post('/files/{file}/ocr/reprocess', [OcrController::class, 'reprocess'])->name('files.ocr.reprocess');
    Route::get('/files/{file}/barcode.png', [BarcodeLabelController::class, 'barcodeImage'])->name('files.barcode.image');
    Route::get('/files/{file}/qr.png', [BarcodeLabelController::class, 'qrImage'])->name('files.qr.image');
    Route::get('/files/{file}/barcode/download', [BarcodeLabelController::class, 'downloadBarcode'])->name('files.barcode.download');
    Route::get('/files/{file}/qr/download', [BarcodeLabelController::class, 'downloadQr'])->name('files.qr.download');
    Route::get('/files/{file}/label', [BarcodeLabelController::class, 'printLabel'])->name('files.barcode.label');
    Route::post('/files/{file}/label/generate', [BarcodeLabelController::class, 'generate'])->name('files.barcode.generate');

    // Search
    Route::get('/search',                      [SearchController::class, 'basic'])->name('search.basic');
    Route::get('/search/advanced',             [SearchController::class, 'advanced'])->name('search.advanced');
    Route::get('/search/ocr',                  [SearchController::class, 'ocr'])->name('search.ocr');
    Route::get('/search/saved',                [SearchController::class, 'saved'])->name('search.saved');
    Route::post('/search/save',                [SearchController::class, 'saveSearch'])->name('search.save');
    Route::delete('/search/saved/{savedSearch}',[SearchController::class, 'destroySaved'])->name('search.saved.destroy');
    Route::get('/search/suggest',              [SearchController::class, 'suggest'])->name('search.suggest');
    // Explicit folder mutation routes (web layer proxies to API controller).
    // We do NOT use Route::resource / Route::apiResource here because the
    // FolderController is an API-only controller (no create/edit Blade views)
    // and the singular-prefix apiResource was incorrectly generating a
    // GET /folder/{folder}/edit → FolderController::edit() route that doesn't exist.
    Route::post(  '/folders',               [FolderController::class, 'store'])->name('folder.store');
    Route::put(   '/folders/{folder}',      [FolderController::class, 'update'])->name('folder.update');
    Route::patch( '/folders/{folder}/move', [FolderController::class, 'move'])->name('folder.move');
    Route::delete('/folders/{folder}',      [FolderController::class, 'destroy'])->name('folder.destroy');
});