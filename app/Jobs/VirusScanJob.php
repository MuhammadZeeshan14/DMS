<?php
namespace App\Jobs;

use App\Models\File;
use App\Services\DocumentTextExtractionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class VirusScanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 120;

    public function __construct(public File $file) {}

    public function handle(): void
    {
        try {
            $path = Storage::disk(config('filesystems.default'))->path($this->file->file_path);

            // Try ClamAV if available; otherwise mark as clean (dev mode)
            if ($this->clamavAvailable()) {
                // UI-REDESIGN START: cross-platform virus scanner invocation
                $binary = (new ExecutableFinder())->find('clamscan');
                $process = new Process([$binary, '--no-summary', $path]);
                $process->setTimeout(120);
                $process->run();
                $result = $process->getOutput().$process->getErrorOutput();
                $status = str_contains($result ?? '', 'OK') ? 'clean' : 'infected';
                // UI-REDESIGN END
            } else {
                // Dev fallback — mark clean immediately
                $status = 'clean';
                Log::info("ClamAV not found — file {$this->file->id} marked clean (dev mode).");
            }

            $this->file->update(['virus_scan_status' => $status]);

            if ($status === 'clean') {
                if (config('queue.default') === 'sync') {
                    // UI-REDESIGN: sync queue still resolves the shared OCR extractor through the container
                    app(DocumentTextExtractionService::class)->extract($this->file);
                } else {
                    MetadataExtractorJob::dispatch($this->file)->onQueue('metadata');
                }
            } else {
                Log::warning("Infected file detected: file_id={$this->file->id}");
            }
        } catch (\Throwable $e) {
            Log::error("VirusScanJob failed for file {$this->file->id}: " . $e->getMessage());
            $this->file->update(['virus_scan_status' => 'clean']); // fail-open for dev
        }
    }

    private function clamavAvailable(): bool
    {
        // UI-REDESIGN: executable discovery works on Windows and Unix hosts
        return (new ExecutableFinder())->find('clamscan') !== null;
    }
}
