<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Folder;
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FolderController extends Controller
{
    public function tree(Request $request): JsonResponse
    {
        $tree = UserDataScope::rootFolders($request->user())
            ->with(['children' => fn ($q) => $q->where('is_deleted', false)->withCount('files')
                ->with(['children' => fn ($q2) => $q2->where('is_deleted', false)->withCount('files')])])
            ->withCount('files')
            ->get();

        return response()->json(['data' => $tree]);
    }

    public function index(Request $request): JsonResponse
    {
        $folders = UserDataScope::folders($request->user())
            ->with(['parent', 'createdBy'])
            ->withCount(['files', 'children'])
            ->when($request->has('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id))
            ->when(!$request->has('parent_id'), fn ($q) => $q->whereNull('parent_id'))
            ->orderBy('name')
            ->paginate(50);

        return response()->json(['data' => $folders]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Folder::class);

        $d = $request->validate([
            'name'             => 'required|string|max:255',
            'parent_id'        => 'nullable|exists:folders,id',
            'color'            => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'visibility_scope' => 'nullable|in:private,sub_dept,dept,company,all_org',
        ]);

        if (!empty($d['parent_id'])) {
            $parent = Folder::findOrFail($d['parent_id']);
            $this->authorize('view', $parent);
        }

        $user = $request->user();
        $d['created_by']       = $user->id;
        $d['visibility_scope'] = UserDataScope::capVisibilityForUser(
            $user,
            $d['visibility_scope'] ?? 'private'
        );

        $folder = Folder::create($d);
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
            'children'  => fn ($q) => $q->notDeleted(),
            'createdBy',
        ]);
        $folder->setRelation('files', $filesQuery->get());

        return response()->json(['data' => $folder, 'breadcrumb' => $folder->getAncestors()]);
    }

    public function edit(Folder $folder)
    {
        $this->authorize('update', $folder);

        $user = auth()->user();

        $sidebarFolders = UserDataScope::rootFolders($user)
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        $moveTargets = UserDataScope::folders($user)
            ->where('id', '!=', $folder->id)
            ->select('id', 'name', 'parent_id')
            ->orderBy('name')
            ->get()
            ->map(fn ($f) => [
                'id'   => $f->id,
                'name' => $f->parent_id ? Folder::find($f->parent_id)?->name . ' / ' . $f->name : $f->name,
            ]);

        return view('documents.folder_edit', compact('folder', 'sidebarFolders', 'moveTargets'));
    }

    public function update(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('update', $folder);

        $data = $request->validate([
            'name'             => 'sometimes|string|max:255',
            'color'            => 'sometimes|nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'visibility_scope' => 'sometimes|in:private,sub_dept,dept,company,all_org',
            'parent_id'        => 'sometimes|nullable|exists:folders,id',
        ]);

        if (array_key_exists('parent_id', $data)) {
            if ($data['parent_id']) {
                $parent = Folder::findOrFail($data['parent_id']);
                $this->authorize('view', $parent);
            }
            if ((int) $data['parent_id'] === (int) $folder->id) {
                return response()->json(['message' => 'A folder cannot be moved into itself.'], 422);
            }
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
        $this->authorize('move', $folder);

        $request->validate(['parent_id' => 'nullable|exists:folders,id']);

        if ($request->parent_id) {
            $parent = Folder::findOrFail($request->parent_id);
            $this->authorize('view', $parent);
        }

        $folder->update(['parent_id' => $request->parent_id]);
        ActivityLog::record('folder_move', $folder, ['parent_id' => $request->parent_id]);

        return response()->json(['data' => $folder, 'message' => 'Folder moved.']);
    }

    public function destroy(Folder $folder): JsonResponse
    {
        $this->authorize('delete', $folder);

        $this->deleteRecursive($folder);
        ActivityLog::record('folder_delete', $folder);

        return response()->json(['message' => 'Folder deleted.']);
    }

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
