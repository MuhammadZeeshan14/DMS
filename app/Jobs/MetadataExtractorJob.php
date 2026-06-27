<?php
namespace App\Jobs;

use App\Jobs\AutoIndexJob;
use App\Models\File;
use App\Services\AI\AiEnrichmentDispatcher;
use App\Services\DocumentTextExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};

class MetadataExtractorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 300;

    public function __construct(public File $file) {}

    public function handle(DocumentTextExtractor $textExtractor): void
    {
        try {
            $path = Storage::disk(config('filesystems.default'))->path($this->file->file_path);
            $ext  = strtolower(pathinfo($this->file->file_path, PATHINFO_EXTENSION));
            $mime = $this->file->file_type ?? '';

            $meta = $textExtractor->extract($path, $ext, $mime);

            if (!empty($meta)) {
                $this->file->setMetaBatch($meta);
            }

            Log::info("Metadata extracted for file {$this->file->id} (ext: {$ext})");

            try {
                (new AutoIndexJob($this->file->fresh(['metadata', 'customFieldValues'])))->handle();
            } catch (\Throwable $indexEx) {
                Log::warning("AutoIndexJob after metadata failed for file {$this->file->id}: " . $indexEx->getMessage());
            }

            AiEnrichmentDispatcher::dispatch($this->file->fresh());
        } catch (\Throwable $e) {
            Log::error("MetadataExtractorJob failed for file {$this->file->id}: " . $e->getMessage());
        }
    }
}
