<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class BackupManagementService
{
    private string $directory = 'backups';

    // UI-REDESIGN START: safe backup package creation
    public function create(Employee $employee): array
    {
        $disk = config('filesystems.default');
        Storage::disk($disk)->makeDirectory($this->directory);

        $filename = 'dms-backup-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(6)) . '.zip';
        $relativePath = $this->directory . '/' . $filename;
        $absolutePath = Storage::disk($disk)->path($relativePath);

        $zip = new ZipArchive();
        if ($zip->open($absolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create backup archive.');
        }

        $database = $this->databaseSnapshot();
        $files = $this->storageFiles($disk);
        $manifest = [
            'name' => $filename,
            'created_at' => now()->toIso8601String(),
            'created_by' => ['id' => $employee->id, 'name' => $employee->name],
            'app' => config('app.name', 'DMS Pro'),
            'database_connection' => DB::getDriverName(),
            'table_count' => count($database['tables']),
            'storage_file_count' => count($files),
            'format' => 'dms-backup-v1',
        ];

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->addFromString('database.json', json_encode($database, JSON_PRETTY_PRINT));
        foreach ($files as $file) {
            $zip->addFile(Storage::disk($disk)->path($file), 'storage/' . str_replace('\\', '/', $file));
        }
        $zip->close();

        $result = $this->describe($relativePath);
        ActivityLog::record('backup_create', null, ['filename' => $filename, 'size' => $result['size']]);

        return $result;
    }

    public function list(): array
    {
        $disk = config('filesystems.default');
        Storage::disk($disk)->makeDirectory($this->directory);

        return collect(Storage::disk($disk)->files($this->directory))
            ->filter(fn (string $file) => Str::endsWith($file, '.zip'))
            ->map(fn (string $file) => $this->describe($file))
            ->sortByDesc('created_at')
            ->values()
            ->all();
    }

    public function absolutePathFor(string $filename): string
    {
        $safeName = basename($filename);
        $relativePath = $this->directory . '/' . $safeName;
        abort_unless(Storage::disk(config('filesystems.default'))->exists($relativePath), 404);

        return Storage::disk(config('filesystems.default'))->path($relativePath);
    }
    // UI-REDESIGN END

    // UI-REDESIGN START: restore package verification and guarded application
    public function restoreFromUpload(UploadedFile $backup, Employee $employee, bool $apply = false): array
    {
        $zip = new ZipArchive();
        if ($zip->open($backup->getRealPath()) !== true) {
            throw new RuntimeException('The uploaded backup could not be opened.');
        }

        $manifest = json_decode($zip->getFromName('manifest.json') ?: '', true);
        $database = json_decode($zip->getFromName('database.json') ?: '', true);
        if (($manifest['format'] ?? null) !== 'dms-backup-v1' || !is_array($database['tables'] ?? null)) {
            $zip->close();
            throw new RuntimeException('This is not a valid DMS backup package.');
        }

        $storageEntries = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            $name = str_replace('\\', '/', $entry['name'] ?? '');
            if (Str::startsWith($name, 'storage/') && !Str::contains($name, ['../', '..\\'])) {
                $storageEntries[] = $name;
            }
        }

        if ($apply) {
            $this->applyDatabaseSnapshot($database['tables']);
            $this->applyStorageSnapshot($zip, $storageEntries);
        }

        $zip->close();
        ActivityLog::record($apply ? 'backup_restore_apply' : 'backup_restore_verify', null, [
            'filename' => $backup->getClientOriginalName(),
            'created_at' => $manifest['created_at'] ?? null,
            'tables' => count($database['tables']),
            'storage_files' => count($storageEntries),
            'applied' => $apply,
            'requested_by' => $employee->id,
        ]);

        return [
            'valid' => true,
            'applied' => $apply,
            'manifest' => $manifest,
            'tables' => count($database['tables']),
            'storage_files' => count($storageEntries),
        ];
    }
    // UI-REDESIGN END

    private function describe(string $relativePath): array
    {
        $disk = config('filesystems.default');
        $absolutePath = Storage::disk($disk)->path($relativePath);
        $manifest = $this->readManifest($absolutePath);

        return [
            'filename' => basename($relativePath),
            'path' => $relativePath,
            'size' => Storage::disk($disk)->size($relativePath),
            'checksum' => hash_file('sha256', $absolutePath),
            'created_at' => $manifest['created_at'] ?? date(DATE_ATOM, Storage::disk($disk)->lastModified($relativePath)),
            'table_count' => $manifest['table_count'] ?? null,
            'storage_file_count' => $manifest['storage_file_count'] ?? null,
            'format' => $manifest['format'] ?? null,
        ];
    }

    private function readManifest(string $absolutePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($absolutePath) !== true) {
            return [];
        }
        $manifest = json_decode($zip->getFromName('manifest.json') ?: '[]', true) ?: [];
        $zip->close();

        return $manifest;
    }

    private function databaseSnapshot(): array
    {
        $tables = [];
        foreach ($this->tableNames() as $table) {
            $tables[$table] = [
                'columns' => Schema::getColumnListing($table),
                'rows' => DB::table($table)->get()->map(fn ($row) => (array) $row)->all(),
            ];
        }

        return ['captured_at' => now()->toIso8601String(), 'tables' => $tables];
    }

    private function tableNames(): array
    {
        return match (DB::getDriverName()) {
            'sqlite' => collect(DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
                ->pluck('name')
                ->values()
                ->all(),
            'mysql' => collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
                ->map(fn ($row) => array_values((array) $row)[0])
                ->values()
                ->all(),
            default => collect(Schema::getTables())->map(fn ($table) => $table['name'] ?? $table['schema_qualified_name'] ?? null)->filter()->values()->all(),
        };
    }

    private function storageFiles(string $disk): array
    {
        return collect(Storage::disk($disk)->allFiles())
            ->reject(fn (string $file) => Str::startsWith(str_replace('\\', '/', $file), $this->directory . '/'))
            ->values()
            ->all();
    }

    private function applyDatabaseSnapshot(array $tables): void
    {
        DB::transaction(function () use ($tables) {
            Schema::disableForeignKeyConstraints();
            try {
                foreach ($tables as $table => $payload) {
                    if (!Schema::hasTable($table)) {
                        continue;
                    }
                    DB::table($table)->delete();
                    foreach (array_chunk($payload['rows'] ?? [], 100) as $chunk) {
                        if ($chunk) {
                            DB::table($table)->insert($chunk);
                        }
                    }
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
    }

    private function applyStorageSnapshot(ZipArchive $zip, array $entries): void
    {
        $disk = config('filesystems.default');
        foreach ($entries as $entry) {
            $relative = Str::after($entry, 'storage/');
            if (!$relative || Str::startsWith($relative, $this->directory . '/')) {
                continue;
            }
            Storage::disk($disk)->put($relative, $zip->getFromName($entry));
        }
    }
}
