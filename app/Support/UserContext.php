<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Models\SubDepartment;

class UserContext
{
    public const SCOPE_ALL_ORG         = 'all_org';
    public const SCOPE_COMPANY          = 'company';
    public const SCOPE_DEPARTMENT       = 'department';
    public const SCOPE_SUB_DEPARTMENT   = 'sub_department';

    public const DASHBOARD_ORG_ADMIN    = 'ORG_ADMIN';
    public const DASHBOARD_DEPT_ADMIN     = 'DEPT_ADMIN';
    public const DASHBOARD_SUB_DEPT       = 'SUB_DEPT';
    public const DASHBOARD_VIEWER         = 'VIEWER';

    public function __construct(
        public Employee $employee,
        public string $dashboardType,
        public string $dataScope,
        public ?Department $department = null,
        public ?SubDepartment $subDepartment = null,
        public array $breadcrumb = [],
        public bool $isAdmin = false,
        public bool $isDeptAdmin = false,
        public bool $isViewer = false,
    ) {}

    public static function from(?Employee $employee = null): self
    {
        $employee = $employee ?? auth()->user();
        $employee->loadMissing(['roles', 'permissions', 'subDepartment.department.office.company.organization']);

        $isAdmin     = UserDataScope::isAdmin($employee);
        $isDeptAdmin = UserDataScope::isDeptAdmin($employee);
        $isViewer    = $employee->roles->contains('role_name', 'Viewer')
            && !$employee->hasPermission('upload_files');

        $subDepartment = $employee->subDepartment;
        $department    = $subDepartment?->department;

        $dataScope = static::resolveDataScope($employee, $isAdmin, $isDeptAdmin);

        $dashboardType = match (true) {
            $isAdmin     => self::DASHBOARD_ORG_ADMIN,
            $isDeptAdmin => self::DASHBOARD_DEPT_ADMIN,
            $isViewer    => self::DASHBOARD_VIEWER,
            default      => self::DASHBOARD_SUB_DEPT,
        };

        $breadcrumb = array_values(array_filter([
            $department?->name,
            $subDepartment?->name,
        ]));

        return new self(
            employee: $employee,
            dashboardType: $dashboardType,
            dataScope: $dataScope,
            department: $department,
            subDepartment: $subDepartment,
            breadcrumb: $breadcrumb,
            isAdmin: $isAdmin,
            isDeptAdmin: $isDeptAdmin,
            isViewer: $isViewer,
        );
    }

    public static function resolveDataScope(Employee $employee, bool $isAdmin, bool $isDeptAdmin): string
    {
        if ($isAdmin) {
            return self::SCOPE_ALL_ORG;
        }

        $broadest = $employee->getBroadestDataScope();

        if ($broadest === 'all_org') {
            return self::SCOPE_ALL_ORG;
        }

        if ($broadest === 'company') {
            return self::SCOPE_COMPANY;
        }

        if ($isDeptAdmin || $employee->roles->contains('role_name', 'Manager')) {
            return self::SCOPE_DEPARTMENT;
        }

        return self::SCOPE_SUB_DEPARTMENT;
    }

    public function scopeLabel(): string
    {
        return match ($this->dashboardType) {
            self::DASHBOARD_ORG_ADMIN => 'Organization Overview',
            self::DASHBOARD_DEPT_ADMIN => ($this->department?->name ?? 'Department') . ' Department',
            self::DASHBOARD_VIEWER => ($this->breadcrumb[1] ?? $this->breadcrumb[0] ?? 'Department') . ' — View Only',
            default => implode(' → ', $this->breadcrumb) ?: 'My Department',
        };
    }

    public function departmentId(): ?int
    {
        return $this->department?->id;
    }

    public function subDepartmentId(): ?int
    {
        return $this->subDepartment?->id;
    }
}
