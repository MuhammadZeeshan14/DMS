<?php
namespace App\Policies;

use App\Models\Employee;
use App\Models\File;
use App\Support\UserDataScope;

class FilePolicy
{
    // UI-REDESIGN START: folder-level file authorization
    public function view(Employee $e, File $f): bool
    {
        return $e->hasPermission('view_files') && UserDataScope::canAccessFile($e, $f, 'view');
    }

    public function download(Employee $e, File $f): bool
    {
        return $e->hasPermission('download_files') && UserDataScope::canAccessFile($e, $f, 'download');
    }

    public function update(Employee $e, File $f): bool
    {
        if (!$e->hasPermission('edit_files')) {
            return false;
        }

        return UserDataScope::canAccessFile($e, $f, 'edit');
    }

    public function delete(Employee $e, File $f): bool
    {
        return $e->hasPermission('delete_files') && UserDataScope::canAccessFile($e, $f, 'admin');
    }

    public function share(Employee $e, File $f): bool
    {
        return $e->hasPermission('manage_permissions') && UserDataScope::canAccessFile($e, $f, 'admin');
    }

    public function create(Employee $e): bool
    {
        return $e->hasPermission('upload_files');
    }

    public function checkin(Employee $e, File $f): bool
    {
        if (!UserDataScope::canAccessFile($e, $f, 'edit')) {
            return false;
        }

        return $f->checked_out_by === $e->id || ($e->hasPermission('edit_files') && (int) $f->uploaded_by === (int) $e->id);
    }

    public function checkout(Employee $e, File $f): bool
    {
        return $this->update($e, $f);
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: document approval workflow abilities
    public function submitApproval(Employee $e, File $f): bool
    {
        return $this->update($e, $f) && $f->is_latest_version && !$f->pendingApproval();
    }

    public function approve(Employee $e, File $f): bool
    {
        return $e->hasPermission('approve_files') && UserDataScope::canAccessFile($e, $f, 'view');
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: archive management abilities
    public function archive(Employee $e, File $f): bool
    {
        return $e->hasPermission('delete_files') && UserDataScope::canAccessFile($e, $f, 'admin');
    }

    public function restoreArchive(Employee $e, File $f): bool
    {
        return $this->archive($e, $f);
    }

    public function legalHold(Employee $e, File $f): bool
    {
        return $this->archive($e, $f);
    }

    public function permanentDelete(Employee $e, File $f): bool
    {
        return $this->archive($e, $f) && $f->getMeta('status') === 'archived' && $f->getMeta('legal_hold') !== '1';
    }
    // UI-REDESIGN END
}
