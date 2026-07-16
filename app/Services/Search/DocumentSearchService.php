<?php

namespace App\Services\Search;

use App\Models\Employee;
use App\Support\UserDataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DocumentSearchService
{
    /** Request params that trigger a search when any is filled. */
    public const FILTER_PARAMS = [
        'q', 'file_name', 'name', 'keywords',
        'file_id', 'reference_number', 'barcode_value',
        'author', 'owner',
        'department_id',
        'document_type', 'file_type', 'type',
        'mime_type', 'extension',
        'date_from', 'date_to',
        'tags',
        'approval_status',
        'version',
        'folder_id', 'min_size', 'max_size', 'confidentiality',
    ];

    public function buildQuery(Employee $employee, Request $request, bool $advanced = false): Builder
    {
        $query = UserDataScope::files($employee)
            ->with(['uploadedBy.subDepartment.department', 'folder', 'metadata']);

        if (!$request->filled('version')) {
            $query->latestVersions();
        }

        $this->applyFilters($query, $request, $employee, $advanced);

        $sort = $request->get('sort', 'created_at');
        $dir  = $request->get('direction') === 'asc' ? 'asc' : 'desc';
        if (in_array($sort, ['name', 'created_at', 'file_size', 'document_type', 'version'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->orderByDesc('created_at');
        }

        return $query;
    }

    public function applyFilters(Builder $query, Request $request, Employee $employee, bool $advanced = false): void
    {
        $this->applyKeywordFilter($query, $request, $advanced);
        $this->applyNameFilter($query, $request);
        $this->applyNumberFilters($query, $request);
        $this->applyAuthorFilter($query, $request);
        $this->applyDepartmentFilter($query, $request, $employee);
        $this->applyDocumentTypeFilter($query, $request);
        $this->applyFileTypeFilter($query, $request);
        $this->applyDateFilters($query, $request);
        $this->applyTagsFilter($query, $request);
        $this->applyStatusFilter($query, $request);
        $this->applyVersionFilter($query, $request);

        if ($advanced) {
            $this->applyAdvancedFilters($query, $request);
        }
    }

    public static function requestHasFilters(Request $request): bool
    {
        foreach (self::FILTER_PARAMS as $param) {
            if ($request->filled($param)) {
                return true;
            }
        }

        return false;
    }

    private function applyKeywordFilter(Builder $query, Request $request, bool $advanced): void
    {
        if (!$request->filled('q') && !$request->filled('keywords')) {
            return;
        }

        $term = $request->get('q') ?? $request->get('keywords');
        $includeOcr = !$advanced || $request->boolean('include_ocr');
        $metaKeys = [
            'description', 'tags', 'file_id', 'ai_summary',
            'barcode_value', 'reference_number', 'remarks', 'owner_name',
        ];
        if ($includeOcr) {
            $metaKeys[] = 'ocr_text';
        }

        $query->where(function ($q) use ($term, $metaKeys) {
            $q->where('name', 'LIKE', "%{$term}%")
              ->orWhereHas('metadata', function ($m) use ($term, $metaKeys) {
                  $m->whereIn('meta_key', $metaKeys)
                    ->where('meta_value', 'LIKE', "%{$term}%");
                  if (in_array('ocr_text', $metaKeys, true)) {
                      $m->where(function ($inner) {
                          $inner->where('meta_key', '!=', 'ocr_text')
                              ->orWhereNotExists(function ($sub) {
                                  $sub->select(DB::raw(1))
                                      ->from('files_metadata as fm2')
                                      ->whereColumn('fm2.file_id', 'files_metadata.file_id')
                                      ->where('fm2.meta_key', 'confidentiality')
                                      ->where('fm2.meta_value', 'confidential');
                              });
                      });
                  }
              });

            if (Schema::hasTable('search_index')) {
                $q->orWhereIn('id', function ($sub) use ($term) {
                    $sub->select('file_id')
                        ->from('search_index')
                        ->where('searchable_text', 'LIKE', "%{$term}%");
                });
            }
        });
    }

    private function applyNameFilter(Builder $query, Request $request): void
    {
        if (!$request->filled('file_name') && !$request->filled('name')) {
            return;
        }

        $name = $request->get('file_name') ?? $request->get('name');
        if ($request->filled('q') && ($request->get('file_name') === $request->get('q') || $request->get('name') === $request->get('q'))) {
            return;
        }

        $query->where('name', 'LIKE', "%{$name}%");
    }

    private function applyNumberFilters(Builder $query, Request $request): void
    {
        if ($request->filled('file_id')) {
            $val = $request->file_id;
            $query->where(function ($q) use ($val) {
                $q->whereHas('metadata', fn ($m) =>
                    $m->where('meta_key', 'file_id')->where('meta_value', 'LIKE', "%{$val}%")
                )->orWhere('id', $val);
            });
        }

        if ($request->filled('reference_number')) {
            $val = $request->reference_number;
            $query->whereHas('metadata', fn ($m) =>
                $m->where('meta_key', 'reference_number')->where('meta_value', 'LIKE', "%{$val}%")
            );
        }

        if ($request->filled('barcode_value')) {
            $val = $request->barcode_value;
            $query->whereHas('metadata', fn ($m) =>
                $m->where('meta_key', 'barcode_value')->where('meta_value', 'LIKE', "%{$val}%")
            );
        }
    }

    private function applyAuthorFilter(Builder $query, Request $request): void
    {
        if (!$request->filled('author') && !$request->filled('owner')) {
            return;
        }

        $author = $request->get('author') ?? $request->get('owner');
        $query->where(function ($q) use ($author) {
            $q->whereHas('uploadedBy', fn ($e) => $e->where('name', 'LIKE', "%{$author}%"))
              ->orWhereHas('metadata', fn ($m) =>
                  $m->where('meta_key', 'owner_name')->where('meta_value', 'LIKE', "%{$author}%")
              );
        });
    }

    private function applyDepartmentFilter(Builder $query, Request $request, Employee $employee): void
    {
        if (!$request->filled('department_id')) {
            return;
        }

        $deptId = (int) $request->department_id;
        if ($deptId <= 0) {
            return;
        }

        if (!UserDataScope::isAdmin($employee)) {
            $userDeptId = (int) ($employee->subDepartment?->department_id ?? 0);
            if ($userDeptId <= 0 || $deptId !== $userDeptId) {
                $query->whereRaw('1 = 0');

                return;
            }
        }

        $query->whereHas(
            'uploadedBy.subDepartment',
            fn ($sd) => $sd->where('department_id', $deptId)
        );
    }

    private function applyDocumentTypeFilter(Builder $query, Request $request): void
    {
        $category = $request->get('document_type')
            ?? ($request->get('file_type') !== 'all' ? $request->get('file_type') : null)
            ?? ($request->get('type') !== 'all' ? $request->get('type') : null);

        if ($category && $category !== 'all') {
            $query->where('document_type', $category);
        }
    }

    private function applyFileTypeFilter(Builder $query, Request $request): void
    {
        if ($request->filled('mime_type')) {
            $mime = $request->mime_type;
            $query->where('file_type', 'LIKE', "%{$mime}%");
        }

        if ($request->filled('extension')) {
            $ext = ltrim(strtolower($request->extension), '.');
            $query->where(function ($q) use ($ext) {
                $q->where('name', 'LIKE', "%.{$ext}")
                  ->orWhere('file_type', 'LIKE', "%{$ext}%");
            });
        }
    }

    private function applyDateFilters(Builder $query, Request $request): void
    {
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
    }

    private function applyTagsFilter(Builder $query, Request $request): void
    {
        if (!$request->filled('tags')) {
            return;
        }

        foreach (explode(',', $request->tags) as $tag) {
            $tag = trim($tag);
            if ($tag === '') {
                continue;
            }
            $query->whereHas('metadata', fn ($m) =>
                $m->where('meta_key', 'tags')->where('meta_value', 'LIKE', "%{$tag}%")
            );
        }
    }

    private function applyStatusFilter(Builder $query, Request $request): void
    {
        if (!$request->filled('approval_status')) {
            return;
        }

        $status = $request->approval_status;
        if ($status === 'all') {
            return;
        }

        $allowed = array_keys(config('approval.statuses', []));
        if (in_array($status, $allowed, true)) {
            $query->where('approval_status', $status);
        }
    }

    private function applyVersionFilter(Builder $query, Request $request): void
    {
        if (!$request->filled('version')) {
            return;
        }

        $query->where('version', (int) $request->version);
    }

    private function applyAdvancedFilters(Builder $query, Request $request): void
    {
        if ($request->filled('folder_id')) {
            $employee = auth()->user();
            $folder   = UserDataScope::folders($employee)->find($request->folder_id);
            if ($folder) {
                $allIds = array_merge([$folder->id], $folder->getAllDescendantIds());
                $query->whereIn('folder_id', $allIds);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('min_size')) {
            $query->where('file_size', '>=', (float) $request->min_size * 1048576);
        }
        if ($request->filled('max_size')) {
            $query->where('file_size', '<=', (float) $request->max_size * 1048576);
        }

        if ($request->filled('confidentiality')) {
            $query->whereHas('metadata', fn ($m) =>
                $m->where('meta_key', 'confidentiality')->where('meta_value', $request->confidentiality)
            );
        }
    }
}
