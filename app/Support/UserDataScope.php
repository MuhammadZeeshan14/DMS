<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Central data isolation for the role hierarchy:
 * Admin = global, Manager = own company/department level and below, Employee = own uploads + explicit shares.
 */
class UserDataScope
{
    public static function isAdmin(?Employee $user): bool
    {
        // UI-REDESIGN START: hierarchy global administrator check
        return $user !== null
            && $user->isAdmin()
            && $user->permissions()
                ->wherePivot('data_scope', 'all_org')
                ->whereIn('permission_name', ['manage_roles', 'manage_organizations'])
                ->exists();
        // UI-REDESIGN END
    }

    public static function isHierarchyManager(Employee $user): bool
    {
        // UI-REDESIGN START: hierarchy manager capability detection
        return static::isAdmin($user)
            || $user->getBroadestDataScope() === 'company'
            || $user->hasAnyPermission('manage_folders', 'manage_permissions', 'manage_employees', 'approve_files');
        // UI-REDESIGN END
    }

    public static function files(?Employee $user = null): Builder
    {
        $user = $user ?? Auth::user();
        $query = File::query()->where('is_deleted', false);

        if ($user instanceof Employee && !static::isAdmin($user)) {
            // UI-REDESIGN START: hierarchy file visibility
            $query->where(function ($files) use ($user) {
                $files->where('uploaded_by', $user->id)
                    ->orWhereHas('permissions', fn ($permission) => $permission->where('employee_id', $user->id))
                    ->orWhereHas('folder.permissions', fn ($permission) => $permission->where('employee_id', $user->id));

                if (static::isHierarchyManager($user)) {
                    $files->orWhere(function ($scopedFiles) use ($user) {
                        static::applyUploaderDataScope($scopedFiles, $user);
                    });
                }
            });
            // UI-REDESIGN END
        }

        return $query;
    }

    public static function folders(?Employee $user = null): Builder
    {
        $user = $user ?? Auth::user();
        $query = Folder::query()->where('is_deleted', false);

        if ($user instanceof Employee && !static::isAdmin($user)) {
            static::applyFolderVisibilityScope($query, $user);
        }

        return $query;
    }

    public static function applyFolderVisibilityScope(Builder $query, Employee $user): Builder
    {
        // UI-REDESIGN START: hierarchy folder visibility
        $user->loadMissing('subDepartment.department.office.company');
        $deptId = $user->subDepartment?->department_id;
        $companyId = $user->subDepartment?->department?->office?->company_id;
        $orgId = $user->subDepartment?->department?->office?->company?->organization_id;
        $scope = $user->getBroadestDataScope();
        $isManager = static::isHierarchyManager($user);

        return $query->where(function ($q) use ($user, $deptId, $companyId, $orgId, $scope, $isManager) {
            $q->where('created_by', $user->id)
                ->orWhereHas('permissions', fn ($permission) => $permission->where('employee_id', $user->id));

            if ($isManager && $scope === 'all_org' && $orgId) {
                $q->orWhere(function ($q2) use ($orgId) {
                    $q2->where('visibility_scope', 'all_org')
                        ->whereHas('createdBy.subDepartment.department.office.company', fn ($company) => $company->where('organization_id', $orgId));
                });
            }

            if ($isManager && $scope === 'company' && $companyId) {
                $q->orWhere(function ($q2) use ($companyId) {
                    $q2->whereIn('visibility_scope', ['company', 'dept'])
                        ->whereHas('createdBy.subDepartment.department.office', fn ($office) => $office->where('company_id', $companyId));
                });
            }

            if ($isManager && $deptId) {
                $q->orWhere(function ($q2) use ($deptId) {
                    $q2->where('visibility_scope', 'dept')
                        ->whereHas('createdBy.subDepartment', fn ($subDepartment) => $subDepartment->where('department_id', $deptId));
                });
            }
        });
        // UI-REDESIGN END
    }

    public static function capVisibilityForUser(Employee $user, ?string $requested): string
    {
        $requested = $requested ?: 'private';
        $allowed = match ($user->getBroadestDataScope()) {
            'all_org' => ['private', 'dept', 'company', 'all_org'],
            'company' => ['private', 'dept', 'company'],
            default => ['private', 'dept'],
        };

        return in_array($requested, $allowed, true) ? $requested : 'private';
    }

    public static function rootFolders(?Employee $user = null): Builder
    {
        return static::folders($user)->whereNull('parent_id');
    }

    public static function activity(?Employee $user = null): Builder
    {
        $user = $user ?? Auth::user();
        $query = ActivityLog::query()->orderByDesc('created_at');

        if ($user instanceof Employee && !static::isAdmin($user)) {
            $query->where('employee_id', $user->id);
        }

        return $query;
    }

    public static function canAccessFolder(Employee $user, Folder $folder): bool
    {
        if ($folder->is_deleted) {
            return false;
        }

        if (static::isAdmin($user) || (int) $folder->created_by === (int) $user->id) {
            return true;
        }

        $current = $folder;
        while ($current) {
            if ($current->employeeCanAccess($user->id)) {
                return true;
            }
            $current = $current->parent_id ? $current->parent : null;
        }

        return static::isHierarchyManager($user) && static::folderWithinUserBoundary($folder, $user);
    }

    public static function canAccessFile(Employee $user, File $file, string $level = 'view'): bool
    {
        if ($file->is_deleted) {
            return false;
        }

        if (static::isAdmin($user) || (int) $file->uploaded_by === (int) $user->id) {
            return true;
        }

        if ($file->employeeCanAccess($user->id, $level)) {
            return true;
        }

        $folder = $file->folder;
        if (!$folder || !static::canAccessFolder($user, $folder)) {
            return false;
        }

        // UI-REDESIGN START: hierarchy file access authorization
        if ($folder->employeeCanAccess($user->id, $level)) {
            return true;
        }

        return static::isHierarchyManager($user) && static::uploadedByWithinUserScope($file, $user);
        // UI-REDESIGN END
    }

    public static function canUploadToFolder(Employee $user, Folder $folder): bool
    {
        // UI-REDESIGN START: upload hierarchy guard
        if (!$user->hasPermission('upload_files') || $folder->is_deleted) {
            return false;
        }

        if (static::isAdmin($user) || $folder->employeeCanAccess($user->id, 'admin')) {
            return true;
        }

        return static::folderWithinUserBoundary($folder, $user);
        // UI-REDESIGN END
    }

    public static function resolveUploadTargetFolder(Employee $user, ?Folder $folder = null): Folder
    {
        // UI-REDESIGN START: hierarchy upload target resolver
        $home = static::hierarchyUploadHomeFolder($user);
        if ($home && !static::isHierarchyManager($user)) {
            return $home;
        }

        if ($folder && !$folder->is_deleted) {
            return $folder;
        }

        if ($home) {
            return $home;
        }

        throw ValidationException::withMessages([
            'folder_id' => 'Select a valid target folder before uploading.',
        ]);
        // UI-REDESIGN END
    }

    public static function canCreateFolderIn(Employee $user, ?Folder $parent): bool
    {
        // UI-REDESIGN START: employee folder creation restriction
        if (!$user->hasPermission('manage_folders') || $user->roles()->where('role_name', 'Employee')->exists()) {
            return false;
        }

        if (static::isAdmin($user)) {
            return true;
        }

        if (!$parent) {
            return false;
        }

        return $parent->employeeCanAccess($user->id, 'admin')
            || (static::isHierarchyManager($user) && static::folderWithinUserBoundary($parent, $user));
        // UI-REDESIGN END
    }

    public static function canManageFolder(Employee $user, Folder $folder, string $level = 'edit'): bool
    {
        // UI-REDESIGN START: hierarchy folder management guard
        if (!$user->hasPermission('manage_folders') || $folder->is_deleted || $user->roles()->where('role_name', 'Employee')->exists()) {
            return false;
        }

        if (static::isAdmin($user) || (int) $folder->created_by === (int) $user->id || $folder->employeeCanAccess($user->id, $level)) {
            return true;
        }

        return static::isHierarchyManager($user) && static::folderWithinUserBoundary($folder, $user);
        // UI-REDESIGN END
    }

    private static function applyUploaderDataScope(Builder $query, Employee $user): Builder
    {
        // UI-REDESIGN START: uploader hierarchy boundary
        $user->loadMissing('subDepartment.department.office.company');
        $scope = $user->getBroadestDataScope();
        $deptId = $user->subDepartment?->department_id;
        $companyId = $user->subDepartment?->department?->office?->company_id;
        $orgId = $user->subDepartment?->department?->office?->company?->organization_id;

        return match ($scope) {
            'all_org' => $orgId
                ? $query->whereHas('uploadedBy.subDepartment.department.office.company', fn ($company) => $company->where('organization_id', $orgId))
                : $query->whereRaw('1 = 0'),
            'company' => $companyId
                ? $query->whereHas('uploadedBy.subDepartment.department.office', fn ($office) => $office->where('company_id', $companyId))
                : $query->whereRaw('1 = 0'),
            default => $deptId
                ? $query->whereHas('uploadedBy.subDepartment', fn ($subDepartment) => $subDepartment->where('department_id', $deptId))
                : $query->whereRaw('1 = 0'),
        };
        // UI-REDESIGN END
    }

    private static function folderWithinUserBoundary(Folder $folder, Employee $user): bool
    {
        // UI-REDESIGN START: folder hierarchy boundary
        if ($folder->is_deleted) {
            return false;
        }

        if (static::isAdmin($user)) {
            return true;
        }

        $user->loadMissing('subDepartment.department.office.company');
        $folder->loadMissing('createdBy.subDepartment.department.office.company');
        $creator = $folder->createdBy;

        if (!$creator?->subDepartment) {
            return false;
        }

        $scope = $user->getBroadestDataScope();
        $userDept = $user->subDepartment?->department_id;
        $userCompany = $user->subDepartment?->department?->office?->company_id;
        $creatorDept = $creator->subDepartment->department_id;
        $creatorCompany = $creator->subDepartment->department?->office?->company_id;

        return match ($scope) {
            'company' => $userCompany && $creatorCompany && (int) $userCompany === (int) $creatorCompany,
            'all_org' => true,
            default => $folder->visibility_scope !== 'company'
                && $userDept && $creatorDept && (int) $userDept === (int) $creatorDept,
        };
        // UI-REDESIGN END
    }

    private static function uploadedByWithinUserScope(File $file, Employee $user): bool
    {
        // UI-REDESIGN START: uploaded file hierarchy boundary
        $user->loadMissing('subDepartment.department.office.company');
        $file->loadMissing('uploadedBy.subDepartment.department.office.company');
        $uploader = $file->uploadedBy;

        if (!$uploader?->subDepartment) {
            return false;
        }

        $scope = $user->getBroadestDataScope();
        $userDept = $user->subDepartment?->department_id;
        $userCompany = $user->subDepartment?->department?->office?->company_id;
        $uploaderDept = $uploader->subDepartment->department_id;
        $uploaderCompany = $uploader->subDepartment->department?->office?->company_id;

        return match ($scope) {
            'company' => $userCompany && $uploaderCompany && (int) $userCompany === (int) $uploaderCompany,
            'all_org' => true,
            default => $userDept && $uploaderDept && (int) $userDept === (int) $uploaderDept,
        };
        // UI-REDESIGN END
    }

    private static function hierarchyUploadHomeFolder(Employee $user): ?Folder
    {
        // UI-REDESIGN START: user hierarchy upload home folder
        if (static::isAdmin($user)) {
            return null;
        }

        $user->loadMissing('subDepartment.department.office.company');
        $subDepartment = $user->subDepartment;
        $department = $subDepartment?->department;
        $company = $department?->office?->company;

        if (!$subDepartment || !$department || !$company) {
            return null;
        }

        $companyFolder = Folder::whereNull('parent_id')->where('is_deleted', false)->where('name', $company->name)->first();
        $departmentFolder = $companyFolder
            ? Folder::where('parent_id', $companyFolder->id)->where('is_deleted', false)->where('name', $department->name)->first()
            : null;

        if (static::isHierarchyManager($user)) {
            return $user->getBroadestDataScope() === 'company' ? $companyFolder : $departmentFolder;
        }

        if (!$departmentFolder) {
            return null;
        }

        $subDepartmentFolder = Folder::where('parent_id', $departmentFolder->id)
            ->where('is_deleted', false)
            ->where('name', $subDepartment->name)
            ->first();

        if (!$subDepartmentFolder) {
            return $departmentFolder;
        }

        // UI-REDESIGN START: employee upload resolves to employee-name folder
        return Folder::where('parent_id', $subDepartmentFolder->id)
            ->where('is_deleted', false)
            ->where('name', $user->name)
            ->first() ?: $subDepartmentFolder;
        // UI-REDESIGN END
        // UI-REDESIGN END
    }
}
