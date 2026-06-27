<?php

namespace App\Services;

use ZipArchive;

/**
 * Cross-platform text extraction from uploaded documents.
 * Uses pure PHP where possible (DOCX, TXT) so Windows/XAMPP works without shell tools.
 */
class DocumentTextExtractor
{
    /**
     * @return array<string, mixed>  Metadata keys: ocr_text, word_count, ocr_engine, page_count, etc.
     */
    public function extract(string $path, string $ext, ?string $mime = null): array
    {
        $ext  = strtolower($ext);
        $mime = $mime ?? '';

        return match (true) {
            $ext === 'pdf' || str_contains($mime, 'pdf') => $this->extractPdf($path),
            in_array($ext, ['doc', 'docx']) || str_contains($mime, 'word') || str_contains($mime, 'wordprocessingml')
                => $this->extractWord($path, $ext),
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp']) || str_contains($mime, 'image/')
                => $this->extractImage($path),
            in_array($ext, ['txt', 'csv', 'log']) => $this->extractPlainText($path),
            default => [],
        };
    }

    private function extractPdf(string $path): array
    {
        $meta = [];

        if ($this->commandAvailable('pdftotext')) {
            $text = shell_exec('pdftotext ' . escapeshellarg($path) . ' - 2>nul');
            if (!$text) {
                $text = shell_exec('pdftotext ' . escapeshellarg($path) . ' - 2>/dev/null');
            }
            if ($text && strlen(trim($text)) > 0) {
                $meta['ocr_text']   = substr(trim($text), 0, 100000);
                $meta['word_count'] = str_word_count($text);
            }
        }

        if (empty($meta['ocr_text']) && $this->tesseractAvailable() && $this->commandAvailable('pdftoppm')) {
            $tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dms_pdf_' . uniqid();
            shell_exec('pdftoppm -r 200 -l 1 ' . escapeshellarg($path) . ' ' . escapeshellarg($tmpBase) . ' 2>nul');
            $candidate = $tmpBase . '-1.ppm';
            if (!file_exists($candidate)) {
                $candidate = $tmpBase . '-01.ppm';
            }
            if (file_exists($candidate)) {
                $ocrText = $this->runTesseract($candidate);
                @unlink($candidate);
                if ($ocrText) {
                    $meta['ocr_text']   = substr($ocrText, 0, 100000);
                    $meta['word_count'] = str_word_count($ocrText);
                    $meta['ocr_engine'] = 'tesseract_scanned_pdf';
                }
            }
        }

        if ($this->commandAvailable('pdfinfo')) {
            $info = shell_exec('pdfinfo ' . escapeshellarg($path) . ' 2>nul')
                ?: shell_exec('pdfinfo ' . escapeshellarg($path) . ' 2>/dev/null');
            if ($info && preg_match('/Pages:\s+(\d+)/', $info, $m)) {
                $meta['page_count'] = (int) $m[1];
            }
        }

        return $meta;
    }

    private function extractWord(string $path, string $ext): array
    {
        if ($ext === 'docx' || str_ends_with(strtolower($path), '.docx')) {
            return $this->extractDocx($path);
        }

        // Legacy .doc requires external tools — not available on most Windows dev setups.
        return [];
    }

    private function extractDocx(string $path): array
    {
        if (!class_exists(ZipArchive::class)) {
            return [];
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (!$xml) {
            return [];
        }

        $text = strip_tags(html_entity_decode($xml));
        $text = preg_replace('/\s+/', ' ', $text ?? '');
        $text = trim($text);

        if ($text === '') {
            return [];
        }

        return [
            'ocr_text'   => substr($text, 0, 100000),
            'word_count' => str_word_count($text),
            'ocr_engine' => 'docx_native',
        ];
    }

    private function extractImage(string $path): array
    {
        if (!$this->tesseractAvailable()) {
            return [];
        }

        $meta = [];

        if ($this->commandAvailable('identify')) {
            $identify = shell_exec('identify -format "%wx%h" ' . escapeshellarg($path) . ' 2>nul')
                ?: shell_exec('identify -format "%wx%h" ' . escapeshellarg($path) . ' 2>/dev/null');
            if ($identify) {
                $meta['image_dimensions'] = trim($identify);
            }
        }

        $ocrText = $this->runTesseract($path);
        if ($ocrText && strlen(trim($ocrText)) > 10) {
            $meta['ocr_text']   = substr(trim($ocrText), 0, 100000);
            $meta['word_count'] = str_word_count($ocrText);
            $meta['ocr_engine'] = 'tesseract';
        }

        return $meta;
    }

    private function extractPlainText(string $path): array
    {
        $text = @file_get_contents($path);
        if (!$text || strlen(trim($text)) === 0) {
            return [];
        }

        return [
            'ocr_text'   => substr($text, 0, 100000),
            'word_count' => str_word_count($text),
            'ocr_engine' => 'plain_text',
        ];
    }

    private function runTesseract(string $imagePath): ?string
    {
        $outBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dms_tess_' . uniqid();
        shell_exec('tesseract ' . escapeshellarg($imagePath) . ' ' . escapeshellarg($outBase) . ' -l eng 2>nul');
        $outFile = $outBase . '.txt';
        if (!file_exists($outFile)) {
            shell_exec('tesseract ' . escapeshellarg($imagePath) . ' ' . escapeshellarg($outBase) . ' -l eng 2>/dev/null');
        }
        if (file_exists($outFile)) {
            $text = file_get_contents($outFile);
            @unlink($outFile);
            return (strlen(trim($text ?? '')) > 0) ? $text : null;
        }

        return null;
    }

    private function tesseractAvailable(): bool
    {
        return $this->commandAvailable('tesseract');
    }

    private function commandAvailable(string $command): bool
    {
        static $cache = [];

        if (array_key_exists($command, $cache)) {
            return $cache[$command];
        }

        if (PHP_OS_FAMILY === 'Windows') {
            exec('where ' . escapeshellarg($command) . ' 2>nul', $out, $code);
            $cache[$command] = $code === 0 && !empty($out);
        } else {
            $cache[$command] = !empty(shell_exec('which ' . escapeshellarg($command) . ' 2>/dev/null'));
        }

        return $cache[$command];
    }
}
