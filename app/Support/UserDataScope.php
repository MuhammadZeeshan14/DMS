<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\File;
use App\Models\Folder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Central data isolation: admins see everything; all other users see only their own records.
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
            // UI-REDESIGN START: visible folders expose their contained documents
            $visibleFolderIds = static::folders($user)->select('folders.id');
            $query->where(function ($files) use ($user, $visibleFolderIds) {
                $files->where('uploaded_by', $user->id)
                    ->orWhereIn('folder_id', $visibleFolderIds)
                    // UI-REDESIGN: include explicit document access grants
                    ->orWhereHas('permissions', fn ($permission) => $permission->where('employee_id', $user->id));
            });
            // UI-REDESIGN END
        }

        return $query;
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
     * (same department, company, or organization as the folder creator).
     */
    public static function applyFolderVisibilityScope(Builder $query, Employee $user): Builder
    {
        $user->loadMissing('subDepartment.department.office.company');
        $deptId    = $user->subDepartment?->department_id;
        $companyId = $user->subDepartment?->department?->office?->company_id;
        $orgId     = $user->subDepartment?->department?->office?->company?->organization_id;

        return $query->where(function ($q) use ($user, $deptId, $companyId, $orgId) {
            // UI-REDESIGN START: include explicit folder access grants
            $q->where('created_by', $user->id)
                ->orWhereHas('permissions', fn ($permission) => $permission->where('employee_id', $user->id));
            // UI-REDESIGN END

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
        });
    }

    /** Highest visibility level this user may assign when creating a folder. */
    public static function capVisibilityForUser(Employee $user, ?string $requested): string
    {
        $requested = $requested ?: 'private';
        $allowed   = match ($user->getBroadestDataScope()) {
            'all_org' => ['private', 'dept', 'company', 'all_org'],
            'company' => ['private', 'dept', 'company'],
            default   => ['private', 'dept'],
        };

        return in_array($requested, $allowed, true) ? $requested : 'private';
    }

    public static function rootFolders(?Employee $user = null): Builder
    {
        return static::folders($user)->whereNull('parent_id');
    }

    public static function activity(?Employee $user = null): Builder
    {
        $user = $user ?? auth()->user();
        $query = ActivityLog::query()->orderByDesc('created_at');

        if (!static::isAdmin($user)) {
            $query->where('employee_id', $user->id);
        }

        return $query;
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

        // UI-REDESIGN START: explicit permissions inherit through the ancestor chain
        $current = $folder;
        while ($current) {
            if ($current->employeeCanAccess($user->id)) {
                return true;
            }
            $current = $current->parent_id ? $current->parent : null;
        }
        // UI-REDESIGN END

        $user->loadMissing('subDepartment.department.office.company');
        $folder->loadMissing('createdBy.subDepartment.department.office.company');

        $creator = $folder->createdBy;
        if (!$creator?->subDepartment) {
            return false;
        }

        $userDept    = $user->subDepartment?->department_id;
        $userCompany = $user->subDepartment?->department?->office?->company_id;
        $userOrg     = $user->subDepartment?->department?->office?->company?->organization_id;

        $creatorDept    = $creator->subDepartment->department_id;
        $creatorCompany = $creator->subDepartment->department?->office?->company_id;
        $creatorOrg     = $creator->subDepartment->department?->office?->company?->organization_id;

        return match ($folder->visibility_scope) {
            'all_org' => $userOrg && $creatorOrg && (int) $userOrg === (int) $creatorOrg,
            'company' => $userCompany && $creatorCompany && (int) $userCompany === (int) $creatorCompany,
            'dept'    => $userDept && $creatorDept && (int) $userDept === (int) $creatorDept,
            default   => false,
        };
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

        // UI-REDESIGN START: folder permission levels govern contained file actions
        return match ($level) {
            'edit' => (int) $folder->created_by === (int) $user->id || $folder->employeeCanAccess($user->id, 'edit'),
            'admin' => (int) $folder->created_by === (int) $user->id || $folder->employeeCanAccess($user->id, 'admin'),
            default => true,
        };
        // UI-REDESIGN END
    }
}
