<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use App\Models\Office;
use App\Models\Organization;
use App\Models\SubDepartment;
use Illuminate\Support\Facades\Route;

class ScopedRouteBindings
{
    public static function register(): void
    {
        Route::bind('file', function (string $value) {
            if (auth()->check()) {
                return UserDataScope::files(auth()->user())->findOrFail($value);
            }

            return File::query()->where('is_deleted', false)->findOrFail($value);
        });

        Route::bind('folder', function (string $value) {
            if (auth()->check()) {
                return UserDataScope::folders(auth()->user())->findOrFail($value);
            }

            return Folder::query()->where('is_deleted', false)->findOrFail($value);
        });

        Route::bind('employee', function (string $value) {
            $user = auth()->user();
            if (! $user) {
                abort(404);
            }

            if ((int) $value === (int) $user->id) {
                return $user;
            }

            return EmployeeScope::employeesQuery($user)->findOrFail($value);
        });

        Route::bind('savedSearch', function (string $value) {
            return \App\Models\SavedSearch::query()
                ->where('id', $value)
                ->where('employee_id', auth()->id())
                ->firstOrFail();
        });
    }

    public static function assertCompanyInOrganization(Organization $organization, Company $company): void
    {
        abort_unless((int) $company->organization_id === (int) $organization->id, 404);
    }

    public static function assertOfficeInCompany(Company $company, Office $office): void
    {
        abort_unless((int) $office->company_id === (int) $company->id, 404);
    }

    public static function assertDepartmentInOffice(Office $office, Department $department): void
    {
        abort_unless((int) $department->office_id === (int) $office->id, 404);
    }

    public static function assertSubDepartmentInDepartment(Department $department, SubDepartment $subDepartment): void
    {
        abort_unless((int) $subDepartment->department_id === (int) $department->id, 404);
    }
}
