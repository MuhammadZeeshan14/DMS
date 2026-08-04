<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use ZipArchive;

class DocumentTextExtractionService
{
    // UI-REDESIGN START: complete OCR and content extraction service
    private const MAX_TEXT_LENGTH = 100000;

    // UI-REDESIGN START: temporary upload OCR extraction
    public function extractPath(string $path, ?string $extension = null): array
    {
        if (!is_file($path)) {
            return [
                'ocr_status' => 'failed',
                'ocr_source' => 'missing_binary',
                'ocr_error'  => 'Temporary upload file is not available for text extraction.',
            ];
        }

        $ext = strtolower($extension ?: pathinfo($path, PATHINFO_EXTENSION));
        $meta = match (true) {
            $ext === 'pdf' => $this->extractPdf($path),
            $ext === 'docx' => $this->extractDocx($path),
            in_array($ext, ['txt', 'csv', 'log'], true) => $this->extractPlainText($path),
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tif', 'tiff', 'webp'], true) => $this->extractImage($path),
            default => ['ocr_engine' => 'unsupported', 'ocr_source' => $this->sourceLabel($ext)],
        };

        $text = trim((string) ($meta['ocr_text'] ?? ''));
        $meta['ocr_status'] = $text !== ''
            ? 'completed'
            : ((($meta['ocr_engine'] ?? null) === 'unsupported') ? 'unsupported' : 'skipped');
        $meta['ocr_processed_at'] = now()->toIso8601String();
        $meta['ocr_source'] = $meta['ocr_source'] ?? $this->sourceLabel($ext);

        if ($text !== '') {
            $meta['ocr_text'] = mb_substr($text, 0, self::MAX_TEXT_LENGTH);
            $meta['word_count'] = (string) str_word_count($text);
        } else {
            $meta['word_count'] = '0';
        }

        return $meta;
    }
    // UI-REDESIGN END

    public function extract(File $file, ?string $sourcePath = null, bool $force = false): array
    {
        $file = $file->fresh(['metadata', 'customFieldValues']) ?? $file;
        $existingText = $file->getMeta('ocr_text');
        if (!$force && $existingText) {
            return ['status' => 'completed', 'text' => $existingText, 'metadata' => $file->metadataMap()->all()];
        }

        $file->setMeta('ocr_status', 'processing');

        try {
            $path = $sourcePath ?: Storage::disk(config('filesystems.default'))->path($file->file_path);
            if (!is_file($path)) {
                throw new \RuntimeException('Document binary is not available for OCR.');
            }

            $ext = strtolower(pathinfo($file->file_path ?: $path, PATHINFO_EXTENSION));
            if (!$ext && $sourcePath) {
                $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
            }

            $meta = match (true) {
                $ext === 'pdf' => $this->extractPdf($path),
                $ext === 'docx' => $this->extractDocx($path),
                in_array($ext, ['txt', 'csv', 'log'], true) => $this->extractPlainText($path),
                in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tif', 'tiff', 'webp'], true) => $this->extractImage($path),
                default => [],
            };

            $text = trim((string) ($meta['ocr_text'] ?? ''));
            $meta['ocr_status'] = $text !== '' ? 'completed' : 'skipped';
            $meta['ocr_processed_at'] = now()->toIso8601String();
            $meta['ocr_source'] = $meta['ocr_source'] ?? $this->sourceLabel($ext);

            if ($text !== '') {
                $meta['ocr_text'] = mb_substr($text, 0, self::MAX_TEXT_LENGTH);
                $meta['word_count'] = (string) str_word_count($text);
            }

            $file->setMetaBatch($meta);
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();

            return ['status' => $meta['ocr_status'], 'text' => $meta['ocr_text'] ?? null, 'metadata' => $meta];
        } catch (\Throwable $exception) {
            $file->setMeta('ocr_status', 'failed');
            $file->setMeta('ocr_error', mb_substr($exception->getMessage(), 0, 1000));
            Log::warning('Document text extraction failed', ['file_id' => $file->id, 'error' => $exception->getMessage()]);
            (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();

            return ['status' => 'failed', 'text' => null, 'metadata' => ['ocr_error' => $exception->getMessage()]];
        }
    }

    private function extractPdf(string $path): array
    {
        $meta = ['ocr_engine' => 'pdftotext'];
        $info = $this->runCommand(['pdfinfo', $path]);
        if ($info && preg_match('/Pages:\s+(\d+)/', $info, $match)) {
            $meta['page_count'] = $match[1];
        }

        $text = $this->runCommand(['pdftotext', $path, '-']);
        if ($text && trim($text) !== '') {
            $meta['ocr_text'] = trim($text);
            $meta['ocr_source'] = 'pdf_text_layer';
            return $meta;
        }

        if (!$this->commandExists('pdftoppm') || !$this->commandExists('tesseract')) {
            return ['ocr_engine' => 'unavailable', 'ocr_source' => 'pdf_no_text_layer'];
        }

        $tmpBase = sys_get_temp_dir().'/dms_pdf_'.uniqid();
        $this->runCommand(['pdftoppm', '-r', '200', '-l', '1', $path, $tmpBase]);
        $candidate = $tmpBase.'-1.ppm';
        if (!is_file($candidate)) {
            $candidate = $tmpBase.'-01.ppm';
        }

        if (!is_file($candidate)) {
            return ['ocr_engine' => 'tesseract', 'ocr_source' => 'pdf_rasterize_failed'];
        }

        try {
            $ocrText = $this->runTesseract($candidate);
            return $ocrText
                ? ['ocr_text' => $ocrText, 'ocr_engine' => 'tesseract', 'ocr_source' => 'scanned_pdf_first_page']
                : ['ocr_engine' => 'tesseract', 'ocr_source' => 'scanned_pdf_no_text'];
        } finally {
            @unlink($candidate);
        }
    }

    private function extractDocx(string $path): array
    {
        $archive = new ZipArchive();
        if ($archive->open($path) !== true) {
            return ['ocr_engine' => 'docx_xml', 'ocr_source' => 'docx_open_failed'];
        }

        try {
            $xml = $archive->getFromName('word/document.xml');
        } finally {
            $archive->close();
        }

        if (!$xml) {
            return ['ocr_engine' => 'docx_xml', 'ocr_source' => 'docx_empty'];
        }

        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($xml))));

        return ['ocr_text' => $text, 'ocr_engine' => 'docx_xml', 'ocr_source' => 'docx_document_xml'];
    }

    private function extractPlainText(string $path): array
    {
        $text = file_get_contents($path);

        return [
            'ocr_text' => trim((string) $text),
            'ocr_engine' => 'plain_text',
            'ocr_source' => 'plain_text_file',
        ];
    }

    private function extractImage(string $path): array
    {
        $meta = ['ocr_engine' => $this->commandExists('tesseract') ? 'tesseract' : 'unavailable'];
        $dimensions = $this->runCommand(['identify', '-format', '%wx%h', $path]);
        if ($dimensions) {
            $meta['image_dimensions'] = trim($dimensions);
        }

        if (!$this->commandExists('tesseract')) {
            $meta['ocr_source'] = 'image_ocr_unavailable';
            return $meta;
        }

        $text = $this->runTesseract($path);
        if ($text) {
            $meta['ocr_text'] = $text;
            $meta['ocr_source'] = 'image_ocr';
        }

        return $meta;
    }

    private function runTesseract(string $imagePath): ?string
    {
        $outBase = sys_get_temp_dir().'/dms_tess_'.uniqid();
        $this->runCommand(['tesseract', $imagePath, $outBase, '-l', 'eng']);
        $outFile = $outBase.'.txt';
        if (!is_file($outFile)) {
            return null;
        }

        $text = file_get_contents($outFile);
        @unlink($outFile);

        return trim((string) $text) !== '' ? trim((string) $text) : null;
    }

    private function runCommand(array $command): ?string
    {
        $binary = $this->findBinary($command[0]);
        if (!$binary) {
            return null;
        }

        $command[0] = $binary;
        $process = new Process($command);
        $process->setTimeout(120);
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : null;
    }

    private function commandExists(string $binary): bool
    {
        return $this->findBinary($binary) !== null;
    }

    // UI-REDESIGN START: local OCR tool discovery for XAMPP
    private function findBinary(string $binary): ?string
    {
        $name = preg_replace('/\.exe$/i', '', $binary) ?: $binary;
        $candidates = [
            base_path("tools/tesseract/{$name}.exe"),
            "C:\\Program Files\\Tesseract-OCR\\{$name}.exe",
            "C:\\Program Files (x86)\\Tesseract-OCR\\{$name}.exe",
        ];

        foreach (glob(base_path("tools/poppler/*/Library/bin/{$name}.exe")) ?: [] as $path) {
            $candidates[] = $path;
        }

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $path;
            }
        }

        return (new ExecutableFinder())->find($binary);
    }
    // UI-REDESIGN END

    private function sourceLabel(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'pdf',
            'docx' => 'docx',
            'txt', 'csv', 'log' => 'plain_text',
            'jpg', 'jpeg', 'png', 'gif', 'bmp', 'tif', 'tiff', 'webp' => 'image',
            default => 'unsupported',
        };
    }
    // UI-REDESIGN END
}
