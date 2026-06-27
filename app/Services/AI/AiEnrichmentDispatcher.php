<?php

namespace App\Services\AI;

use App\Jobs\AI\ProcessAiEnrichmentJob;
use App\Models\File;
use Illuminate\Support\Facades\Log;

class AiEnrichmentDispatcher
{
    /**
     * Always run synchronously so XAMPP/dev does not require a separate AI queue worker.
     */
    public static function dispatch(File $file): void
    {
        static::dispatchSync($file);
    }

    public static function dispatchSync(File $file): void
    {
        if (!config('ai.enabled', false)) {
            return;
        }

        try {
            ProcessAiEnrichmentJob::dispatchSync($file->id);
        } catch (\Throwable $e) {
            Log::warning("AI enrichment sync failed for file {$file->id}: " . $e->getMessage());
        }
    }
}
