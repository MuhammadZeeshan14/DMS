<?php
namespace App\Policies;

use App\Models\Employee;
use App\Models\File;
use App\Support\UserDataScope;

class FilePolicy
{
    public function view(Employee $e, File $f): bool
    {
        return $e->hasPermission('view_files') && UserDataScope::canAccessFile($e, $f);
    }

    public function download(Employee $e, File $f): bool
    {
        return $e->hasPermission('download_files') && UserDataScope::canAccessFile($e, $f);
    }

    public function update(Employee $e, File $f): bool
    {
        if (!$e->hasPermission('edit_files')) {
            return false;
        }

        return UserDataScope::canAccessFile($e, $f);
    }

    public function delete(Employee $e, File $f): bool
    {
        return $e->hasPermission('delete_files') && UserDataScope::canAccessFile($e, $f);
    }

    public function share(Employee $e, File $f): bool
    {
        return $e->hasPermission('manage_permissions') && UserDataScope::canAccessFile($e, $f);
    }

    public function create(Employee $e): bool
    {
        return $e->hasPermission('upload_files');
    }

    public function checkin(Employee $e, File $f): bool
    {
        if (!UserDataScope::canAccessFile($e, $f)) {
            return false;
        }

        return $f->checked_out_by === $e->id || ($e->hasPermission('edit_files') && (int) $f->uploaded_by === (int) $e->id);
    }

    public function checkout(Employee $e, File $f): bool
    {
        return $this->update($e, $f);
    }
}
