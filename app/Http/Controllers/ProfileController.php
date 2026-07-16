<?php
// ══════════════════════════════════════════════════════
// app/Http/Controllers/ProfileController.php
// Handles: profile page, update name/email, change password, upload avatar
// ══════════════════════════════════════════════════════
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Models\ActivityLog;
use App\Support\UserDataScope;
use App\Services\EmployeeAccountService;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    /**
     * GET /profile
     * Show the profile settings page
     */
    public function index()
    {
        $employee       = Auth::user()->load(['roles', 'permissions', 'subDepartment.department.office.company.organization']);
        $sidebarFolders = UserDataScope::rootFolders($employee)
            ->select('id', 'name', 'color')
            ->limit(20)
            ->get();

        return view('profile.index', compact('employee', 'sidebarFolders'));
    }

    /**
     * PUT /profile
     * Update name, email, phone, designation
     */
    public function update(Request $request)
    {
        $employee = Auth::user();

        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:employees,email,' . $employee->id,
            'phone'       => 'nullable|string|max:20',
            'designation' => 'nullable|string|max:255',
        ]);

        $employee->update($validated);

        ActivityLog::record($employee->id, 'profile_update', 'Employee', $employee->id, ['fields' => array_keys($validated)], $request);

        return redirect()->route('profile.index')->with('success', 'Profile updated successfully.');
    }

    /**
     * PUT /profile/password
     * Change password — requires current password verification
     */
    public function changePassword(Request $request)
    {
        $employee = Auth::user();

        $request->validate([
            'current_password' => 'required|string',
            'password'         => 'required|string|min:8|confirmed|different:current_password',
        ], [
            'password.different' => 'New password must be different from your current password.',
            'password.confirmed' => 'New password confirmation does not match.',
        ]);

        if (!Hash::check($request->current_password, $employee->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.'])->withInput();
        }

        $employee->update(['password' => Hash::make($request->password)]);

        // Revoke all existing tokens (force re-login on all devices)
        $employee->tokens()->delete();

        ActivityLog::record($employee->id, 'password_change', 'Employee', $employee->id, [], $request);

        // Log the user out and redirect to login with a message
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Password changed successfully. Please log in with your new password.');
    }

    /**
     * POST /profile/avatar
     * Upload / change profile photo
     */
    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $employee = Auth::user();

        // Delete old photo
        if ($employee->photo_path) {
            Storage::disk('public')->delete($employee->photo_path);
        }

        $path = $request->file('photo')->store('avatars', 'public');
        $employee->update(['photo_path' => $path]);

        return redirect()->route('profile.index')->with('success', 'Profile photo updated.');
    }

    /**
     * DELETE /profile/avatar
     * Remove profile photo
     */
    public function removeAvatar(Request $request)
    {
        $employee = Auth::user();

        if ($employee->photo_path) {
            Storage::disk('public')->delete($employee->photo_path);
            $employee->update(['photo_path' => null]);
        }

        return redirect()->route('profile.index')->with('success', 'Profile photo removed.');
    }

    /**
     * DELETE /profile/account
     * Self-service account deletion — anonymizes personal data and soft-deletes the account.
     */
    public function deleteAccount(Request $request, EmployeeAccountService $accountService)
    {
        $employee = Auth::user();

        $request->validate([
            'password' => 'required|string',
            'confirm'  => 'required|accepted',
        ], [
            'confirm.accepted' => 'You must confirm that you want to permanently delete your account.',
        ]);

        if (!Hash::check($request->password, $employee->password)) {
            return back()->withErrors(['password' => 'Current password is incorrect.'])->withInput();
        }

        ActivityLog::record($employee->id, 'account_deleted', 'Employee', $employee->id, [], $request);

        $accountService->deleteAndAnonymize($employee);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Your account has been deleted and your personal data has been anonymized.');
    }
}