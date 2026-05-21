<?php
namespace App\Jobs;

use App\Jobs\AutoIndexJob;
use App\Models\File;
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

    public function handle(): void
    {
        try {
            $path = Storage::disk(config('filesystems.default'))->path($this->file->file_path);
            $mime = $this->file->file_type ?? '';
            $ext  = strtolower(pathinfo($this->file->file_path, PATHINFO_EXTENSION));
            $meta = [];

            if (str_contains($mime, 'pdf') || $ext === 'pdf') {
                $meta = $this->extractPdf($path);
            } elseif (
                str_contains($mime, 'word') ||
                str_contains($mime, 'officedocument.wordprocessingml') ||
                in_array($ext, ['doc', 'docx'])
            ) {
                $meta = $this->extractDocx($path);
            } elseif (
                str_contains($mime, 'image/') ||
                in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'])
            ) {
                $meta = $this->extractImageOcr($path);
            } elseif (in_array($ext, ['txt', 'csv', 'log'])) {
                $meta = $this->extractPlainText($path);
            }

            if (!empty($meta)) {
                $this->file->setMetaBatch($meta);
            }

            Log::info("Metadata extracted for file {$this->file->id} (ext: {$ext})");

            try {
                (new AutoIndexJob($this->file->fresh(['metadata', 'customFieldValues'])))->handle();
            } catch (\Throwable $indexEx) {
                Log::warning("AutoIndexJob after metadata failed for file {$this->file->id}: " . $indexEx->getMessage());
            }
        } catch (\Throwable $e) {
            Log::error("MetadataExtractorJob failed for file {$this->file->id}: " . $e->getMessage());
        }
    }

    private function extractPdf(string $path): array
    {
        $meta    = [];
        $escaped = escapeshellarg($path);

        $info = shell_exec("pdfinfo {$escaped} 2>/dev/null");
        if ($info && preg_match('/Pages:\s+(\d+)/', $info, $m)) {
            $meta['page_count'] = (int) $m[1];
        }

        $text = shell_exec("pdftotext {$escaped} - 2>/dev/null");
        if ($text && strlen(trim($text)) > 0) {
            $meta['ocr_text']   = substr(trim($text), 0, 100000);
            $meta['word_count'] = str_word_count($text);
        } elseif ($this->tesseractAvailable()) {
            // Scanned PDF: rasterise page 1 then OCR
            $tmpBase = sys_get_temp_dir() . '/dms_pdf_' . uniqid();
            shell_exec("pdftoppm -r 200 -l 1 {$escaped} " . escapeshellarg($tmpBase) . " 2>/dev/null");
            $candidate = $tmpBase . '-1.ppm';
            if (!file_exists($candidate)) $candidate = $tmpBase . '-01.ppm';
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

        return $meta;
    }

    private function extractDocx(string $path): array
    {
        $meta = [];
        $xml  = shell_exec("unzip -p " . escapeshellarg($path) . " word/document.xml 2>/dev/null");
        if ($xml) {
            $text = strip_tags(html_entity_decode($xml));
            $text = preg_replace('/\s+/', ' ', $text);
            if (strlen(trim($text)) > 0) {
                $meta['ocr_text']   = substr(trim($text), 0, 100000);
                $meta['word_count'] = str_word_count($text);
            }
        }
        return $meta;
    }

    private function extractImageOcr(string $path): array
    {
        $meta = [];

        if (!$this->tesseractAvailable()) {
            Log::info("Tesseract not installed — skipping image OCR for file {$this->file->id}. Install: apt-get install tesseract-ocr");
            return $meta;
        }

        $identify = shell_exec("identify -format '%wx%h' " . escapeshellarg($path) . " 2>/dev/null");
        if ($identify) {
            $meta['image_dimensions'] = trim($identify);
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
        $meta = [];
        $text = @file_get_contents($path);
        if ($text && strlen(trim($text)) > 0) {
            $meta['ocr_text']   = substr($text, 0, 100000);
            $meta['word_count'] = str_word_count($text);
        }
        return $meta;
    }

    private function runTesseract(string $imagePath): ?string
    {
        $outBase = sys_get_temp_dir() . '/dms_tess_' . uniqid();
        shell_exec("tesseract " . escapeshellarg($imagePath) . " " . escapeshellarg($outBase) . " -l eng 2>/dev/null");
        $outFile = $outBase . '.txt';
        if (file_exists($outFile)) {
            $text = file_get_contents($outFile);
            @unlink($outFile);
            return (strlen(trim($text)) > 0) ? $text : null;
        }
        return null;
    }

    private function tesseractAvailable(): bool
    {
        static $available = null;
        if ($available === null) {
            $available = !empty(shell_exec('which tesseract 2>/dev/null'));
        }
        return $available;
    }
}
