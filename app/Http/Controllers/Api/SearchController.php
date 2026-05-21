<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, File, SavedSearch};
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $employee = $request->user();
        $q = UserDataScope::files($employee)
            ->with(['folder', 'uploadedBy', 'metadata'])
            ->latestVersions()
            ->when(!$request->boolean('include_deleted'), fn ($q) => $q->where('is_deleted', false));

        if ($request->filled('q')) {
            $t = $request->q;
            $q->where(fn ($inner) =>
                $inner->where('name', 'LIKE', "%$t%")
                      ->orWhere('document_type', 'LIKE', "%$t%")
                      ->orWhereHas('metadata', fn ($m) =>
                          $m->whereIn('meta_key', ['ocr_text', 'description', 'tags', 'file_id'])
                            ->where('meta_value', 'LIKE', "%$t%")
                      )
            );
        }

        $q->when($request->folder_id, fn ($q, $id) => $q->where('folder_id', $id))
          ->when($request->document_type, fn ($q, $t) => $q->where('document_type', $t))
          ->when($request->file_type, fn ($q, $t) => $q->where('file_type', 'LIKE', "%$t%"))
          ->when($request->uploaded_by, fn ($q, $id) => $q->where('uploaded_by', $id))
          ->when($request->owner_id, fn ($q, $id) => $q->where('uploaded_by', $id))
          ->when($request->date_from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
          ->when($request->date_to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d));

        if ($request->filled('department_id') && UserDataScope::isAdmin($employee)) {
            $deptId = $request->department_id;
            $q->whereHas('uploadedBy.subDepartment', fn ($sd) => $sd->where('department_id', $deptId));
        }

        if ($request->filled('tags')) {
            foreach (explode(',', $request->tags) as $tag) {
                $q->whereHas('metadata', fn ($m) => $m->where('meta_key', 'tags')->where('meta_value', 'LIKE', '%' . trim($tag) . '%'));
            }
        }

        if ($request->filled('confidentiality')) {
            $q->whereHas('metadata', fn ($m) => $m->where('meta_key', 'confidentiality')->where('meta_value', $request->confidentiality));
        }

        foreach (['effective', 'expiry'] as $df) {
            if ($request->filled("{$df}_from")) {
                $q->whereHas('metadata', fn ($m) => $m->where('meta_key', "{$df}_date")->where('meta_value', '>=', $request->{"{$df}_from"}));
            }
            if ($request->filled("{$df}_to")) {
                $q->whereHas('metadata', fn ($m) => $m->where('meta_key', "{$df}_date")->where('meta_value', '<=', $request->{"{$df}_to"}));
            }
        }

        $sort = $request->sort ?? 'created_at';
        $dir  = $request->direction === 'asc' ? 'asc' : 'desc';
        if (in_array($sort, ['name', 'created_at', 'file_size', 'document_type', 'version'], true)) {
            $q->orderBy($sort, $dir);
        }

        $pp      = min((int) ($request->per_page ?? 20), 100);
        $results = $q->paginate($pp);

        ActivityLog::record('search', null, [
            'query' => $request->q,
            'count' => $results->total(),
            'type'  => 'api',
        ]);

        return response()->json([
            'data' => $results->items(),
            'meta' => [
                'total'        => $results->total(),
                'current_page' => $results->currentPage(),
                'last_page'    => $results->lastPage(),
                'query'        => $request->q,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'name'    => 'required|string|max:255',
            'query'   => 'required|string|max:1000',
            'filters' => 'nullable|array',
        ]);
        $saved = SavedSearch::create([
            'employee_id' => $request->user()->id,
            'name'        => $v['name'],
            'query'       => $v['query'],
            'filters'     => $v['filters'] ?? [],
            'is_shared'   => false,
        ]);

        return response()->json(['data' => $saved, 'message' => 'Search saved.'], 201);
    }

    public function saved(Request $request): JsonResponse
    {
        $searches = SavedSearch::where(fn ($q) =>
            $q->where('employee_id', $request->user()->id)
              ->orWhere('is_shared', true)
        )->orderByDesc('created_at')->get();

        return response()->json(['data' => $searches]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $search = SavedSearch::where('id', $id)
            ->where('employee_id', $request->user()->id)
            ->firstOrFail();
        $search->delete();

        return response()->json(['message' => 'Saved search deleted.']);
    }
}
