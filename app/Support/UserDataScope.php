<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Central data isolation:
 * - System admin: entire organization
 * - Department admin (Manager): their department (all sub-departments)
 * - Staff: their sub-department only (+ explicit shares)
 */
class UserDataScope
{
    public static function isAdmin(?Employee $user): bool
    {
        return $user !== null && $user->isAdmin();
    }

    public static function files(?Employee $user = null): Builder
    {
        $user = $user ?? auth()->user();
        $query = File::query()->where('is_deleted', false);

        if (!static::isAdmin($user)) {
            static::applyFileVisibilityScope($query, $user);
        }

        return $query;
    }

    /** Files shown inside folder browsers — published only (no pending/rejected). */
    public static function publishedFiles(?Employee $user = null): Builder
    {
        return static::files($user)->where('approval_status', 'published');
    }

    public static function isDeptAdmin(Employee $user): bool
    {
        return $user->isDeptAdmin();
    }

    public static function isManagerPlus(Employee $user): bool
    {
        return static::isAdmin($user) || static::isDeptAdmin($user);
    }

    public static function pendingDeptApprovals(?Employee $user = null): Builder
    {
        $user  = $user ?? auth()->user();
        $query = File::query()
            ->where('is_deleted', false)
            ->where('approval_status', 'pending_dept')
            ->with(['uploadedBy.subDepartment.department', 'metadata']);

        if (static::isAdmin($user)) {
            return $query;
        }

        if (!static::isDeptAdmin($user)) {
            return $query->whereRaw('1 = 0');
        }

        $deptId = $user->subDepartment?->department_id;
        if (!$deptId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas(
            'uploadedBy.subDepartment',
            fn ($q) => $q->where('department_id', $deptId)
        );
    }

    public static function pendingSystemApprovals(?Employee $user = null): Builder
    {
        $user = $user ?? auth()->user();

        $query = File::query()
            ->where('is_deleted', false)
            ->where('approval_status', 'pending_system')
            ->with(['uploadedBy', 'metadata']);

        if (!static::isAdmin($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /** Apply visibility rules for non-admin file listings and access checks. */
    public static function applyFileVisibilityScope(Builder $query, Employee $user): Builder
    {
        $user->loadMissing('subDepartment');
        $subDeptId = $user->subDepartment?->id;
        $deptId    = $user->subDepartment?->department_id;

        if (static::isDeptAdmin($user) && $deptId) {
            return $query->where(function ($q) use ($user, $deptId) {
                $q->where('uploaded_by', $user->id)
                    ->orWhereHas(
                        'uploadedBy.subDepartment',
                        fn ($sd) => $sd->where('department_id', $deptId)
                    );
            });
        }

        return $query->where(function ($q) use ($user, $subDeptId) {
            $q->where('uploaded_by', $user->id);

            if ($subDeptId) {
                $q->orWhere(function ($q2) use ($subDeptId) {
                    $q2->where('approval_status', 'published')
                        ->whereHas(
                            'uploadedBy',
                            fn ($u) => $u->where('sub_department_id', $subDeptId)
                        );
                });
            }

            $q->orWhere(function ($q2) use ($user) {
                $q2->where('approval_status', 'published')
                    ->whereHas('permissions', fn ($p) => $p->where('employee_id', $user->id));
            });
        });
    }

    public static function folders(?Employee $user = null): Builder
    {
        $user  = $user ?? auth()->user();
        $query = Folder::query()->where('is_deleted', false);

        if (!static::isAdmin($user)) {
            static::applyFolderVisibilityScope($query, $user);
        }

        return $query;
    }

    /**
     * Non-admins see: folders they created, plus folders shared via visibility_scope
     * (same sub-department, department, company, or organization as the folder creator).
     */
    public static function applyFolderVisibilityScope(Builder $query, Employee $user): Builder
    {
        $user->loadMissing('subDepartment.department.office.company');
        $subDeptId = $user->subDepartment?->id;
        $deptId    = $user->subDepartment?->department_id;
        $companyId = $user->subDepartment?->department?->office?->company_id;
        $orgId     = $user->subDepartment?->department?->office?->company?->organization_id;

        return $query->where(function ($q) use ($user, $subDeptId, $deptId, $companyId, $orgId) {
            $q->where('created_by', $user->id);

            if ($subDeptId) {
                $q->orWhere(function ($q2) use ($subDeptId) {
                    $q2->where('visibility_scope', 'sub_dept')
                        ->whereHas('createdBy', fn ($c) => $c->where('sub_department_id', $subDeptId));
                });
            }

            if ($orgId) {
                $q->orWhere(function ($q2) use ($orgId) {
                    $q2->where('visibility_scope', 'all_org')
                        ->whereHas(
                            'createdBy.subDepartment.department.office.company',
                            fn ($c) => $c->where('organization_id', $orgId)
                        );
                });
            }
            if ($companyId) {
                $q->orWhere(function ($q2) use ($companyId) {
                    $q2->where('visibility_scope', 'company')
                        ->whereHas(
                            'createdBy.subDepartment.department.office',
                            fn ($o) => $o->where('company_id', $companyId)
                        );
                });
            }
            if ($deptId) {
                $q->orWhere(function ($q2) use ($deptId) {
                    $q2->where('visibility_scope', 'dept')
                        ->whereHas(
                            'createdBy.subDepartment',
                            fn ($sd) => $sd->where('department_id', $deptId)
                        );
                });
            }

            $shareFolderIds = static::folderIdsAccessibleViaShare($user);
            if (!empty($shareFolderIds)) {
                $q->orWhereIn('id', $shareFolderIds);
            }
        });
    }

    /** Highest visibility level this user may assign when creating a folder. */
    public static function capVisibilityForUser(Employee $user, ?string $requested): string
    {
        $requested = $requested ?: 'sub_dept';
        $allowed   = match ($user->getBroadestDataScope()) {
            'all_org' => ['private', 'sub_dept', 'dept', 'company', 'all_org'],
            'company' => ['private', 'sub_dept', 'dept', 'company'],
            default   => ['private', 'sub_dept', 'dept'],
        };

        if (static::isDeptAdmin($user) && !in_array('dept', $allowed, true)) {
            $allowed[] = 'dept';
        }

        return in_array($requested, $allowed, true) ? $requested : 'sub_dept';
    }

    public static function rootFolders(?Employee $user = null): Builder
    {
        return static::folders($user)->whereNull('parent_id');
    }

    public static function activity(?Employee $user = null): Builder
    {
        $user  = $user ?? auth()->user();
        $query = ActivityLog::query()->orderByDesc('created_at');

        if (static::isAdmin($user)) {
            return $query;
        }

        if (static::isDeptAdmin($user)) {
            $deptId = $user->subDepartment?->department_id;
            if ($deptId) {
                return $query->whereHas(
                    'employee.subDepartment',
                    fn ($q) => $q->where('department_id', $deptId)
                );
            }
        }

        return $query->where('employee_id', $user->id);
    }

    public static function canAccessFolder(Employee $user, Folder $folder): bool
    {
        if ($folder->is_deleted) {
            return false;
        }

        if (static::isAdmin($user)) {
            return true;
        }

        if ((int) $folder->created_by === (int) $user->id) {
            return true;
        }

        if (in_array($folder->id, static::folderIdsAccessibleViaShare($user), true)) {
            return true;
        }

        $user->loadMissing('subDepartment.department.office.company');
        $folder->loadMissing('createdBy.subDepartment.department.office.company');

        $creator = $folder->createdBy;
        if (!$creator?->subDepartment) {
            return false;
        }

        $userSubDept = $user->subDepartment?->id;
        $userDept    = $user->subDepartment?->department_id;
        $userCompany = $user->subDepartment?->department?->office?->company_id;
        $userOrg     = $user->subDepartment?->department?->office?->company?->organization_id;

        $creatorSubDept = $creator->sub_department_id;
        $creatorDept    = $creator->subDepartment->department_id;
        $creatorCompany = $creator->subDepartment->department?->office?->company_id;
        $creatorOrg     = $creator->subDepartment->department?->office?->company?->organization_id;

        return match ($folder->visibility_scope) {
            'all_org'   => $userOrg && $creatorOrg && (int) $userOrg === (int) $creatorOrg,
            'company'   => $userCompany && $creatorCompany && (int) $userCompany === (int) $creatorCompany,
            'dept'      => $userDept && $creatorDept && (int) $userDept === (int) $creatorDept,
            'sub_dept'  => $userSubDept && $creatorSubDept && (int) $userSubDept === (int) $creatorSubDept,
            default     => false,
        };
    }

    public static function canAccessFile(Employee $user, File $file, string $level = 'view'): bool
    {
        if ($file->is_deleted) {
            return false;
        }

        if (static::isAdmin($user)) {
            return true;
        }

        if ((int) $file->uploaded_by === (int) $user->id) {
            return true;
        }

        $file->loadMissing('uploadedBy.subDepartment');
        $user->loadMissing('subDepartment');

        if ($file->approval_status === 'pending_dept' && static::isDeptAdmin($user)) {
            $deptId         = $user->subDepartment?->department_id;
            $uploaderDeptId = $file->uploadedBy?->subDepartment?->department_id;
            if ($deptId && $uploaderDeptId && (int) $deptId === (int) $uploaderDeptId) {
                return true;
            }
        }

        if ($file->approval_status !== 'published') {
            return false;
        }

        if ($file->employeeCanAccess($user->id, $level)) {
            return true;
        }

        $userSubDept    = $user->subDepartment?->id;
        $uploaderSubDept = $file->uploadedBy?->sub_department_id;
        if ($userSubDept && $uploaderSubDept && (int) $userSubDept === (int) $uploaderSubDept) {
            return true;
        }

        if (static::isDeptAdmin($user)) {
            $deptId         = $user->subDepartment?->department_id;
            $uploaderDeptId = $file->uploadedBy?->subDepartment?->department_id;
            if ($deptId && $uploaderDeptId && (int) $deptId === (int) $uploaderDeptId) {
                return true;
            }
        }

        return false;
    }

    /** Folder IDs for folders containing shared files, plus all ancestor folders. */
    private static function folderIdsAccessibleViaShare(Employee $user): array
    {
        $targetIds = File::query()
            ->where('is_deleted', false)
            ->where('approval_status', 'published')
            ->whereNotNull('folder_id')
            ->whereHas('permissions', fn ($p) => $p->where('employee_id', $user->id))
            ->distinct()
            ->pluck('folder_id');

        if ($targetIds->isEmpty()) {
            return [];
        }

        $byId = Folder::query()
            ->where('is_deleted', false)
            ->get(['id', 'parent_id'])
            ->keyBy('id');

        $allIds = [];
        foreach ($targetIds as $folderId) {
            $currentId = $folderId;
            while ($currentId && isset($byId[$currentId])) {
                $allIds[] = $currentId;
                $currentId = $byId[$currentId]->parent_id;
            }
        }

        return array_values(array_unique($allIds));
    }
}
