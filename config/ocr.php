<?php

return [

    /*
    |--------------------------------------------------------------------------
    | OCR / PDF binary paths (optional)
    |--------------------------------------------------------------------------
    |
| Leave empty to resolve via system PATH (`tesseract`, `pdftotext`, etc.).
| On each environment (local/staging/production), either put the tools on PATH
| or set OCR_*_PATH in that server's .env — never commit machine-specific paths.
    |
    */

    'binaries' => [
        'tesseract' => env('OCR_TESSERACT_PATH', ''),
        'pdftotext' => env('OCR_PDFTOTEXT_PATH', ''),
        'pdftoppm'  => env('OCR_PDFTOPPM_PATH', ''),
        'pdfinfo'   => env('OCR_PDFINFO_PATH', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tesseract language (ISO 639-2 / tessdata name, e.g. eng, urd)
    |--------------------------------------------------------------------------
    */

    'default_lang' => env('OCR_DEFAULT_LANG', 'eng'),

    /*
    |--------------------------------------------------------------------------
    | Status values stored in files_metadata.meta_key = ocr_status
    |--------------------------------------------------------------------------
    */

    'statuses' => [
        'pending'          => 'Pending',
        'processing'       => 'Processing',
        'done'             => 'Completed',
        'failed'           => 'Failed',
        'skipped_no_tools' => 'Skipped — OCR tools missing',
        'skipped_no_text'  => 'Skipped — no text found',
        'unsupported'      => 'Unsupported file type',
    ],

];
