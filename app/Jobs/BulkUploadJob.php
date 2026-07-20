<?php

namespace App\Jobs;

use App\Models\BulkUploadBatch;
use App\Models\BulkUploadItem;
use App\Services\FileUploadService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

// UI-REDESIGN: align the queued job class with its PSR-4 filename
class BulkUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $timeout = 120;

    public function __construct(
        public BulkUploadItem $item,
        public string         $tempPath,
        public array          $sharedData,   // folder_id, document_type, permissions, etc.
        public int            $uploadedBy
    ) {}

    public function handle(FileUploadService $uploadService): void
    {
        $item = $this->item;
        $item->update(['status' => 'processing']);

        try {
            $uploadedFile = new UploadedFile(
                $this->tempPath,
                $item->original_filename,
                mime_content_type($this->tempPath),
                null,
                true  // test mode — suppress size validation
            );

            $result = $uploadService->upload(
                uploadedFile: $uploadedFile,
                data: array_merge($this->sharedData, ['name' => pathinfo($item->original_filename, PATHINFO_FILENAME)]),
                uploadedBy: $this->uploadedBy
            );

            $item->update([
                'file_id' => $result['file']->id,
                'status'  => 'success',
            ]);

            // Atomically increment processed count
            BulkUploadBatch::where('id', $item->batch_id)->increment('processed_files');

        } catch (\Throwable $e) {
            $item->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            BulkUploadBatch::where('id', $item->batch_id)->increment('failed_files');
            Log::error("Bulk file failed: {$item->original_filename}", ['error' => $e->getMessage()]);

        } finally {
            // Clean up temp file
            if (file_exists($this->tempPath)) @unlink($this->tempPath);

            // Check if batch is complete
            $this->updateBatchStatus($item->batch_id);
        }
    }

    private function updateBatchStatus(int $batchId): void
    {
        $batch = BulkUploadBatch::find($batchId);
        if (!$batch) return;

        $done = $batch->processed_files + $batch->failed_files;
        if ($done >= $batch->total_files) {
            $batch->update([
                'status'       => $batch->failed_files > 0 ? 'partial_failure' : 'completed',
                'completed_at' => now(),
            ]);
        }
    }
}
