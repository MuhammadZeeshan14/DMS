<?php
namespace App\Http\Controllers;

use App\Models\File;
use App\Models\SavedSearch;
use App\Models\SearchHistory;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    public function basic(Request $request)
    {
        $results = null;

        if ($request->hasAny(['q', 'file_name', 'file_id', 'owner', 'file_type', 'date_from', 'date_to'])) {
            $results = $this->runSearch($request);

            if ($request->filled('q') || $request->filled('file_name')) {
                SearchHistory::create([
                    'employee_id'  => Auth::id(),
                    'query_term'   => $request->get('q') ?? $request->get('file_name'),
                    'filters'      => $request->except(['_token', 'page']),
                    'result_count' => $results->total(),
                ]);

                \App\Models\ActivityLog::record('search', null, [
                    'query'  => $request->get('q') ?? $request->get('file_name'),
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

        // UI-REDESIGN START: complete metadata-aware advanced search inputs
        if ($request->hasAny(['q', 'file_name', 'file_id', 'owner', 'file_type', 'folder_id',
            'date_from', 'date_to', 'min_size', 'max_size', 'keywords', 'category',
            'department', 'classification', 'status', 'include_ocr', 'confidentiality'])) {
        // UI-REDESIGN END
            $results = $this->runSearch($request, advanced: true);

            SearchHistory::create([
                'employee_id'  => Auth::id(),
                'query_term'   => $request->get('file_name') ?? $request->get('keywords') ?? 'advanced search',
                'filters'      => $request->except(['_token', 'page']),
                'result_count' => $results->total(),
            ]);

            \App\Models\ActivityLog::record('search', null, [
                'query' => $request->get('file_name') ?? $request->get('keywords') ?? 'advanced',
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

        return view('search.advanced', compact('results', 'folders', 'sidebarFolders'));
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

    private function runSearch(Request $request, bool $advanced = false)
    {
        $employee = Auth::user();
        $isAdmin  = UserDataScope::isAdmin($employee);

        $query = UserDataScope::files($employee)
            ->with(['uploadedBy', 'folder', 'metadata'])
            ->latestVersions();

        if ($request->filled('file_name') || $request->filled('q')) {
            $term = $request->get('file_name') ?? $request->get('q');
            $query->where(function ($q) use ($term) {
                $q->where('name', 'LIKE', "%{$term}%")
                  ->orWhereHas('metadata', fn ($m) =>
                      // UI-REDESIGN START: search across complete SRS metadata fields
                      $m->whereIn('meta_key', array_merge(\App\Models\File::SRS_METADATA_KEYS, ['ocr_text', 'original_filename']))
                        ->where('meta_value', 'LIKE', "%{$term}%")
                      // UI-REDESIGN END
                  );
            });
        }

        if ($request->filled('file_id')) {
            $query->whereHas('metadata', fn ($m) =>
                $m->where('meta_key', 'file_id')
                  ->where('meta_value', 'LIKE', "%{$request->file_id}%")
            );
        }

        if ($request->filled('owner')) {
            if ($isAdmin) {
                $query->whereHas('uploadedBy', fn ($e) =>
                    $e->where('name', 'LIKE', "%{$request->owner}%")
                );
            } else {
                $query->where('uploaded_by', $employee->id);
            }
        }

        if ($request->filled('file_type') && $request->file_type !== 'all') {
            $query->where('document_type', $request->file_type);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($advanced) {
            if ($request->filled('folder_id')) {
                $folder = UserDataScope::folders($employee)->find($request->folder_id);
                if ($folder) {
                    $allIds = array_merge([$folder->id], $folder->getAllDescendantIds());
                    $query->whereIn('folder_id', $allIds);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            if ($request->filled('keywords')) {
                $kw = $request->keywords;
                $query->where(function ($q) use ($kw, $request) {
                    $q->whereHas('metadata', fn ($m) =>
                        // UI-REDESIGN: keywords search includes all descriptive SRS metadata
                        $m->whereIn('meta_key', ['description', 'tags', 'keywords', 'subject', 'remarks'])
                          ->where('meta_value', 'LIKE', "%{$kw}%")
                    );
                    if ($request->include_ocr) {
                        $q->orWhereHas('metadata', fn ($m) =>
                            $m->where('meta_key', 'ocr_text')->where('meta_value', 'LIKE', "%{$kw}%")
                        );
                    }
                });
            }

            if ($request->filled('min_size')) {
                $query->where('file_size', '>=', $request->min_size * 1048576);
            }
            if ($request->filled('max_size')) {
                $query->where('file_size', '<=', $request->max_size * 1048576);
            }

            if ($request->filled('confidentiality')) {
                $query->whereHas('metadata', fn ($m) =>
                    $m->where('meta_key', 'confidentiality')->where('meta_value', $request->confidentiality)
                );
            }

            // UI-REDESIGN START: structured SRS metadata filters
            foreach (['category', 'department', 'classification', 'status'] as $metadataKey) {
                if ($request->filled($metadataKey)) {
                    $query->whereHas('metadata', fn ($m) =>
                        $m->where('meta_key', $metadataKey)
                          ->where('meta_value', 'LIKE', "%{$request->get($metadataKey)}%")
                    );
                }
            }
            // UI-REDESIGN END
        }

        return $query->orderByDesc('created_at')->paginate(20)->withQueryString();
    }
}
