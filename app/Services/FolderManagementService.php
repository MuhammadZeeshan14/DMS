<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\{Employee, File, Folder, FolderPermission};
use App\Support\UserDataScope;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class FolderManagementService
{
    // UI-REDESIGN START: recursive folder copy with storage rollback
    public function copy(Folder $source, ?Folder $targetParent, string $requestedName, int $employeeId): Folder
    {
        $copiedPaths = [];

        try {
            return DB::transaction(function () use ($source, $targetParent, $requestedName, $employeeId, &$copiedPaths) {
                $rootCopy = $this->copyFolderNode($source, $targetParent, $requestedName, $employeeId, $copiedPaths);
                if ($targetParent) {
                    $rootCopy->inheritPermissionsFrom($targetParent, $employeeId);
                }

                return $rootCopy->fresh(['parent', 'permissions']);
            });
        } catch (\Throwable $exception) {
            foreach ($copiedPaths as $path) {
                Storage::disk(config('filesystems.default'))->delete($path);
            }
            throw $exception;
        }
    }

    private function copyFolderNode(
        Folder $source,
        ?Folder $targetParent,
        string $name,
        int $employeeId,
        array &$copiedPaths
    ): Folder {
        $copy = Folder::create([
            'parent_id'        => $targetParent?->id,
            'name'             => $name,
            'visibility_scope' => $source->visibility_scope,
            'created_by'       => $employeeId,
            'is_deleted'       => false,
        ]);

        $employee = Employee::findOrFail($employeeId);
        $files = UserDataScope::files($employee)->where('folder_id', $source->id)->with(['metadata', 'customFieldValues'])->get();
        foreach ($files as $file) {
            $this->copyFile($file, $copy, $employeeId, $copiedPaths);
        }

        foreach ($source->children()->notDeleted()->get() as $child) {
            if (!UserDataScope::canAccessFolder($employee, $child)) continue;
            $childCopy = $this->copyFolderNode($child, $copy, $child->name, $employeeId, $copiedPaths);
            $childCopy->inheritPermissionsFrom($copy, $employeeId);
        }

        return $copy;
    }

    private function copyFile(File $source, Folder $target, int $employeeId, array &$copiedPaths): void
    {
        $extension = pathinfo($source->file_path, PATHINFO_EXTENSION);
        $path = sprintf('documents/%s/%s%s', $target->id, Str::uuid(), $extension ? '.'.$extension : '');
        $copied = Storage::disk(config('filesystems.default'))->copy($source->file_path, $path);
        if (!$copied) {
            throw new \RuntimeException("Could not copy {$source->name} in configured storage.");
        }
        $copiedPaths[] = $path;

        $fileCopy = $source->replicate(['parent_file_id', 'checked_out_by', 'checked_out_at']);
        $fileCopy->fill([
            'folder_id'      => $target->id,
            'file_path'      => $path,
            'version'        => 1,
            'parent_file_id' => null,
            'uploaded_by'    => $employeeId,
            'checked_out_by' => null,
            'checked_out_at' => null,
            'is_deleted'     => false,
        ]);
        $fileCopy->save();

        foreach ($source->metadata as $metadata) {
            $values = $metadata->only(['meta_key', 'meta_value']);
            if ($values['meta_key'] === 'file_id' && $values['meta_value']) {
                $values['meta_value'] .= '-COPY-'.Str::upper(Str::random(4));
            }
            $fileCopy->metadata()->create($values);
        }
        foreach ($source->customFieldValues as $customValue) {
            $fileCopy->customFieldValues()->create($customValue->only([
                'custom_field_definition_id', 'field_key', 'field_value', 'value',
            ]));
        }

        // UI-REDESIGN: copied documents receive a fresh searchable index
        (new AutoIndexJob($fileCopy->fresh(['metadata', 'customFieldValues'])))->handle();
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: recursive folder statistics
    public function statistics(Folder $folder): array
    {
        $user = auth()->user();
        $descendantIds = $folder->getAllDescendantIds();
        $visibleDescendantIds = $descendantIds
            ? UserDataScope::folders($user)->whereIn('id', $descendantIds)->pluck('id')->all()
            : [];
        $folderIds = array_merge([$folder->id], $visibleDescendantIds);
        $files = UserDataScope::files()->whereIn('folder_id', $folderIds);
        $directFiles = UserDataScope::files()->where('folder_id', $folder->id);

        return [
            'direct_subfolders' => $folder->children()->notDeleted()->count(),
            'total_subfolders'  => count($visibleDescendantIds),
            'direct_files'      => (clone $directFiles)->count(),
            'total_files'       => (clone $files)->count(),
            'total_size'        => (int) (clone $files)->sum('file_size'),
            'owners'            => (int) (clone $files)->distinct('uploaded_by')->count('uploaded_by'),
            'last_upload'       => (clone $files)->latest('created_at')->value('created_at'),
            'file_types'        => (clone $files)
                ->selectRaw('COALESCE(document_type, file_type) as type, COUNT(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type'),
        ];
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: recursive explicit folder permission synchronization
    public function syncPermissions(Folder $folder, array $permissions, int $grantedBy): void
    {
        $folderIds = array_merge([$folder->id], $folder->getAllDescendantIds());
        $employeeIds = collect($permissions)->pluck('employee_id')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($folderIds, $permissions, $employeeIds, $grantedBy) {
            FolderPermission::whereIn('folder_id', $folderIds)
                ->when($employeeIds, fn ($query) => $query->whereNotIn('employee_id', $employeeIds))
                ->when(!$employeeIds, fn ($query) => $query)
                ->delete();

            $rows = [];
            foreach ($folderIds as $folderId) {
                foreach ($permissions as $permission) {
                    $rows[] = [
                        'folder_id'   => $folderId,
                        'employee_id' => $permission['employee_id'],
                        'permission'  => $permission['permission'],
                        'granted_by'  => $grantedBy,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];
                }
            }

            if ($rows) {
                FolderPermission::upsert($rows, ['folder_id', 'employee_id'], ['permission', 'granted_by', 'updated_at']);
            }
        });
    }
    // UI-REDESIGN END
}
