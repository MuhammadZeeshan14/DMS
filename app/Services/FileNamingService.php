<?php
namespace App\Services;

use App\Models\Employee;
use App\Models\NamingConvention;
use App\Models\NamingSequence;
use Illuminate\Support\Facades\DB;

class FileNamingService
{
    /**
     * Resolve the naming convention for a document_type.
     * Returns null if no convention defined (use original filename).
     */
    public function resolve(string $documentType, Employee $uploader, string $originalName): ?string
    {
        $convention = NamingConvention::where('document_type', $documentType)
            ->where('is_active', true)
            ->first();

        if (!$convention) return null;

        $pattern = $convention->pattern;
        $seq     = $this->nextSequence($documentType);

        $subDept = $uploader->subDepartment->load('department.office.company');
        $dept    = $subDept->department;

        $tokens = [
            '{dept_code}'     => strtoupper(substr($dept->name, 0, 4)),
            '{doc_type}'      => strtoupper(str_replace(' ', '_', $documentType)),
            '{YYYY}'          => now()->format('Y'),
            '{MM}'            => now()->format('m'),
            '{DD}'            => now()->format('d'),
            '{seq}'           => str_pad($seq, 5, '0', STR_PAD_LEFT),   // e.g. 00042
            '{uploader_code}' => $uploader->employee_code,
            '{company_code}'  => $subDept->department->office->company->company_code ?? 'CO',
        ];

        $name = str_replace(array_keys($tokens), array_values($tokens), $pattern);

        // Append original extension
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);
        return $name . ($ext ? '.' . strtolower($ext) : '');
    }

    /**
     * Atomic sequence increment — prevents duplicates under concurrent uploads.
     */
    private function nextSequence(string $documentType): int
    {
        return DB::transaction(function () use ($documentType) {
            $seq = NamingSequence::lockForUpdate()
                ->firstOrCreate(
                    ['document_type' => $documentType, 'year' => now()->year],
                    ['last_seq' => 0]
                );
            $seq->increment('last_seq');
            return $seq->fresh()->last_seq;
        });
    }
}
