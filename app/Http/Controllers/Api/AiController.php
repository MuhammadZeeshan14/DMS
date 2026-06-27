<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\File;
use App\Services\AI\AiEnrichmentDispatcher;
use App\Services\AI\TagSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function applyTags(Request $request, File $file, TagSuggestionService $tagService): JsonResponse
    {
        $this->authorize('update', $file);

        $request->validate([
            'apply_document_type' => 'sometimes|boolean',
        ]);

        if (!$file->getMeta('ai_suggested_tags') && !$file->getMeta('ai_suggested_document_type')) {
            return response()->json(['message' => 'No AI tag suggestions available for this file.'], 422);
        }

        $result = $tagService->applySuggestions($file, (bool) $request->boolean('apply_document_type'));

        ActivityLog::record('ai_tags_applied', $file, $result);

        $file->load('metadata');

        return response()->json([
            'message' => 'AI suggestions applied to tags.',
            'data'    => [
                'tags'          => implode(', ', $result['tags']),
                'document_type' => $file->document_type,
            ],
        ]);
    }

    public function reprocess(Request $request, File $file): JsonResponse
    {
        $this->authorize('update', $file);

        $file->setMeta('ai_processing_status', 'pending');
        AiEnrichmentDispatcher::dispatchSync($file);

        $file->load('metadata');

        return response()->json([
            'message' => 'AI enrichment reprocessed.',
            'data'    => [
                'ai_summary'              => $file->getMeta('ai_summary'),
                'ai_processing_status'    => $file->getMeta('ai_processing_status'),
                'ai_suggested_tags'       => $file->getMeta('ai_suggested_tags'),
                'ai_suggested_document_type' => $file->getMeta('ai_suggested_document_type'),
            ],
        ]);
    }
}
