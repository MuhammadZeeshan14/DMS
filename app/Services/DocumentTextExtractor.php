<?php

namespace App\Services;

use ZipArchive;

/**
 * Cross-platform text extraction from uploaded documents.
 * Uses pure PHP where possible (DOCX, TXT) so Windows/XAMPP works without shell tools.
 * Tesseract / Poppler are resolved via config paths, PATH, then common install folders.
 */
class DocumentTextExtractor
{
    /** @var array<string, string|null> */
    private array $binaryCache = [];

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

    public function isSupported(string $ext, ?string $mime = null): bool
    {
        $ext  = strtolower($ext);
        $mime = $mime ?? '';

        return $ext === 'pdf' || str_contains($mime, 'pdf')
            || in_array($ext, ['doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp', 'txt', 'csv', 'log'], true)
            || str_contains($mime, 'word')
            || str_contains($mime, 'wordprocessingml')
            || str_contains($mime, 'image/')
            || str_contains($mime, 'text/');
    }

    public function requiresExternalTools(string $ext, ?string $mime = null): bool
    {
        $ext  = strtolower($ext);
        $mime = $mime ?? '';

        if (in_array($ext, ['txt', 'csv', 'log', 'docx'], true) || str_contains($mime, 'wordprocessingml')) {
            return false;
        }

        return $ext === 'pdf'
            || str_contains($mime, 'pdf')
            || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'], true)
            || str_contains($mime, 'image/');
    }

    /** Public resolver for health checks (quoted path or command name). */
    public function resolveBinaryPath(string $command): ?string
    {
        return $this->resolveBinary($command);
    }

    private function extractPdf(string $path): array
    {
        $meta = [];

        $pdftotext = $this->resolveBinary('pdftotext');
        if ($pdftotext) {
            $text = $this->shell($pdftotext . ' ' . escapeshellarg($path) . ' -');
            if ($text && strlen(trim($text)) > 0) {
                $meta['ocr_text']   = substr(trim($text), 0, 100000);
                $meta['word_count'] = str_word_count($text);
                $meta['ocr_engine'] = 'pdftotext';
            }
        }

        $tesseract = $this->resolveBinary('tesseract');
        $pdftoppm  = $this->resolveBinary('pdftoppm');
        if (empty($meta['ocr_text']) && $tesseract && $pdftoppm) {
            $tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dms_pdf_' . uniqid();
            $this->shell($pdftoppm . ' -r 200 -l 1 ' . escapeshellarg($path) . ' ' . escapeshellarg($tmpBase));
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

        $pdfinfo = $this->resolveBinary('pdfinfo');
        if ($pdfinfo) {
            $info = $this->shell($pdfinfo . ' ' . escapeshellarg($path));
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
        if (!$this->resolveBinary('tesseract')) {
            return [];
        }

        $meta = [];
        $ocrText = $this->runTesseract($path);
        // Require a few characters so blank/failed OCR does not skip indexing forever.
        if ($ocrText && strlen(trim($ocrText)) > 3) {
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
        $tesseract = $this->resolveBinary('tesseract');
        if (!$tesseract) {
            return null;
        }

        $lang = preg_replace('/[^a-z0-9_+-]/i', '', (string) config('ocr.default_lang', 'eng')) ?: 'eng';
        $outBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dms_tess_' . uniqid();
        $this->shell($tesseract . ' ' . escapeshellarg($imagePath) . ' ' . escapeshellarg($outBase) . ' -l ' . escapeshellarg($lang));
        $outFile = $outBase . '.txt';

        if (file_exists($outFile)) {
            $text = file_get_contents($outFile);
            @unlink($outFile);
            return (strlen(trim($text ?? '')) > 0) ? $text : null;
        }

        return null;
    }

    /**
     * Resolve an external binary: .env absolute path → system PATH only.
     * Do not hard-code machine-specific folders (production paths differ).
     */
    private function resolveBinary(string $command): ?string
    {
        if (array_key_exists($command, $this->binaryCache)) {
            return $this->binaryCache[$command];
        }

        $configured = trim((string) config("ocr.binaries.{$command}", ''));
        if ($configured !== '' && is_file($configured)) {
            return $this->binaryCache[$command] = $this->quoteBinary($configured);
        }

        if ($this->commandOnPath($command)) {
            return $this->binaryCache[$command] = $command;
        }

        return $this->binaryCache[$command] = null;
    }

    private function commandOnPath(string $command): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            exec('where ' . escapeshellarg($command) . ' 2>nul', $out, $code);
            return $code === 0 && !empty($out);
        }

        return !empty(shell_exec('which ' . escapeshellarg($command) . ' 2>/dev/null'));
    }

    private function quoteBinary(string $path): string
    {
        // Quote paths with spaces for safe shell_exec usage.
        if (str_contains($path, ' ') && !str_starts_with($path, '"')) {
            return '"' . $path . '"';
        }

        return $path;
    }

    private function shell(string $cmd): ?string
    {
        $null = PHP_OS_FAMILY === 'Windows' ? '2>nul' : '2>/dev/null';
        $out  = shell_exec($cmd . ' ' . $null);

        return is_string($out) ? $out : null;
    }
}
