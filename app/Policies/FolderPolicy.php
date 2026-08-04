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
        // UI-REDESIGN START: employee folder creation restriction
        return $e->hasPermission('manage_folders') && !$e->roles()->where('role_name', 'Employee')->exists();
        // UI-REDESIGN END
    }

    public function update(Employee $e, Folder $f): bool
    {
        // UI-REDESIGN START: hierarchy folder management guard
        return UserDataScope::canManageFolder($e, $f, 'edit');
        // UI-REDESIGN END
    }

    public function delete(Employee $e, Folder $f): bool
    {
        // UI-REDESIGN START: hierarchy folder management guard
        return UserDataScope::canManageFolder($e, $f, 'admin');
        // UI-REDESIGN END
    }

    public function move(Employee $e, Folder $f): bool
    {
        return $this->update($e, $f);
    }

    // UI-REDESIGN START: folder copy, sharing, and favorite abilities
    public function copy(Employee $e, Folder $f): bool
    {
        return UserDataScope::canManageFolder($e, $f, 'edit');
    }

    public function share(Employee $e, Folder $f): bool
    {
        return $e->hasPermission('manage_permissions')
            && ($e->isAdmin() || (int) $f->created_by === (int) $e->id || $f->employeeCanAccess($e->id, 'admin'));
    }

    public function favorite(Employee $e, Folder $f): bool
    {
        return $this->view($e, $f);
    }
    // UI-REDESIGN END
}
