<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Services\OCR\OcrService;

class OcrController extends Controller
{
    public function reprocess(File $file, OcrService $ocr)
    {
        $this->authorize('update', $file);

        $result = $ocr->reprocess($file);
        $file->refresh()->load('metadata');

        $labels = config('ocr.statuses', []);
        $label  = $labels[$result['status']] ?? $result['status'];
        $ok     = in_array($result['status'], ['done', 'skipped_no_text'], true);

        $message = match ($result['status']) {
            'done' => 'OCR completed. Extracted text was updated and re-indexed.',
            'skipped_no_text' => 'OCR finished but no extractable text was found.',
            'skipped_no_tools' => 'OCR tools are missing on the server. Check Admin → OCR Engine.',
            'unsupported' => 'This file type is not supported for OCR.',
            'failed' => 'OCR failed: ' . ($file->getMeta('ocr_error') ?: 'unknown error'),
            default => "OCR status: {$label}",
        };

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'success' => $ok,
                'status'  => $result['status'],
                'message' => $message,
                'ocr_text_preview' => $ok
                    ? mb_substr((string) $file->getMeta('ocr_text'), 0, 500)
                    : null,
            ], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }
}
