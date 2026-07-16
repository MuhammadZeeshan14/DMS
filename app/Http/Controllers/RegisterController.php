<?php
// ══════════════════════════════════════════════════════
// app/Http/Controllers/RegisterController.php
// Self-service registration for new users (pending admin approval)
// ══════════════════════════════════════════════════════
namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SubDepartment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class RegisterController extends Controller
{
    private function ensureRegistrationAllowed(): void
    {
        if (! config('dms.allow_registration', false)) {
            abort(404);
        }
    }

    /**
     * GET /register
     * Show the registration form
     */
    public function showForm()
    {
        $this->ensureRegistrationAllowed();

        if (Auth::check()) return redirect()->route('dashboard');

        $organizations = Organization::orderBy('name')->get(['id', 'name']);

        return view('auth.register', compact('organizations'));
    }

    /**
     * POST /register
     * Process new user registration
     * Creates an account with is_active = false (pending admin approval)
     */
    public function register(Request $request)
    {
        $this->ensureRegistrationAllowed();

        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'email'             => 'required|email|unique:employees,email',
            'password'          => 'required|string|min:8|confirmed',
            'phone'             => 'nullable|string|max:20',
            'designation'       => 'nullable|string|max:255',
            'sub_department_id' => 'required|exists:sub_departments,id',
        ], [
            'email.unique'             => 'This email is already registered.',
            'password.confirmed'       => 'Password confirmation does not match.',
            'sub_department_id.exists' => 'Please select a valid department.',
        ]);

        $employee = Employee::create([
            'name'              => $validated['name'],
            'email'             => $validated['email'],
            'password'          => Hash::make($validated['password']),
            'phone'             => $validated['phone'] ?? null,
            'designation'       => $validated['designation'] ?? 'Employee',
            'sub_department_id' => $validated['sub_department_id'],
            'employment_status' => 'active',
            'is_active'         => false, // Requires admin approval
            'joining_date'      => now()->toDateString(),
        ]);

        // Assign default "Viewer" role
        $viewerRole = Role::where('role_name', 'Viewer')->first();
        if ($viewerRole) {
            $employee->roles()->attach($viewerRole->id);
        }

        return redirect()->route('login')
            ->with('success', 'Registration submitted! Your account is pending administrator approval. You will be notified once activated.');
    }
}