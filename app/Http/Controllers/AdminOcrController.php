<?php

namespace App\Http\Controllers;

use App\Services\OCR\OcrService;

class AdminOcrController extends Controller
{
    public function index(OcrService $ocr)
    {
        $health = $ocr->health();

        return view('admin.ocr', compact('health'));
    }
}
