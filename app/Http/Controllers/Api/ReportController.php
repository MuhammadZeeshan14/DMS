<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportAnalyticsService $reports) {}

    // UI-REDESIGN START: reports dashboard API
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('view_files'), 403);

        return response()->json([
            'data' => $this->reports->dashboard($request->user(), $request->query('from'), $request->query('to')),
        ]);
    }
    // UI-REDESIGN END
}
