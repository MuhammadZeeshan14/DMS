<?php

namespace App\Services\OCR;

use App\Jobs\AutoIndexJob;
use App\Models\ActivityLog;
use App\Models\File;
use App\Services\DocumentTextExtractor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class OcrService
{
    public function __construct(
        private DocumentTextExtractor $extractor,
    ) {}

    /**
     * Run OCR/text extraction for a stored file and persist status metadata.
     *
     * @return array{status: string, meta: array<string, mixed>}
     */
    public function process(File $file, ?string $absolutePath = null): array
    {
        $file->setMeta('ocr_status', 'processing');
        $file->setMeta('ocr_error', '');

        $disk = Storage::disk(config('filesystems.default'));
        $path = $absolutePath ?: $disk->path($file->file_path);
        $ext  = strtolower(pathinfo($file->file_path ?: $file->name, PATHINFO_EXTENSION));
        $mime = $file->file_type ?? '';

        if (!is_file($path)) {
            return $this->markFailed($file, 'Stored file is missing on disk.');
        }

        $needsTools = $this->extractor->requiresExternalTools($ext, $mime);
        if ($needsTools && !$this->hasRequiredTools($ext, $mime)) {
            $msg = 'OCR tools not available (install Tesseract / Poppler, or set OCR_*_PATH in .env).';
            $file->setMeta('ocr_status', 'skipped_no_tools');
            $file->setMeta('ocr_error', $msg);
            $file->setMeta('ocr_processed_at', now()->toIso8601String());

            return ['status' => 'skipped_no_tools', 'meta' => []];
        }

        try {
            $meta = $this->extractor->extract($path, $ext, $mime);
        } catch (\Throwable $e) {
            Log::error("OCR extract failed for file {$file->id}: " . $e->getMessage());

            return $this->markFailed($file, $e->getMessage());
        }

        if (empty($meta) && !$this->extractor->isSupported($ext, $mime)) {
            $file->setMeta('ocr_status', 'unsupported');
            $file->setMeta('ocr_error', 'File type is not supported for text extraction.');
            $file->setMeta('ocr_processed_at', now()->toIso8601String());

            return ['status' => 'unsupported', 'meta' => []];
        }

        if (!empty($meta['ocr_text'])) {
            $file->setMetaBatch($meta);
            $file->setMeta('ocr_status', 'done');
            $file->setMeta('ocr_error', '');
            $file->setMeta('ocr_processed_at', now()->toIso8601String());

            return ['status' => 'done', 'meta' => $meta];
        }

        // Extraction ran but produced no usable text (blank scan, tool silent failure, etc.)
        if (!empty($meta)) {
            $file->setMetaBatch($meta);
        }

        $file->setMeta('ocr_status', 'skipped_no_text');
        $file->setMeta('ocr_error', 'No extractable text found in this document.');
        $file->setMeta('ocr_processed_at', now()->toIso8601String());

        return ['status' => 'skipped_no_text', 'meta' => $meta];
    }

    /**
     * Re-run OCR, refresh search index, and log the action.
     */
    public function reprocess(File $file): array
    {
        $result = $this->process($file->fresh(['metadata']));

        try {
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();
        } catch (\Throwable $e) {
            Log::warning("AutoIndex after OCR reprocess failed for file {$file->id}: " . $e->getMessage());
        }

        ActivityLog::record('ocr_reprocess', $file, [
            'status' => $result['status'],
            'engine' => $result['meta']['ocr_engine'] ?? null,
        ]);

        return $result;
    }

    /**
     * Admin health check for OCR binaries and config.
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $tools = [];
        foreach (['tesseract', 'pdftotext', 'pdftoppm', 'pdfinfo'] as $name) {
            $configured = trim((string) config("ocr.binaries.{$name}", ''));
            $available  = $this->extractor->resolveBinaryPath($name) !== null;

            $tools[$name] = [
                'available' => $available,
                // Do not expose filesystem paths in the UI.
                'source'    => !$available
                    ? null
                    : ($configured !== '' ? 'env' : 'path'),
            ];
        }

        $ready = $tools['tesseract']['available']
            || ($tools['pdftotext']['available'] && $tools['pdftoppm']['available']);

        return [
            'ready'         => $ready,
            'default_lang'  => config('ocr.default_lang', 'eng'),
            'tools'         => $tools,
            'message'       => $ready
                ? 'OCR engine is ready (tools found via PATH or this server’s OCR_*_PATH settings).'
                : 'OCR tools not found. On this server: install Tesseract/Poppler on PATH, or set OCR_*_PATH in .env for this environment only.',
            'statuses'      => config('ocr.statuses', []),
        ];
    }

    private function hasRequiredTools(string $ext, string $mime): bool
    {
        $ext  = strtolower($ext);
        $mime = $mime ?? '';

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'], true) || str_contains($mime, 'image/')) {
            return $this->extractor->resolveBinaryPath('tesseract') !== null;
        }

        if ($ext === 'pdf' || str_contains($mime, 'pdf')) {
            return $this->extractor->resolveBinaryPath('pdftotext') !== null
                || (
                    $this->extractor->resolveBinaryPath('tesseract') !== null
                    && $this->extractor->resolveBinaryPath('pdftoppm') !== null
                );
        }

        // DOCX / TXT — pure PHP
        return true;
    }

    /** @return array{status: string, meta: array<string, mixed>} */
    private function markFailed(File $file, string $message): array
    {
        $file->setMeta('ocr_status', 'failed');
        $file->setMeta('ocr_error', substr($message, 0, 500));
        $file->setMeta('ocr_processed_at', now()->toIso8601String());

        return ['status' => 'failed', 'meta' => []];
    }
}
