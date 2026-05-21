<?php

namespace App\Jobs;

use App\Models\BarcodeRoutingRule;
use App\Models\File;
use App\Services\AutoClassifyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BarcodeReaderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public File $file) {}

    public function handle(AutoClassifyService $classifyService): void
    {
        $file = $this->file->fresh();
        if (!$file || !in_array($file->virus_scan_status, ['clean'])) return;

        $localPath = Storage::disk(config('filesystems.default'))->path($file->file_path);

        try {
            // Run ZBar barcode decoder
            $output   = [];
            $exitCode = null;
            exec("zbarimg --quiet --raw " . escapeshellarg($localPath) . " 2>/dev/null", $output, $exitCode);

            if (empty($output)) return; // No barcodes found

            $barcodeValue = trim(implode('|', $output));
            $file->setMeta('barcode_value', $barcodeValue);
            $file->setMeta('barcode_count', count($output));

            Log::info("Barcode found", ['file_id' => $file->id, 'value' => $barcodeValue]);

            // Try auto-routing
            $classifyService->applyRoutingRules($file, $barcodeValue);

            // Re-index after new metadata
            AutoIndexJob::dispatch($file)->onQueue('indexing');

        } catch (\Exception $e) {
            Log::warning("Barcode scan failed", ['file_id' => $file->id, 'error' => $e->getMessage()]);
        }
    }
}
