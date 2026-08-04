<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Folder;
use App\Models\FolderFavorite;
use App\Models\Organization;
use App\Services\FolderManagementService;
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FolderController extends Controller
{
    // UI-REDESIGN: folder management service integration
    public function __construct(private FolderManagementService $folderService) {}

    // UI-REDESIGN START: complete folder listing state and statistics
    public function tree(Request $request): JsonResponse
    {
        $folders = UserDataScope::folders($request->user())
            ->withCount('files')
            ->withExists(['favorites as is_favorite' => fn ($query) => $query->where('employee_id', $request->user()->id)])
            ->orderBy('name')
            ->get();

        // Build the complete accessible hierarchy without an artificial depth limit.
        $accessibleIds = $folders->modelKeys();
        $byParent = $folders->groupBy(fn (Folder $folder) => $folder->parent_id ?? 'root');
        $build = function ($parentId) use (&$build, $byParent) {
            return ($byParent->get($parentId, collect()))->map(function (Folder $folder) use (&$build) {
                $folder->setRelation('children', $build($folder->id));
                return $folder;
            })->values();
        };
        $rootFolders = $folders->filter(fn (Folder $folder) => !$folder->parent_id || !in_array($folder->parent_id, $accessibleIds, true));
        $tree = $rootFolders->map(function (Folder $folder) use (&$build) {
            $folder->setRelation('children', $build($folder->id));
            return $folder;
        })->values();

        return response()->json(['data' => $tree]);
    }

    public function index(Request $request): JsonResponse
    {
        $folders = UserDataScope::folders($request->user())
            // UI-REDESIGN: expose folder category in list responses
            ->with(['parent', 'createdBy', 'category'])
            ->withCount(['files', 'children'])
            ->withExists(['favorites as is_favorite' => fn ($query) => $query->where('employee_id', $request->user()->id)])
            ->when($request->has('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id))
            ->when(!$request->has('parent_id'), fn ($q) => $q->whereNull('parent_id'))
            ->orderBy('name')
            ->paginate(50);

        return response()->json(['data' => $folders]);
    }
    // UI-REDESIGN END

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Folder::class);

        $d = $request->validate([
            // UI-REDESIGN: unique active folder name within the selected parent
            'name'             => [
                'required', 'string', 'max:255',
                Rule::unique('folders', 'name')->where(fn ($query) => $query
                    ->where('parent_id', $request->input('parent_id'))
                    ->where('is_deleted', false)),
            ],
            'parent_id'        => 'nullable|exists:folders,id',
            // UI-REDESIGN: folder category assignment validation
            'category_id'      => 'nullable|exists:categories,id',
            'visibility_scope' => 'nullable|in:private,dept,company,all_org',
        ]);

        if (!empty($d['parent_id'])) {
            $parent = Folder::findOrFail($d['parent_id']);
            $this->authorize('view', $parent);
        }

        $user = $request->user();
        // UI-REDESIGN START: employee folder creation restriction
        if (!UserDataScope::canCreateFolderIn($user, $parent ?? null)) {
            abort(403);
        }
        // UI-REDESIGN END
        $this->validateCategoryForUser($user, $d['category_id'] ?? null);
        $d['created_by']       = $user->id;
        $d['visibility_scope'] = UserDataScope::capVisibilityForUser(
            $user,
            $d['visibility_scope'] ?? 'private'
        );

        $folder = Folder::create($d);
        // UI-REDESIGN START: inherit explicit access when creating nested folders
        if (!empty($d['parent_id'])) {
            $folder->inheritPermissionsFrom($parent, $user->id);
        }
        // UI-REDESIGN END
        ActivityLog::record('folder_create', $folder);

        return response()->json(['data' => $folder, 'message' => 'Folder created.'], 201);
    }

    public function show(Folder $folder): JsonResponse
    {
        $this->authorize('view', $folder);

        $user = request()->user();
        $filesQuery = UserDataScope::files($user)->where('folder_id', $folder->id);

        $folder->load([
            'parent',
            'category',
            'children'  => fn ($q) => $q->notDeleted(),
            'createdBy',
            'permissions.employee:id,name,employee_code',
        ]);
        $folder->setRelation('files', $filesQuery->get());

        // UI-REDESIGN START: complete folder detail state
        return response()->json([
            'data'        => $folder,
            'breadcrumb'  => $folder->getAncestors(),
            'is_favorite' => $folder->isFavoriteFor($user->id),
            'statistics'  => $this->folderService->statistics($folder),
        ]);
        // UI-REDESIGN END
    }

    public function edit(Folder $folder)
    {
        $this->authorize('update', $folder);

        $sidebarFolders = UserDataScope::rootFolders()
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        // UI-REDESIGN START: folder move and explicit-access editor data
        $user = request()->user();
        $excludedIds = array_merge([$folder->id], $folder->getAllDescendantIds());
        $moveTargets = UserDataScope::folders($user)
            ->whereNotIn('id', $excludedIds)
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id']);
        // UI-REDESIGN START: folder category editor data
        $folder->load(['permissions.employee:id,name,employee_code', 'category']);
        $categories = $this->categoryQueryFor($user)
            ->orderBy('name')
            ->get(['id', 'name', 'color', 'icon']);
        // UI-REDESIGN END

        $sharingCandidates = Employee::active()
            ->where('id', '!=', $user->id)
            ->when(!$user->isAdmin(), function ($query) use ($user) {
                $departmentId = $user->getDepartmentId();
                $query->whereHas('subDepartment', fn ($subDepartment) => $subDepartment->where('department_id', $departmentId));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code']);

        return view('documents.folder_edit', compact('folder', 'sidebarFolders', 'moveTargets', 'sharingCandidates', 'categories'));
        // UI-REDESIGN END
    }

    public function update(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('update', $folder);

        $data = $request->validate([
            // UI-REDESIGN: preserve sibling-name uniqueness during rename
            'name'             => [
                'sometimes', 'string', 'max:255',
                Rule::unique('folders', 'name')->where(fn ($query) => $query
                    ->where('parent_id', $folder->parent_id)
                    ->where('is_deleted', false))->ignore($folder->id),
            ],
            // UI-REDESIGN: folder category update validation
            'category_id'      => 'sometimes|nullable|exists:categories,id',
            'visibility_scope' => 'sometimes|in:private,dept,company,all_org',
        ]);

        if (array_key_exists('category_id', $data)) {
            $this->validateCategoryForUser($request->user(), $data['category_id']);
        }

        if (isset($data['visibility_scope'])) {
            $data['visibility_scope'] = UserDataScope::capVisibilityForUser(
                $request->user(),
                $data['visibility_scope']
            );
        }

        $folder->update($data);
        ActivityLog::record('folder_update', $folder);

        return response()->json(['data' => $folder]);
    }

    public function move(Request $request, Folder $folder): JsonResponse
    {
        // UI-REDESIGN START: hierarchy-safe folder move
        $this->authorize('move', $folder);

        $request->validate(['parent_id' => 'nullable|exists:folders,id']);

        if ($request->parent_id) {
            $parent = Folder::findOrFail($request->parent_id);
            $this->authorize('view', $parent);
            if (in_array($parent->id, array_merge([$folder->id], $folder->getAllDescendantIds()), true)) {
                return response()->json(['message' => 'A folder cannot be moved into itself or one of its descendants.'], 422);
            }
        }

        $duplicate = Folder::notDeleted()
            ->where('id', '!=', $folder->id)
            ->where('parent_id', $request->parent_id)
            ->where('name', $folder->name)
            ->exists();
        if ($duplicate) {
            return response()->json(['message' => 'A folder with this name already exists in the destination.'], 422);
        }

        $folder->update(['parent_id' => $request->parent_id]);
        if (isset($parent)) {
            $folder->inheritPermissionsFrom($parent, $request->user()->id);
            $permissions = $folder->permissions()->get(['employee_id', 'permission'])->toArray();
            $this->folderService->syncPermissions($folder, $permissions, $request->user()->id);
        }
        ActivityLog::record('folder_move', $folder, ['parent_id' => $request->parent_id]);

        return response()->json(['data' => $folder, 'message' => 'Folder moved.']);
        // UI-REDESIGN END
    }

    // UI-REDESIGN START: folder copy, favorite, sharing, and statistics endpoints
    public function copy(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('copy', $folder);
        $data = $request->validate([
            'name'      => 'required|string|max:255',
            'parent_id' => 'nullable|exists:folders,id',
        ]);

        $targetParent = !empty($data['parent_id']) ? Folder::findOrFail($data['parent_id']) : null;
        if ($targetParent) {
            $this->authorize('view', $targetParent);
            if (in_array($targetParent->id, array_merge([$folder->id], $folder->getAllDescendantIds()), true)) {
                return response()->json(['message' => 'A folder cannot be copied into itself or one of its descendants.'], 422);
            }
        }

        $duplicate = Folder::notDeleted()
            ->where('parent_id', $targetParent?->id)
            ->where('name', $data['name'])
            ->exists();
        if ($duplicate) {
            return response()->json(['message' => 'A folder with this name already exists in the destination.'], 422);
        }

        $copy = $this->folderService->copy($folder, $targetParent, $data['name'], $request->user()->id);
        ActivityLog::record('folder_copy', $copy, ['source_folder_id' => $folder->id, 'parent_id' => $targetParent?->id]);

        return response()->json(['data' => $copy, 'message' => 'Folder copied with its accessible contents.'], 201);
    }

    public function favorite(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('favorite', $folder);
        FolderFavorite::firstOrCreate(['folder_id' => $folder->id, 'employee_id' => $request->user()->id]);

        return response()->json(['is_favorite' => true, 'message' => 'Folder added to favorites.']);
    }

    public function unfavorite(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('favorite', $folder);
        FolderFavorite::where('folder_id', $folder->id)->where('employee_id', $request->user()->id)->delete();

        return response()->json(['is_favorite' => false, 'message' => 'Folder removed from favorites.']);
    }

    public function favorites(Request $request): JsonResponse
    {
        $folders = UserDataScope::folders($request->user())
            ->whereHas('favorites', fn ($query) => $query->where('employee_id', $request->user()->id))
            ->withCount(['files', 'children'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $folders]);
    }

    public function statistics(Folder $folder): JsonResponse
    {
        $this->authorize('view', $folder);

        return response()->json(['data' => $this->folderService->statistics($folder)]);
    }

    public function updatePermissions(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('share', $folder);
        $data = $request->validate([
            'permissions'               => 'present|array',
            'permissions.*.employee_id' => 'required|distinct|exists:employees,id',
            'permissions.*.permission'  => 'required|in:view,edit,admin',
        ]);

        $this->folderService->syncPermissions($folder, $data['permissions'], $request->user()->id);
        ActivityLog::record('folder_permissions_updated', $folder, ['recipients' => count($data['permissions'])]);

        return response()->json([
            'data' => $folder->fresh('permissions.employee:id,name,employee_code'),
            'message' => 'Folder access updated for this folder and its existing subfolders.',
        ]);
    }
    // UI-REDESIGN END

    public function destroy(Folder $folder): JsonResponse
    {
        $this->authorize('delete', $folder);

        $this->deleteRecursive($folder);
        ActivityLog::record('folder_delete', $folder);

        return response()->json(['message' => 'Folder deleted.']);
    }

    // UI-REDESIGN START: org-scoped folder category guard
    private function categoryQueryFor(Employee $user)
    {
        return Category::query()->where('org_id', $this->organizationId($user));
    }

    private function validateCategoryForUser(Employee $user, mixed $categoryId): void
    {
        if (!$categoryId) {
            return;
        }

        if (!$this->categoryQueryFor($user)->whereKey($categoryId)->exists()) {
            throw ValidationException::withMessages([
                'category_id' => 'The selected category is not available in your organization.',
            ]);
        }
    }

    private function organizationId(Employee $user): int
    {
        $user->loadMissing('subDepartment.department.office.company');

        return (int) ($user->subDepartment?->department?->office?->company?->organization_id
            ?? Organization::query()->value('id'));
    }
    // UI-REDESIGN END

    private function deleteRecursive(Folder $f): void
    {
        $f->update(['is_deleted' => true]);
        $f->files()->update(['is_deleted' => true]);
        $f->delete();
        foreach ($f->children as $c) {
            $this->deleteRecursive($c);
        }
    }
}
