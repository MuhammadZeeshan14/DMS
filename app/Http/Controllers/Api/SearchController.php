<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ActivityLog, SavedSearch};
use App\Services\Search\DocumentSearchService;
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(
        private DocumentSearchService $searchService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $employee = $request->user();
        $q = $this->searchService->buildQuery($employee, $request, advanced: true)
            ->when(!$request->boolean('include_deleted'), fn ($q) => $q->where('is_deleted', false));

        $pp      = min((int) ($request->per_page ?? 20), 100);
        $results = $q->paginate($pp);

        ActivityLog::record('search', null, [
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
