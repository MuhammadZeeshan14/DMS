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
            $query->where('uploaded_by', $user->id);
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
            $q->where('created_by', $user->id);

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

    public static function canAccessFile(Employee $user, File $file): bool
    {
        if ($file->is_deleted) {
            return false;
        }

        return static::isAdmin($user) || (int) $file->uploaded_by === (int) $user->id;
    }
}
