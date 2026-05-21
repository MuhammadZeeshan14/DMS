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
        $user = $user ?? auth()->user();
        $query = Folder::query()->where('is_deleted', false);

        if (!static::isAdmin($user)) {
            $query->where('created_by', $user->id);
        }

        return $query;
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

        return static::isAdmin($user) || (int) $folder->created_by === (int) $user->id;
    }

    public static function canAccessFile(Employee $user, File $file): bool
    {
        if ($file->is_deleted) {
            return false;
        }

        return static::isAdmin($user) || (int) $file->uploaded_by === (int) $user->id;
    }
}
