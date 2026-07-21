<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    // UI-REDESIGN START: category management api workflow
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('view_files') || $request->user()->hasPermission('manage_folders'), 403);

        $categories = $this->scopedCategories($request->user())
            ->withCount(['folders' => fn ($query) => $query->where('is_deleted', false)])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $categories]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('manage_folders'), 403);

        $orgId = $this->organizationId($request->user());
        $data = $request->validate($this->rules($orgId));

        $category = Category::create($data + ['org_id' => $orgId]);
        ActivityLog::record('category_create', $category);

        return response()->json(['data' => $category, 'message' => 'Category created.'], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        abort_unless($request->user()->hasPermission('manage_folders'), 403);
        $this->authorizeCategoryScope($request->user(), $category);

        $data = $request->validate($this->rules($category->org_id, $category->id));
        $category->update($data);
        ActivityLog::record('category_update', $category);

        return response()->json(['data' => $category->fresh()->loadCount('folders'), 'message' => 'Category updated.']);
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        abort_unless($request->user()->hasPermission('manage_folders'), 403);
        $this->authorizeCategoryScope($request->user(), $category);

        if ($category->folders()->where('is_deleted', false)->exists()) {
            return response()->json(['message' => 'Move folders out of this category before deleting it.'], 422);
        }

        ActivityLog::record('category_delete', $category);
        $category->delete();

        return response()->json(['message' => 'Category deleted.']);
    }

    private function scopedCategories(Employee $user)
    {
        return Category::query()->where('org_id', $this->organizationId($user));
    }

    private function authorizeCategoryScope(Employee $user, Category $category): void
    {
        abort_unless((int) $category->org_id === $this->organizationId($user), 404);
    }

    private function organizationId(Employee $user): int
    {
        $user->loadMissing('subDepartment.department.office.company');

        return (int) ($user->subDepartment?->department?->office?->company?->organization_id
            ?? Organization::query()->value('id'));
    }

    private function rules(int $orgId, ?int $ignoreId = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')
                    ->where(fn ($query) => $query->where('org_id', $orgId))
                    ->ignore($ignoreId),
            ],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon'  => ['nullable', 'string', 'max:50', 'regex:/^bi-[a-z0-9-]+$/'],
        ];
    }
    // UI-REDESIGN END
}
