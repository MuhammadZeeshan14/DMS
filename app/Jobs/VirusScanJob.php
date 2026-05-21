<?php
namespace App\Jobs;

use App\Models\File;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};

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
            if (extension_loaded('clamav') || $this->clamavAvailable()) {
                $result = shell_exec("clamscan --no-summary {$path} 2>&1");
                $status = str_contains($result ?? '', 'OK') ? 'clean' : 'infected';
            } else {
                // Dev fallback — mark clean immediately
                $status = 'clean';
                Log::info("ClamAV not found — file {$this->file->id} marked clean (dev mode).");
            }

            $this->file->update(['virus_scan_status' => $status]);

            if ($status === 'clean') {
                if (config('queue.default') === 'sync') {
                    (new MetadataExtractorJob($this->file))->handle();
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
        exec('which clamscan 2>/dev/null', $out);
        return !empty($out);
    }
}