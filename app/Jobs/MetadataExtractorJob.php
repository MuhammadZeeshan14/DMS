<?php

namespace App\Jobs;

use App\Jobs\AutoIndexJob;
use App\Models\File;
use App\Services\AI\AiEnrichmentDispatcher;
use App\Services\OCR\OcrService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\Log;

class MetadataExtractorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 300;

    public function __construct(public File $file) {}

    public function handle(OcrService $ocr): void
    {
        try {
            $this->file->setMeta('ocr_status', 'pending');
            $result = $ocr->process($this->file);

            Log::info("Metadata/OCR extracted for file {$this->file->id}", [
                'status' => $result['status'],
                'engine' => $result['meta']['ocr_engine'] ?? null,
            ]);

            try {
                (new AutoIndexJob($this->file->fresh(['metadata', 'customFieldValues'])))->handle();
            } catch (\Throwable $indexEx) {
                Log::warning("AutoIndexJob after metadata failed for file {$this->file->id}: " . $indexEx->getMessage());
            }

            AiEnrichmentDispatcher::dispatch($this->file->fresh());
        } catch (\Throwable $e) {
            Log::error("MetadataExtractorJob failed for file {$this->file->id}: " . $e->getMessage());
            try {
                $this->file->setMeta('ocr_status', 'failed');
                $this->file->setMeta('ocr_error', substr($e->getMessage(), 0, 500));
            } catch (\Throwable) {
                // ignore secondary failure
            }
        }
    }
}
