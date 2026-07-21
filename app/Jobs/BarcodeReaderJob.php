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
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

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
            // UI-REDESIGN START: portable barcode extraction and routing
            $binary = (new ExecutableFinder())->find('zbarimg');
            if (!$binary) {
                $file->setMeta('barcode_scan_status', 'skipped');
                $file->setMeta('barcode_scan_error', 'zbarimg is not installed on this server.');
                return;
            }

            $process = new Process([$binary, '--quiet', '--raw', $localPath]);
            $process->setTimeout(120);
            $process->run();
            $output = array_values(array_filter(array_map('trim', explode("\n", $process->getOutput()))));

            if (empty($output)) {
                $file->setMeta('barcode_scan_status', 'completed');
                $file->setMeta('barcode_count', 0);
                return;
            }

            $barcodeValue = trim(implode('|', $output));
            $file->setMeta('barcode_value', $barcodeValue);
            $file->setMeta('barcode_count', count($output));
            $file->setMeta('barcode_scan_status', 'completed');

            Log::info("Barcode found", ['file_id' => $file->id, 'value' => $barcodeValue]);

            // Try auto-routing
            $classifyService->applyRoutingRules($file, $barcodeValue);

            // Re-index after new metadata
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
            // UI-REDESIGN END

        } catch (\Exception $e) {
            $file->setMeta('barcode_scan_status', 'failed');
            $file->setMeta('barcode_scan_error', mb_substr($e->getMessage(), 0, 1000));
            Log::warning("Barcode scan failed", ['file_id' => $file->id, 'error' => $e->getMessage()]);
        }
    }
}
