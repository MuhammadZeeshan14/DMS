<?php
namespace App\Policies;

use App\Models\Employee;
use App\Models\Folder;
use App\Support\UserDataScope;

class FolderPolicy
{
    public function view(Employee $e, Folder $f): bool
    {
        if (!$e->hasAnyPermission('view_files', 'upload_files', 'manage_folders')) {
            return false;
        }

        return UserDataScope::canAccessFolder($e, $f);
    }

    public function create(Employee $e): bool
    {
        return $e->hasPermission('manage_folders');
    }

    public function update(Employee $e, Folder $f): bool
    {
        return $e->hasPermission('manage_folders') && UserDataScope::canAccessFolder($e, $f);
    }

    public function delete(Employee $e, Folder $f): bool
    {
        return $e->hasPermission('manage_folders') && UserDataScope::canAccessFolder($e, $f);
    }

    public function move(Employee $e, Folder $f): bool
    {
        return $this->update($e, $f);
    }
}
