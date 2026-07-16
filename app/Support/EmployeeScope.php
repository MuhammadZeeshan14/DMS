<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Role;
use App\Models\SubDepartment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Department-scoped employee management for dept admins (Manager role).
 */
class EmployeeScope
{
    /** Roles a department admin may assign — never Admin or Manager. */
    public const DEPT_ASSIGNABLE_ROLES = ['Employee', 'Employer', 'Viewer'];

    public static function manageableDepartmentId(Employee $actor): ?int
    {
        if (UserDataScope::isAdmin($actor)) {
            return null;
        }

        if (UserDataScope::isDeptAdmin($actor) && $actor->hasPermission('manage_employees')) {
            return $actor->subDepartment?->department_id;
        }

        return null;
    }

    public static function canManageEmployees(Employee $actor): bool
    {
        return UserDataScope::isAdmin($actor)
            || self::manageableDepartmentId($actor) !== null;
    }

    public static function canManage(Employee $actor, Employee $target): bool
    {
        if ((int) $actor->id === (int) $target->id) {
            return false;
        }

        if (UserDataScope::isAdmin($actor)) {
            return true;
        }

        $deptId = self::manageableDepartmentId($actor);
        if (!$deptId) {
            return false;
        }

        if ($target->roles->contains('role_name', 'Admin')) {
            return false;
        }

        $target->loadMissing('subDepartment');

        return (int) $target->subDepartment?->department_id === (int) $deptId;
    }

    public static function employeesQuery(Employee $actor): Builder
    {
        $query = Employee::query()->where('is_deleted', false);

        if (UserDataScope::isAdmin($actor)) {
            return $query;
        }

        $deptId = self::manageableDepartmentId($actor);
        if ($deptId) {
            return $query->whereHas(
                'subDepartment',
                fn ($q) => $q->where('department_id', $deptId)
            );
        }

        return $query->where('id', $actor->id);
    }

    public static function subDepartmentsForActor(Employee $actor): Collection
    {
        if (UserDataScope::isAdmin($actor)) {
            return SubDepartment::with('department')->orderBy('name')->get();
        }

        $deptId = self::manageableDepartmentId($actor);
        if (!$deptId) {
            return collect();
        }

        return SubDepartment::where('department_id', $deptId)
            ->where('is_active', true)
            ->where('is_deleted', false)
            ->orderBy('name')
            ->get();
    }

    public static function assertSubDepartmentInScope(Employee $actor, int $subDepartmentId): void
    {
        if (UserDataScope::isAdmin($actor)) {
            return;
        }

        $deptId = self::manageableDepartmentId($actor);
        if (!$deptId) {
            abort(403, 'You cannot manage employees.');
        }

        $sub = SubDepartment::findOrFail($subDepartmentId);
        if ((int) $sub->department_id !== (int) $deptId) {
            abort(403, 'Sub-department is outside your department.');
        }
    }

    public static function assertAssignableRoles(array $roleIds): void
    {
        $names = Role::whereIn('id', $roleIds)->pluck('role_name');
        foreach ($names as $name) {
            if (!in_array($name, self::DEPT_ASSIGNABLE_ROLES, true)) {
                abort(422, "Department admins cannot assign the {$name} role.");
            }
        }
    }

    /** Employees for share dropdowns and similar UI. */
    public static function dropdownEmployees(Employee $actor): Collection
    {
        if (UserDataScope::isAdmin($actor)) {
            return Employee::active()
                ->select('id', 'name', 'employee_code', 'designation', 'sub_department_id')
                ->orderBy('name')
                ->get();
        }

        $deptId = self::manageableDepartmentId($actor);
        if ($deptId) {
            return Employee::active()
                ->whereHas('subDepartment', fn ($q) => $q->where('department_id', $deptId))
                ->where('id', '!=', $actor->id)
                ->select('id', 'name', 'employee_code', 'designation', 'sub_department_id')
                ->orderBy('name')
                ->get();
        }

        $subDeptId = $actor->subDepartment?->id;
        if ($subDeptId) {
            return Employee::active()
                ->where('sub_department_id', $subDeptId)
                ->where('id', '!=', $actor->id)
                ->select('id', 'name', 'employee_code', 'designation', 'sub_department_id')
                ->orderBy('name')
                ->get();
        }

        return collect();
    }

    /** @param int[] $employeeIds */
    public static function assertShareableEmployeeIds(Employee $actor, array $employeeIds): void
    {
        if ($employeeIds === []) {
            return;
        }

        $allowed = self::dropdownEmployees($actor)->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($employeeIds as $id) {
            if (! in_array((int) $id, $allowed, true)) {
                abort(403, 'You cannot grant access to the selected employee.');
            }
        }
    }
}
