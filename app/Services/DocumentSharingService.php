<?php

namespace App\Services;

use App\Models\DocumentPermission;
use App\Models\File;
use Illuminate\Support\Facades\DB;

class DocumentSharingService
{
    // UI-REDESIGN START: explicit document sharing synchronization
    public const LEVELS = ['view' => 1, 'download' => 2, 'edit' => 3, 'admin' => 4];

    public function grant(File $file, array $permissions, int $grantedBy): void
    {
        $rows = $this->normalizeRows($file, $permissions, $grantedBy);
        if ($rows === []) {
            return;
        }

        DocumentPermission::upsert(
            $rows,
            ['file_id', 'employee_id'],
            ['permission', 'granted_by', 'granted_at']
        );
    }

    public function sync(File $file, array $permissions, int $grantedBy): void
    {
        $rows = $this->normalizeRows($file, $permissions, $grantedBy);
        $employeeIds = collect($rows)->pluck('employee_id')->all();

        DB::transaction(function () use ($file, $rows, $employeeIds) {
            $file->permissions()
                ->when($employeeIds !== [], fn ($query) => $query->whereNotIn('employee_id', $employeeIds))
                ->delete();

            if ($rows !== []) {
                DocumentPermission::upsert(
                    $rows,
                    ['file_id', 'employee_id'],
                    ['permission', 'granted_by', 'granted_at']
                );
            }
        });
    }

    public function effectiveAccess(File $file): array
    {
        $explicit = $file->permissions()
            ->with('employee:id,name,employee_code,email')
            ->get()
            ->map(fn (DocumentPermission $permission) => [
                'source' => 'document',
                'employee_id' => $permission->employee_id,
                'name' => $permission->employee?->name,
                'employee_code' => $permission->employee?->employee_code,
                'permission' => $permission->permission,
                'granted_at' => $permission->granted_at?->toIso8601String(),
            ]);

        return [
            'explicit' => $explicit->values(),
            'folder_visibility' => $file->folder?->visibility_scope ?? 'private',
            'owner_id' => $file->uploaded_by,
        ];
    }

    private function normalizeRows(File $file, array $permissions, int $grantedBy): array
    {
        return collect($permissions)
            ->filter(fn ($permission) => isset($permission['employee_id'], $permission['permission']))
            ->groupBy(fn ($permission) => (int) $permission['employee_id'])
            ->map(function ($items, int $employeeId) use ($file, $grantedBy) {
                if ($employeeId === (int) $file->uploaded_by) {
                    return null;
                }

                $highest = $items->sortByDesc(fn ($item) => self::LEVELS[$item['permission']] ?? 0)->first();
                $level = $highest['permission'] ?? 'view';
                if (!array_key_exists($level, self::LEVELS)) {
                    return null;
                }

                return [
                    'file_id' => $file->id,
                    'employee_id' => $employeeId,
                    'permission' => $level,
                    'granted_by' => $grantedBy,
                    'granted_at' => now(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
    // UI-REDESIGN END
}
