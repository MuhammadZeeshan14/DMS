<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Role;
use App\Support\EmployeeScope;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class DepartmentEmployeeController extends Controller
{
    private function actor(): Employee
    {
        return Auth::user();
    }

    private function requireDeptManager(): Employee
    {
        $user = $this->actor();
        if (!EmployeeScope::canManageEmployees($user) || UserDataScope::isAdmin($user)) {
            abort(403, 'Department manager access required.');
        }
        if (!$user->subDepartment?->department_id) {
            abort(403, 'Your account must be assigned to a sub-department.');
        }

        return $user;
    }

    private function sidebarFolders()
    {
        return UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(20)
            ->get();
    }

    public function index(Request $request)
    {
        $manager = $this->requireDeptManager();
        $department = $manager->subDepartment->department;

        $query = EmployeeScope::employeesQuery($manager)
            ->with(['roles', 'subDepartment'])
            ->whereDoesntHave('roles', fn ($q) => $q->where('role_name', 'Admin'));

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('name', 'LIKE', "%$s%")
                ->orWhere('email', 'LIKE', "%$s%")
                ->orWhere('employee_code', 'LIKE', "%$s%"));
        }
        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $employees = $query->orderBy('name')->paginate(20)->appends($request->all());
        $pendingInDept = Employee::where('is_active', false)
            ->where('is_deleted', false)
            ->whereNull('created_by')
            ->where(function ($q) {
                $q->whereNull('employment_status')
                    ->orWhereNotIn('employment_status', ['suspended', 'terminated']);
            })
            ->whereHas('subDepartment', fn ($q) => $q->where('department_id', $department->id))
            ->count();

        $roles = Role::whereIn('role_name', EmployeeScope::DEPT_ASSIGNABLE_ROLES)->orderBy('role_name')->get();

        return view('department.employees', [
            'employees'      => $employees,
            'roles'          => $roles,
            'department'     => $department,
            'pendingInDept'  => $pendingInDept,
            'sidebarFolders' => $this->sidebarFolders(),
        ]);
    }

    public function create()
    {
        $manager = $this->requireDeptManager();
        $subDepartments = EmployeeScope::subDepartmentsForActor($manager);
        $roles = Role::whereIn('role_name', EmployeeScope::DEPT_ASSIGNABLE_ROLES)->orderBy('role_name')->get();

        return view('department.create-employee', [
            'subDepartments' => $subDepartments,
            'roles'          => $roles,
            'department'     => $manager->subDepartment->department,
            'sidebarFolders' => $this->sidebarFolders(),
        ]);
    }

    public function store(Request $request)
    {
        $manager = $this->requireDeptManager();

        $validated = $request->validate([
            'name'              => 'required|string|max:255',
            'email'             => 'required|email|unique:employees,email',
            'password'          => 'required|string|min:8|confirmed',
            'phone'             => 'nullable|string|max:20',
            'designation'       => 'nullable|string|max:255',
            'sub_department_id' => 'required|exists:sub_departments,id',
            'role_ids'          => 'required|array|min:1',
            'role_ids.*'        => 'exists:roles,id',
        ]);

        EmployeeScope::assertSubDepartmentInScope($manager, (int) $validated['sub_department_id']);
        EmployeeScope::assertAssignableRoles($validated['role_ids']);

        $employee = Employee::create([
            'name'              => $validated['name'],
            'email'             => $validated['email'],
            'password'          => Hash::make($validated['password']),
            'phone'             => $validated['phone'] ?? null,
            'designation'       => $validated['designation'] ?? 'Employee',
            'sub_department_id' => $validated['sub_department_id'],
            'employment_status' => 'active',
            'is_active'         => true,
            'joining_date'      => now()->toDateString(),
            'created_by'        => $manager->id,
        ]);

        $employee->roles()->sync($validated['role_ids']);
        $employee->load('roles');
        app(AdminController::class)->syncPermissionsForEmployee($employee);

        ActivityLog::record('employee_created', $employee, ['created_by_dept_manager' => $manager->id]);

        return redirect()->route('department.employees')
            ->with('success', "Employee '{$employee->name}' created in your department.");
    }

    public function approve(Employee $employee)
    {
        $manager = $this->requireDeptManager();
        abort_unless(EmployeeScope::canManage($manager, $employee), 403);

        $employee->update(['is_active' => true]);
        if ($employee->roles->isEmpty()) {
            $role = Role::where('role_name', 'Employee')->first();
            if ($role) {
                $employee->roles()->attach($role->id);
            }
            $employee->load('roles');
            app(AdminController::class)->syncPermissionsForEmployee($employee);
        }

        $employee->update(['employment_status' => 'active']);

        ActivityLog::record('employee_approved', $employee, ['approved_by_dept_manager' => $manager->id]);

        return back()->with('success', "{$employee->name}'s account activated.");
    }

    public function deactivate(Employee $employee)
    {
        $manager = $this->requireDeptManager();
        abort_unless(EmployeeScope::canManage($manager, $employee), 403);

        $employee->update([
            'is_active'         => false,
            'employment_status' => 'suspended',
        ]);
        $employee->tokens()->delete();
        ActivityLog::record('employee_deactivated', $employee, ['by_dept_manager' => $manager->id]);

        return back()->with('success', "{$employee->name}'s account deactivated.");
    }

    public function resetPassword(Request $request, Employee $employee)
    {
        $manager = $this->requireDeptManager();
        abort_unless(EmployeeScope::canManage($manager, $employee), 403);

        $request->validate(['password' => 'required|string|min:8|confirmed']);
        $employee->update(['password' => Hash::make($request->password)]);
        $employee->tokens()->delete();
        ActivityLog::record('password_reset_by_admin', $employee, ['by_dept_manager' => $manager->id]);

        return back()->with('success', "Password reset for {$employee->name}.");
    }

    public function updateRoles(Request $request, Employee $employee)
    {
        $manager = $this->requireDeptManager();
        abort_unless(EmployeeScope::canManage($manager, $employee), 403);

        $request->validate(['role_ids' => 'required|array|min:1', 'role_ids.*' => 'exists:roles,id']);
        EmployeeScope::assertAssignableRoles($request->role_ids);

        $employee->roles()->sync($request->role_ids);
        $employee->load('roles');
        app(AdminController::class)->syncPermissionsForEmployee($employee);

        ActivityLog::record('roles_updated', $employee, ['by_dept_manager' => $manager->id]);

        return back()->with('success', "Roles updated for {$employee->name}.");
    }
}
