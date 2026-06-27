<?php

namespace App\Jobs\AI;

use App\Contracts\AI\AiProviderInterface;
use App\Jobs\AutoIndexJob;
use App\Models\ActivityLog;
use App\Models\File;
use App\Services\AI\AiGuardService;
use App\Services\AI\AutoTaggingService;
use App\Services\AI\DocumentChunkService;
use App\Services\AI\DocumentSummarizationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessAiEnrichmentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 300;

    public function __construct(public int $fileId) {}

    public function handle(
        AiGuardService $guard,
        DocumentSummarizationService $summarizer,
        AutoTaggingService $tagger,
        DocumentChunkService $chunkService,
        AiProviderInterface $provider,
    ): void {
        $file = File::with('metadata')->find($this->fileId);
        if (!$file || $file->is_deleted) {
            return;
        }

        $skipReason = $guard->skipReason($file);
        if ($skipReason !== null) {
            $file->setMeta('ai_processing_status', 'skipped_' . $skipReason);
            return;
        }

        $text = trim((string) $file->getMeta('ocr_text', ''));
        $min  = (int) config('ai.summarization.min_text_length', 50);

        if (strlen($text) < $min) {
            $file->setMeta('ai_processing_status', 'skipped_no_text');
            return;
        }

        $status  = $file->getMeta('ai_processing_status');
        $hasSummary = (bool) $file->getMeta('ai_summary');
        if ($status === 'completed' && $hasSummary) {
            return;
        }

        $file->setMeta('ai_processing_status', 'processing');

        try {
            if (!$hasSummary) {
                $summary = $summarizer->summarize($file);
                if ($summary === null) {
                    $file->setMeta('ai_processing_status', 'skipped');
                    return;
                }

                $file->setMeta('ai_summary', $summary);
                $file->setMeta('ai_summary_model', $provider->getName());
                $file->setMeta('ai_summary_at', now()->toIso8601String());
            }

            $suggestions = $tagger->suggest($file);
            if ($suggestions !== null) {
                $tagger->storeSuggestions($file, $suggestions);
            }

            $chunkCount = $chunkService->storeChunks($file, $text);
            $file->setMeta('ai_processing_status', 'completed');

            try {
                (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            } catch (\Throwable $indexEx) {
                Log::warning("AutoIndexJob after AI enrichment failed for file {$file->id}: " . $indexEx->getMessage());
            }

            ActivityLog::record('ai_enrichment', $file, [
                'provider' => $provider->getName(),
                'chunks'   => $chunkCount,
                'tags'     => $file->getMeta('ai_suggested_tags'),
            ]);
        } catch (\Throwable $e) {
            $file->setMeta('ai_processing_status', 'failed');
            Log::error("ProcessAiEnrichmentJob failed for file {$this->fileId}: " . $e->getMessage());
            throw $e;
        }
    }
}
