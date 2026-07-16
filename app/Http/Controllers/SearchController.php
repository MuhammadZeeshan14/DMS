<?php
namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\File;
use App\Models\SavedSearch;
use App\Models\SearchHistory;
use App\Models\SearchIndex;
use App\Services\Search\DocumentSearchService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SearchController extends Controller
{
    public function __construct(
        private DocumentSearchService $searchService
    ) {}

    public function basic(Request $request)
    {
        $results = null;

        if (DocumentSearchService::requestHasFilters($request)) {
            $results = $this->runSearch($request);

            if ($request->filled('q') || $request->filled('file_name')) {
                SearchHistory::create([
                    'employee_id'  => Auth::id(),
                    'query_term'   => $request->get('q') ?? $request->get('file_name'),
                    'filters'      => $request->except(['_token', 'page']),
                    'result_count' => $results->total(),
                ]);

                \App\Models\ActivityLog::record('search', null, [
                    'count'  => $results->total(),
                    'type'   => 'basic',
                ]);
            }
        }

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('search.basic', compact('results', 'sidebarFolders'));
    }

    public function advanced(Request $request)
    {
        $results = null;

        if (DocumentSearchService::requestHasFilters($request)) {
            $results = $this->runSearch($request, advanced: true);

            SearchHistory::create([
                'employee_id'  => Auth::id(),
                'query_term'   => $request->get('file_name') ?? $request->get('q') ?? $request->get('keywords') ?? 'advanced search',
                'filters'      => $request->except(['_token', 'page']),
                'result_count' => $results->total(),
            ]);

            \App\Models\ActivityLog::record('search', null, [
                'count' => $results->total(),
                'type'  => 'advanced',
            ]);
        }

        $folders = UserDataScope::folders()
            ->select('id', 'name', 'parent_id')
            ->orderBy('name')
            ->get();

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        $employee    = Auth::user();
        $departments = $this->departmentsForSearch($employee);

        return view('search.advanced', compact('results', 'folders', 'sidebarFolders', 'departments'));
    }

    /**
     * Dedicated OCR full-text search — searches searchable_text index + ocr_text metadata.
     */
    public function ocr(Request $request)
    {
        $results = null;

        if ($request->filled('q')) {
            $results = $this->runOcrSearch($request);

            SearchHistory::create([
                'employee_id'  => Auth::id(),
                'query_term'   => $request->get('q'),
                'filters'      => array_merge($request->except(['_token', 'page']), ['type' => 'ocr']),
                'result_count' => $results->total(),
            ]);

            \App\Models\ActivityLog::record('search', null, [
                'count' => $results->total(),
                'type'  => 'ocr',
            ]);
        }

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('search.ocr', compact('results', 'sidebarFolders'));
    }

    public function saved(Request $request)
    {
        $savedSearches = SavedSearch::where(function ($q) {
            $q->where('employee_id', Auth::id())
              ->orWhere('is_shared', true);
        })->orderByDesc('created_at')->get();

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('search.saved', compact('savedSearches', 'sidebarFolders'));
    }

    public function saveSearch(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'query'     => 'required|string|max:1000',
            'filters'   => 'nullable|array',
            'is_shared' => 'boolean',
        ]);

        SavedSearch::create([
            'employee_id' => Auth::id(),
            'name'        => $validated['name'],
            'query'       => $validated['query'],
            'filters'     => $validated['filters'] ?? [],
            'is_shared'   => $validated['is_shared'] ?? false,
        ]);

        return response()->json(['success' => true, 'message' => 'Search saved.']);
    }

    public function destroySaved(SavedSearch $savedSearch)
    {
        if ($savedSearch->employee_id !== Auth::id()) {
            abort(403);
        }
        $savedSearch->delete();

        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Saved search deleted.']);
        }

        return back()->with('success', 'Saved search deleted.');
    }

    public function suggest(Request $request)
    {
        $q = $request->get('q', '');

        if (strlen($q) < 2) {
            $recent = SearchHistory::where('employee_id', Auth::id())
                ->orderByDesc('created_at')
                ->limit(8)
                ->pluck('query_term')
                ->unique()
                ->values();

            return response()->json(['suggestions' => $recent, 'type' => 'recent']);
        }

        $names = UserDataScope::files()
            ->latestVersions()
            ->where('name', 'LIKE', "%{$q}%")
            ->limit(5)
            ->pluck('name');

        $fileIds = UserDataScope::files()->pluck('id');

        $tags = DB::table('files_metadata')
            ->where('meta_key', 'tags')
            ->where('meta_value', 'LIKE', "%{$q}%")
            ->when($fileIds->isNotEmpty(), fn ($q) => $q->whereIn('file_id', $fileIds))
            ->when($fileIds->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->limit(3)
            ->pluck('meta_value')
            ->flatMap(fn ($t) => explode(',', $t))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => stripos($t, $q) !== false)
            ->unique()
            ->take(5);

        return response()->json([
            'suggestions' => $names->merge($tags)->unique()->take(10)->values(),
            'type'        => 'live',
        ]);
    }

    private function runOcrSearch(Request $request)
    {
        $employee = Auth::user();
        $term     = $request->get('q');

        $scopedIds = UserDataScope::files($employee)->latestVersions()->pluck('id');

        $matchedIds = collect();

        // Prefer FULLTEXT search_index when available
        if (Schema::hasTable('search_index') && $scopedIds->isNotEmpty()) {
            $driver = Schema::getConnection()->getDriverName();
            $indexQuery = SearchIndex::query()->whereIn('file_id', $scopedIds);

            if ($driver === 'mysql') {
                try {
                    $matchedIds = (clone $indexQuery)
                        ->whereRaw('MATCH(searchable_text) AGAINST(? IN BOOLEAN MODE)', [$this->toBooleanQuery($term)])
                        ->pluck('file_id');
                } catch (\Throwable) {
                    $matchedIds = collect();
                }
            }

            if ($matchedIds->isEmpty()) {
                $matchedIds = $indexQuery
                    ->where('searchable_text', 'LIKE', "%{$term}%")
                    ->pluck('file_id');
            }
        }

        // Also match OCR metadata (non-confidential only)
        $ocrIds = DB::table('files_metadata')
            ->where('meta_key', 'ocr_text')
            ->where('meta_value', 'LIKE', "%{$term}%")
            ->when($scopedIds->isNotEmpty(), fn ($q) => $q->whereIn('file_id', $scopedIds))
            ->pluck('file_id');

        // Exclude confidential for OCR body hits
        $confidentialIds = DB::table('files_metadata')
            ->where('meta_key', 'confidentiality')
            ->where('meta_value', 'confidential')
            ->whereIn('file_id', $ocrIds)
            ->pluck('file_id');

        $ocrIds = $ocrIds->diff($confidentialIds);
        $allIds = $matchedIds->merge($ocrIds)->unique()->values();

        $query = UserDataScope::files($employee)
            ->with(['uploadedBy', 'folder', 'metadata'])
            ->latestVersions()
            ->when($allIds->isNotEmpty(), fn ($q) => $q->whereIn('id', $allIds))
            ->when($allIds->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'));

        if ($request->filled('file_type')) {
            $query->where('document_type', $request->file_type);
        }

        return $query->orderByDesc('created_at')->paginate(20)->withQueryString();
    }

    private function toBooleanQuery(string $term): string
    {
        $words = preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return collect($words)
            ->map(fn ($w) => '+' . preg_replace('/[+\-><()~*\"@]+/', '', $w) . '*')
            ->filter(fn ($w) => strlen($w) > 2)
            ->implode(' ') ?: $term;
    }

    private function runSearch(Request $request, bool $advanced = false)
    {
        $query = $this->searchService->buildQuery(Auth::user(), $request, $advanced);

        return $query->paginate(20)->withQueryString();
    }

    /** Departments the current user may filter by in advanced search. */
    private function departmentsForSearch($employee)
    {
        if (UserDataScope::isAdmin($employee)) {
            return Department::active()->orderBy('name')->get(['id', 'name']);
        }

        $dept = $employee->subDepartment?->department;
        if ($dept && (UserDataScope::isDeptAdmin($employee) || $dept->is_active)) {
            return collect([$dept]);
        }

        return collect();
    }
}
