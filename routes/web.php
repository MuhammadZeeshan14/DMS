<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentCommentController;
use App\Http\Controllers\ExternalDocumentLinkController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WorkflowController;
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
Route::get('/register', [RegisterController::class, 'showForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register'])->name('register.submit');

// Password reset (stub — shows basic page)
Route::get('/forgot-password', function () {
    return view('auth.forgot-password');
})->name('password.request');

// FIXED: Web login POST — creates a real Laravel session so Blade routes work.
// The old code only hit /api/v1/auth/login which returns a token but never
// sets a session, causing auth:sanctum guard to reject every web request.
Route::post('/login', function (\Illuminate\Http\Request $request) {
    $request->validate([
        'email'    => 'required|email',
        'password' => 'required|string',
    ]);

    $employee = \App\Models\Employee::where('email', $request->email)
        ->where('is_deleted', false)
        ->first();

    // UI-REDESIGN START: account lock and password expiry enforcement
    if ($employee?->account_locked_at && $employee->account_locked_at->greaterThan(now()->subMinutes(15))) {
        return response()->json(['message' => 'Account temporarily locked after repeated failed login attempts. Try again later or contact administrator.'], 423);
    }
    if ($employee?->account_locked_at && $employee->account_locked_at->lessThanOrEqualTo(now()->subMinutes(15))) {
        $employee->update(['failed_login_count' => 0, 'account_locked_at' => null]);
    }
    if (!$employee || !\Illuminate\Support\Facades\Hash::check($request->password, $employee->password)) {
        if ($employee) {
            $failed = ((int) $employee->failed_login_count) + 1;
            $employee->update([
                'failed_login_count' => $failed,
                'account_locked_at' => $failed >= 5 ? now() : null,
            ]);
            ActivityLog::record('failed_login', $employee, ['failed_login_count' => $failed]);
        }
        return response()->json(['message' => 'Incorrect credentials.'], 422);
    }
    if (!$employee->is_active) {
        return response()->json(['message' => 'Account deactivated. Contact administrator.'], 403);
    }
    if ($employee->employment_status === 'terminated') {
        return response()->json(['message' => 'Account terminated.'], 403);
    }
    if ($employee->password_expires_at && $employee->password_expires_at->isPast()) {
        return response()->json(['message' => 'Password expired. Please contact administrator or reset your password.'], 403);
    }

    // Create the web session
    Auth::login($employee);
    $request->session()->regenerate();
    $employee->update(['last_login_at' => now(), 'failed_login_count' => 0, 'account_locked_at' => null, 'last_login_ip' => $request->ip()]);
    // UI-REDESIGN END

    ActivityLog::record('login', $employee);

    // Also issue a Sanctum token so dms.js API calls keep working
    $token = $employee->createToken('dms-web')->plainTextToken;

    return response()->json([
        'success'  => true,
        'token'    => $token,
        'redirect' => '/dashboard',
    ]);
})->name('login.post');

// Logout
Route::post('/logout', function (\Illuminate\Http\Request $request) {
    if ($user = Auth::user()) {
        ActivityLog::record('logout', $user);
    }
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect()->route('login');
})->name('auth.logout');

// Signed download stream — no auth middleware, verified by signature
Route::get('/files/{file}/stream', [FileController::class, 'stream'])->name('files.stream');

// UI-REDESIGN START: public external document sharing routes
Route::get('/external-share/{token}', [ExternalDocumentLinkController::class, 'show'])->name('external-links.show');
Route::post('/external-share/{token}/unlock', [ExternalDocumentLinkController::class, 'unlock'])->name('external-links.unlock');
Route::get('/external-share/{token}/stream', [ExternalDocumentLinkController::class, 'stream'])->name('external-links.stream');
Route::get('/external-share/{token}/download', [ExternalDocumentLinkController::class, 'download'])->name('external-links.download');
// UI-REDESIGN END

// ── Protected web routes ──────────────────────────────────────────────────────
Route::middleware(['auth:sanctum'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // UI-REDESIGN START: help center web route
    Route::get('/help', [HelpController::class, 'index'])->name('help.index');
    // UI-REDESIGN END

    // ── Profile Settings ───────────────────────────────────────────────────────
    Route::get('/profile',                [ProfileController::class, 'index'])->name('profile.index');
    Route::put('/profile',                [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password',       [ProfileController::class, 'changePassword'])->name('profile.password');
    Route::post('/profile/avatar',        [ProfileController::class, 'uploadAvatar'])->name('profile.avatar');
    Route::delete('/profile/avatar',      [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');

    // ── Activity log (users see own; admins see all via same controller) ───────
    Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

    // UI-REDESIGN START: notification center web routes
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    // UI-REDESIGN END

    // UI-REDESIGN START: reports and analytics web routes
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    // UI-REDESIGN END

    // UI-REDESIGN START: archive management web routes
    Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::post('/archive/auto-archive', [ArchiveController::class, 'autoArchive'])->name('archive.auto-archive');
    Route::post('/files/{file}/archive', [ArchiveController::class, 'archive'])->name('files.archive');
    Route::post('/files/{file}/restore-archive', [ArchiveController::class, 'restore'])->name('files.archive.restore');
    Route::post('/files/{file}/legal-hold', [ArchiveController::class, 'legalHold'])->name('files.legal-hold');
    Route::post('/files/{file}/release-legal-hold', [ArchiveController::class, 'releaseLegalHold'])->name('files.legal-hold.release');
    Route::delete('/files/{file}/permanent-delete', [ArchiveController::class, 'permanentDelete'])->name('files.permanent-delete');
    // UI-REDESIGN END

    // UI-REDESIGN START: category management web routes
    Route::middleware('permission:manage_folders')->group(function () {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    });
    // UI-REDESIGN END

    // UI-REDESIGN START: document approval workflow routes
    Route::get('/workflow/inbox', [WorkflowController::class, 'inbox'])->name('workflow.inbox');
    Route::post('/workflow/reminders', [WorkflowController::class, 'runReminders'])->name('workflow.reminders');
    // UI-REDESIGN END

    // ── Admin Panel ────────────────────────────────────────────────────────────
    Route::middleware(['admin'])->prefix('admin')->group(function () {
        Route::get('/employees/create',                               [AdminController::class, 'createEmployee'])->name('admin.employees.create');
        Route::post('/employees',                                     [AdminController::class, 'storeEmployee'])->name('admin.employees.store');
        Route::get('/employees',                                      [AdminController::class, 'employees'])->name('admin.employees');
        Route::get('/employees/pending',                              [AdminController::class, 'pendingEmployees'])->name('admin.pending');
        Route::patch('/employees/{employee}/approve',                 [AdminController::class, 'approveEmployee'])->name('admin.employees.approve');
        Route::patch('/employees/{employee}/deactivate',              [AdminController::class, 'deactivateEmployee'])->name('admin.employees.deactivate');
        Route::post('/employees/{employee}/roles',                    [AdminController::class, 'updateEmployeeRoles'])->name('admin.employees.roles');
        Route::get('/employees/{employee}/permissions',               [AdminController::class, 'employeePermissions'])->name('admin.employees.permissions');
        Route::post('/employees/{employee}/permissions',              [AdminController::class, 'updateEmployeePermissions'])->name('admin.employees.permissions.update');
        Route::post('/employees/{employee}/reset-password',           [AdminController::class, 'resetEmployeePassword'])->name('admin.employees.reset-password');
        Route::get('/roles',                                          [AdminController::class, 'roles'])->name('admin.roles');
        Route::get('/activity',                                       [AdminController::class, 'activity'])->name('admin.activity');
        Route::get('/pending-count',                                  [AdminController::class, 'pendingCount'])->name('admin.pending-count');
        Route::get('/organizations',                                  [AdminController::class, 'organizations'])->name('admin.organizations');
        Route::post('/organizations',                                 [AdminController::class, 'storeOrganization'])->name('admin.organizations.store');
        Route::post('/organizations/{org}/companies',                 [AdminController::class, 'storeCompany'])->name('admin.organizations.company.store');
        Route::post('/companies/{company}/offices',                   [AdminController::class, 'storeOffice'])->name('admin.offices.store');
        Route::post('/offices/{office}/departments',                  [AdminController::class, 'storeDepartment'])->name('admin.departments.store');
        Route::post('/departments/{dept}/sub-departments',            [AdminController::class, 'storeSubDepartment'])->name('admin.subdepartments.store');
        Route::delete('/organizations/{org}',                         [AdminController::class, 'destroyOrganization'])->name('admin.organizations.destroy');
        // UI-REDESIGN START: backup and restore web routes
        Route::get('/backups',                                         [BackupController::class, 'index'])->name('admin.backups.index');
        Route::post('/backups',                                        [BackupController::class, 'store'])->name('admin.backups.store');
        Route::get('/backups/{filename}/download',                     [BackupController::class, 'download'])->name('admin.backups.download');
        Route::post('/backups/restore',                                [BackupController::class, 'restore'])->name('admin.backups.restore');
        // UI-REDESIGN END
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
    // UI-REDESIGN START: document viewer stream and comments routes
    Route::get('/files/{file}/preview-stream', [FileController::class, 'previewStream'])->name('files.preview-stream');
    Route::post('/files/{file}/comments',      [DocumentCommentController::class, 'store'])->name('files.comments.store');
    Route::delete('/comments/{comment}',       [DocumentCommentController::class, 'destroy'])->name('files.comments.destroy');
    // UI-REDESIGN END
    // UI-REDESIGN START: external document sharing management routes
    Route::get('/external-links',              [ExternalDocumentLinkController::class, 'manage'])->name('external-links.manage');
    Route::post('/files/{file}/external-links',[ExternalDocumentLinkController::class, 'store'])->name('files.external-links.store');
    Route::delete('/external-links/{externalLink}', [ExternalDocumentLinkController::class, 'revoke'])->name('external-links.revoke');
    // UI-REDESIGN END
    // UI-REDESIGN START: document favorite web routes
    Route::post('/files/{file}/favorite',       [FileController::class, 'favorite'])->name('files.favorite');
    Route::delete('/files/{file}/favorite',     [FileController::class, 'unfavorite'])->name('files.favorite.destroy');
    // UI-REDESIGN END
    Route::get('/files/{file}',                [FileController::class, 'show'])->name('files.show');
    Route::get('/files/{file}/edit',           [FileController::class, 'edit'])->name('files.edit');
    Route::put('/files/{file}',                [FileController::class, 'update'])->name('files.update');
    Route::post('/files/upload',               [FileController::class, 'upload'])->name('files.upload');
    Route::get('/files/{file}/download',       [FileController::class, 'download'])->name('files.download');
    Route::delete('/files/{file}',             [FileController::class, 'destroy'])->name('files.destroy');
    Route::post('/files/{file}/checkout',      [FileController::class, 'checkout'])->name('files.checkout');
    Route::post('/files/{file}/checkin',       [FileController::class, 'checkin'])->name('files.checkin');
    // UI-REDESIGN START: web document approval workflow routes
    Route::post('/files/{file}/approval/submit', [FileController::class, 'submitApproval'])->name('files.approval.submit');
    Route::post('/approvals/{approval}/approve', [FileController::class, 'approve'])->name('approvals.approve');
    Route::post('/approvals/{approval}/reject',  [FileController::class, 'reject'])->name('approvals.reject');
    Route::post('/approvals/{approval}/revision', [FileController::class, 'requestRevision'])->name('approvals.revision');
    // UI-REDESIGN END

    // Search
    Route::get('/search',                      [SearchController::class, 'basic'])->name('search.basic');
    Route::get('/search/advanced',             [SearchController::class, 'advanced'])->name('search.advanced');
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
