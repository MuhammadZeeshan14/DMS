<?php

namespace App\Jobs;

use App\Models\File;
use App\Services\DocumentTextExtractionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\Log;

class MetadataExtractorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(public File $file, public bool $force = false) {}

    // UI-REDESIGN START: queued OCR uses shared extraction service
    public function handle(DocumentTextExtractionService $extractor): void
    {
        $result = $extractor->extract($this->file, force: $this->force);

        Log::info('Metadata extracted', [
            'file_id' => $this->file->id,
            'status' => $result['status'],
        ]);
    }
    // UI-REDESIGN END
}
