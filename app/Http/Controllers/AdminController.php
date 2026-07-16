<?php
namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Support\UserDataScope;
use App\Models\Office;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SubDepartment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    private function requireAdmin(): void
    {
        if (!Auth::user()?->isAdmin()) {
            abort(403, 'System administrator access required.');
        }
    }

    private function sidebarFolders()
    {
        return UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(20)
            ->get();
    }

    // ── FIXED: pending-count JSON endpoint (was 404) ──────────────
    public function pendingCount()
    {
        $this->requireAdmin();
        return response()->json(['count' => $this->pendingRegistrationsQuery()->count()]);
    }

    /** Self-registrations awaiting approval (not deactivated / terminated staff). */
    private function pendingRegistrationsQuery()
    {
        return Employee::query()
            ->where('is_active', false)
            ->where('is_deleted', false)
            // Self-registration never sets created_by; manager/admin create always does.
            ->whereNull('created_by')
            ->where(function ($q) {
                $q->whereNull('employment_status')
                    ->orWhereNotIn('employment_status', ['suspended', 'terminated']);
            });
    }

    // ── Employee Management ───────────────────────────────────────
    public function employees(Request $request)
    {
        $this->requireAdmin();
        $query = Employee::with(['roles', 'subDepartment.department.office.company'])
            ->where('is_deleted', false);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('name','LIKE',"%$s%")
                ->orWhere('email','LIKE',"%$s%")
                ->orWhere('employee_code','LIKE',"%$s%"));
        }
        if ($request->filled('status'))
            $query->where('is_active', $request->status === 'active');
        if ($request->filled('role'))
            $query->whereHas('roles', fn($q) => $q->where('role_name', $request->role));
        $employees      = $query->orderBy('name')->paginate(20)->appends($request->all());
        $roles          = Role::orderBy('role_name')->get();
        $pendingCount   = $this->pendingRegistrationsQuery()->count();
        $sidebarFolders = $this->sidebarFolders();
        return view('admin.employees', compact('employees', 'roles', 'pendingCount', 'sidebarFolders'));
    }

    public function pendingEmployees()
    {
        $this->requireAdmin();
        $pending = $this->pendingRegistrationsQuery()
            ->with(['roles', 'subDepartment.department.office.company'])
            ->orderBy('created_at', 'desc')->get();
        $sidebarFolders = $this->sidebarFolders();
        return view('admin.pending', compact('pending', 'sidebarFolders'));
    }

    public function approveEmployee(Employee $employee)
    {
        $this->requireAdmin();
        $employee->update([
            'is_active'          => true,
            'employment_status'  => 'active',
        ]);
        // Assign Employee role if they have none
        if ($employee->roles->isEmpty()) {
            $role = Role::where('role_name', 'Employee')->first();
            if ($role) $employee->roles()->attach($role->id);
            $employee->load('roles');
        }
        // Sync default permissions for this employee's role
        $this->syncPermissionsForEmployee($employee);
        ActivityLog::record('employee_approved', $employee);
        return back()->with('success', "{$employee->name}'s account approved and activated.");
    }

    public function deactivateEmployee(Employee $employee)
    {
        $this->requireAdmin();
        if ($employee->id === Auth::id())
            return back()->with('error', 'You cannot deactivate your own account.');
        $employee->update([
            'is_active'         => false,
            'employment_status' => 'suspended',
        ]);
        $employee->tokens()->delete();
        ActivityLog::record('employee_deactivated', $employee);
        return back()->with('success', "{$employee->name}'s account deactivated.");
    }

    /** Reject a pending self-registration — remove from pending permanently. */
    public function rejectEmployee(Employee $employee)
    {
        $this->requireAdmin();
        if ($employee->is_active) {
            return back()->with('error', 'Active employees cannot be rejected. Deactivate them instead.');
        }
        if ($employee->id === Auth::id()) {
            return back()->with('error', 'You cannot reject your own account.');
        }

        $name = $employee->name;
        $employee->update([
            'is_active'         => false,
            'is_deleted'        => true,
            'employment_status' => 'terminated',
        ]);
        $employee->tokens()->delete();
        $employee->delete(); // soft delete
        ActivityLog::record('employee_rejected', $employee, ['name' => $name]);

        return back()->with('success', "Registration for {$name} rejected and removed from pending.");
    }

    public function updateEmployeeRoles(Request $request, Employee $employee)
    {
        $this->requireAdmin();

        $currentUser = Auth::user();

        // Prevent editing own roles (could lock yourself out)
        if ($employee->id === $currentUser->id) {
            return back()->with('error', 'You cannot modify your own roles.');
        }

        // Prevent editing another Admin's roles (role-escalation / demotion protection)
        $isTargetAdmin = $employee->roles->contains('role_name', 'Admin');
        if ($isTargetAdmin && $employee->id !== $currentUser->id) {
            return back()->with('error', 'Admin roles cannot be modified through this panel. Contact a super-administrator.');
        }

        $request->validate(['role_ids' => 'required|array', 'role_ids.*' => 'exists:roles,id']);
        $employee->roles()->sync($request->role_ids);

        // Automatically sync permissions to match the new highest-priority role
        $this->syncPermissionsForEmployee($employee);

        ActivityLog::record('roles_updated', $employee, ['roles' => $request->role_ids]);
        return back()->with('success', "Roles updated for {$employee->name}.");
    }

    // ── Employee-level Permission Management ──────────────────────
    public function employeePermissions(Employee $employee)
    {
        $this->requireAdmin();
        $allPermissions = Permission::orderBy('permission_name')->get();
        $grantedIds     = $employee->permissions->pluck('id')->toArray();
        $grantedScopes  = $employee->permissions->pluck('pivot.data_scope', 'id')->toArray();
        $sidebarFolders = $this->sidebarFolders();
        return view('admin.employee-permissions', compact(
            'employee', 'allPermissions', 'grantedIds', 'grantedScopes', 'sidebarFolders'
        ));
    }

    public function updateEmployeePermissions(Request $request, Employee $employee)
    {
        $this->requireAdmin();

        $request->validate([
            'permissions'         => 'nullable|array',
            'permissions.*'       => 'exists:permissions,id',
            'scopes'              => 'nullable|array',
            'scopes.*'            => 'in:own_dept,company,all_org',
        ]);

        $perms = $request->input('permissions', []);
        $scopes = $request->input('scopes', []);

        $syncData = [];
        foreach ($perms as $permId) {
            $syncData[$permId] = ['data_scope' => $scopes[$permId] ?? 'own_dept'];
        }

        $employee->permissions()->sync($syncData);
        ActivityLog::record('permissions_updated', $employee, ['permissions' => $perms]);
        return back()->with('success', "Permissions updated for {$employee->name}.");
    }

    /**
     * Sync an employee's permissions to match their highest-priority role's defaults.
     */
    public function syncPermissionsForEmployee(Employee $employee): void
    {
        $rolePriority = ['Admin'=>5,'Manager'=>4,'Employer'=>3,'Employee'=>2,'Viewer'=>1];

        $rolePerms = [
            'Admin'    => ['scope'=>'all_org',  'perms'=>['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations']],
            'Manager'  => ['scope'=>'own_dept', 'perms'=>['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees']],
            'Employer' => ['scope'=>'own_dept', 'perms'=>['view_files','download_files','upload_files']],
            'Employee' => ['scope'=>'own_dept', 'perms'=>['view_files','upload_files','manage_folders']],
            'Viewer'   => ['scope'=>'own_dept', 'perms'=>['view_files','download_files']],
        ];

        $roleNames = $employee->roles->pluck('role_name')->toArray();
        if (empty($roleNames)) return;

        usort($roleNames, fn($a, $b) => ($rolePriority[$b] ?? 0) <=> ($rolePriority[$a] ?? 0));
        $topRole = $roleNames[0];
        if (!isset($rolePerms[$topRole])) return;

        $def      = $rolePerms[$topRole];
        $allPerms = Permission::all()->keyBy('permission_name');
        $rows     = [];
        foreach ($def['perms'] as $permName) {
            if (isset($allPerms[$permName])) {
                $rows[$allPerms[$permName]->id] = ['data_scope' => $def['scope']];
            }
        }
        $employee->permissions()->sync($rows);
    }

    // ── FIXED: Add Employee directly from admin panel ──────────────
    public function createEmployee()
    {
        $this->requireAdmin();
        $roles          = Role::orderBy('role_name')->get();
        $organizations  = Organization::active()->orderBy('name')->get(['id', 'name']);
        $subDepartments = SubDepartment::with('department.office.company')->orderBy('name')->get();
        $sidebarFolders = $this->sidebarFolders();
        // Embed full org tree for client-side cascade (no API/token dependency)
        $orgCascade = [
            'companies'       => Company::active()->select('id', 'name', 'organization_id')->orderBy('name')->get(),
            'offices'         => Office::active()->select('id', 'name', 'company_id')->orderBy('name')->get(),
            'departments'     => Department::active()->select('id', 'name', 'office_id')->orderBy('name')->get(),
            'sub_departments' => SubDepartment::active()->select('id', 'name', 'department_id')->orderBy('name')->get(),
        ];
        return view('admin.create-employee', compact(
            'roles', 'organizations', 'subDepartments', 'sidebarFolders', 'orgCascade'
        ));
    }

    public function storeEmployee(Request $request)
    {
        $this->requireAdmin();

        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'email'             => 'required|email|unique:employees,email',
            'password'          => 'required|string|min:8|confirmed',
            'phone'             => 'nullable|string|max:20',
            'designation'       => 'nullable|string|max:255',
            'sub_department_id' => 'required|exists:sub_departments,id',
            'role_ids'          => 'nullable|array',
            'role_ids.*'        => 'exists:roles,id',
            'is_active'         => 'nullable|in:0,1',
        ]);

        $employee = Employee::create([
            'name'              => $validated['name'],
            'email'             => $validated['email'],
            'password'          => Hash::make($validated['password']),
            'phone'             => $validated['phone'] ?? null,
            'designation'       => $validated['designation'] ?? 'Employee',
            'sub_department_id' => $validated['sub_department_id'],
            'employment_status' => 'active',
            'is_active'         => (bool)($validated['is_active'] ?? 1), // Admin-created = active by default
            'joining_date'      => now()->toDateString(),
        ]);

        // Assign selected roles (default to Employee role if none selected)
        if (!empty($validated['role_ids'])) {
            $employee->roles()->sync($validated['role_ids']);
        } else {
            $defaultRole = Role::where('role_name', 'Employee')->first();
            if ($defaultRole) $employee->roles()->attach($defaultRole->id);
        }

        $employee->load('roles');
        // Auto-assign permissions matching the highest-priority role
        $this->syncPermissionsForEmployee($employee);

        ActivityLog::record('employee_created', $employee);

        return redirect()->route('admin.employees')
            ->with('success', "Employee '{$employee->name}' created successfully.");
    }

    public function resetEmployeePassword(Request $request, Employee $employee)
    {
        $this->requireAdmin();
        $request->validate(['password' => 'required|string|min:8|confirmed']);
        $employee->update(['password' => Hash::make($request->password)]);
        $employee->tokens()->delete();
        ActivityLog::record('password_reset_by_admin', $employee);
        return back()->with('success', "Password reset for {$employee->name}.");
    }

    // ── Roles ─────────────────────────────────────────────────────
    public function roles()
    {
        $this->requireAdmin();
        $roles          = Role::withCount('employees')->orderBy('role_name')->get();
        $permissions    = Permission::orderBy('permission_name')->get();
        $sidebarFolders = $this->sidebarFolders();
        return view('admin.roles', compact('roles', 'permissions', 'sidebarFolders'));
    }

    // ── Activity Log ──────────────────────────────────────────────
    public function activity(Request $request)
    {
        $this->requireAdmin();
        $query = UserDataScope::activity()
            ->with('employee')
            ->when($request->filled('user_id'),   fn($q) => $q->where('employee_id', $request->user_id))
            ->when($request->filled('action'),     fn($q) => $q->where('action', $request->action))
            ->when($request->filled('date_from'),  fn($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'),    fn($q) => $q->whereDate('created_at', '<=', $request->date_to))
            ->orderBy('created_at', 'desc');
        $logs           = $query->paginate(50)->appends($request->all());
        $employees      = Employee::where('is_deleted', false)->select('id','name')->orderBy('name')->get();
        $sidebarFolders = $this->sidebarFolders();
        return view('admin.activity', compact('logs', 'employees', 'sidebarFolders'));
    }

    // ── FIXED: Organization Management (was missing entirely) ─────
    public function organizations()
    {
        $this->requireAdmin();
        $organizations  = Organization::with([
            'companies' => fn ($q) => $q->where('is_deleted', false),
            'companies.offices' => fn ($q) => $q->where('is_deleted', false),
            'companies.offices.departments' => fn ($q) => $q->where('is_deleted', false),
            'companies.offices.departments.subDepartments' => fn ($q) => $q->where('is_deleted', false),
        ])->where('is_deleted', false)->orderBy('name')->get();
        $sidebarFolders = $this->sidebarFolders();
        return view('admin.organizations', compact('organizations', 'sidebarFolders'));
    }

    public function storeOrganization(Request $request)
    {
        $this->requireAdmin();
        $v = $request->validate([
            'name'     => 'required|string|max:255',
            'org_code' => 'required|string|max:20|unique:organizations,org_code',
        ]);
        $v['created_by'] = Auth::id();
        Organization::create($v);
        return back()->with('success', "Organization '{$v['name']}' created.");
    }

    public function storeCompany(Request $request, Organization $org)
    {
        $this->requireAdmin();
        $v = $request->validate([
            'name'         => 'required|string|max:255',
            'company_code' => 'required|string|max:20|unique:companies,company_code',
        ]);
        $v['organization_id'] = $org->id;
        $v['created_by']      = Auth::id();
        $company = Company::create($v);
        return redirect()->route('admin.organizations', [
            'expand_org'     => $org->id,
            'expand_company' => $company->id,
        ])->with('success', "Company '{$v['name']}' created.");
    }

    public function storeOffice(Request $request, Company $company)
    {
        $this->requireAdmin();
        $v = $request->validate(['name' => 'required|string|max:255', 'location' => 'nullable|string|max:255']);
        $v['company_id'] = $company->id;
        $office = Office::create($v);
        return redirect()->route('admin.organizations', [
            'expand_org'     => $company->organization_id,
            'expand_company' => $company->id,
            'expand_office'  => $office->id,
        ])->with('success', "Office '{$v['name']}' created.");
    }

    public function storeDepartment(Request $request, Office $office)
    {
        $this->requireAdmin();
        $v = $request->validate(['name' => 'required|string|max:255']);
        $v['office_id'] = $office->id;
        $dept = Department::create($v);
        $office->loadMissing('company');
        return redirect()->route('admin.organizations', [
            'expand_org'     => $office->company?->organization_id,
            'expand_company' => $office->company_id,
            'expand_office'  => $office->id,
        ])->with('success', "Department '{$v['name']}' created.");
    }

    public function storeSubDepartment(Request $request, Department $dept)
    {
        $this->requireAdmin();
        $v = $request->validate(['name' => 'required|string|max:255']);
        $v['department_id'] = $dept->id;
        SubDepartment::create($v);
        $dept->loadMissing('office.company');
        return redirect()->route('admin.organizations', [
            'expand_org'     => $dept->office?->company?->organization_id,
            'expand_company' => $dept->office?->company_id,
            'expand_office'  => $dept->office_id,
            'highlight_dept' => $dept->id,
        ])->with('success', "Sub-department '{$v['name']}' created.");
    }

    public function destroyOrganization(Organization $org)
    {
        $this->requireAdmin();
        $org->update(['is_deleted' => true]);
        $org->delete();
        return back()->with('success', "Organization '{$org->name}' deleted.");
    }

    public function destroyCompany(Company $company)
    {
        $this->requireAdmin();
        $name = $company->name;
        $company->update(['is_deleted' => true]);
        $company->delete();
        return back()->with('success', "Company '{$name}' deleted.");
    }

    public function destroyOffice(Office $office)
    {
        $this->requireAdmin();
        $name = $office->name;
        $office->update(['is_deleted' => true]);
        $office->delete();
        return back()->with('success', "Office '{$name}' deleted.");
    }

    public function destroyDepartment(Department $dept)
    {
        $this->requireAdmin();
        $name = $dept->name;
        $dept->update(['is_deleted' => true]);
        $dept->delete();
        return back()->with('success', "Department '{$name}' deleted.");
    }

    public function destroySubDepartment(SubDepartment $sub)
    {
        $this->requireAdmin();
        $name = $sub->name;
        $sub->update(['is_deleted' => true]);
        $sub->delete();
        return back()->with('success', "Sub-department '{$name}' deleted.");
    }
}