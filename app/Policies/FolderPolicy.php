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
        if (!$e->hasPermission('manage_folders') || !UserDataScope::canAccessFolder($e, $f)) {
            return false;
        }

        return $e->isAdmin() || (int) $f->created_by === (int) $e->id || $f->employeeCanAccess($e->id, 'edit');
    }

    public function delete(Employee $e, Folder $f): bool
    {
        if (!$e->hasPermission('manage_folders') || !UserDataScope::canAccessFolder($e, $f)) {
            return false;
        }

        return $e->isAdmin() || (int) $f->created_by === (int) $e->id || $f->employeeCanAccess($e->id, 'admin');
    }

    public function move(Employee $e, Folder $f): bool
    {
        return $this->update($e, $f);
    }

    // UI-REDESIGN START: folder copy, sharing, and favorite abilities
    public function copy(Employee $e, Folder $f): bool
    {
        return $e->hasPermission('manage_folders') && $this->view($e, $f);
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
