<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExternalDocumentLink;
use App\Models\File;
use App\Services\ExternalDocumentLinkService;
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExternalDocumentLinkController extends Controller
{
    public function __construct(private ExternalDocumentLinkService $externalLinks) {}

    // UI-REDESIGN START: external document sharing api workflow
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('manage_permissions'), 403);

        $links = ExternalDocumentLink::query()
            ->with(['file:id,name,folder_id', 'creator:id,name'])
            ->whereHas('file', fn ($query) => $query->whereIn('id', UserDataScope::files($request->user())->select('files.id')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return response()->json(['data' => $links]);
    }

    public function store(Request $request, File $file): JsonResponse
    {
        $this->authorize('share', $file);

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'allow_download' => ['nullable', 'boolean'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $created = $this->externalLinks->create($file, $request->user(), $data);

        return response()->json([
            'message' => 'External link created.',
            'data' => [
                'id' => $created['link']->id,
                'url' => $created['url'],
                'expires_at' => $created['link']->expires_at?->toIso8601String(),
                'allow_download' => $created['link']->allow_download,
                'max_uses' => $created['link']->max_uses,
            ],
        ], 201);
    }

    public function destroy(Request $request, ExternalDocumentLink $externalLink): JsonResponse
    {
        $externalLink->load('file');
        $this->authorize('share', $externalLink->file);
        abort_unless($request->user()->isAdmin() || (int) $externalLink->created_by === (int) $request->user()->id, 403);

        $this->externalLinks->revoke($externalLink);

        return response()->json(['message' => 'External link revoked.']);
    }
    // UI-REDESIGN END
}
