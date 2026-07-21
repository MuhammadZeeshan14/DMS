<?php

namespace App\Http\Controllers;

use App\Services\ReportAnalyticsService;
use App\Support\UserDataScope;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportAnalyticsService $reports) {}

    // UI-REDESIGN START: reports dashboard web actions
    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('view_files'), 403);

        $data = $this->reports->dashboard($request->user(), $request->query('from'), $request->query('to'));
        $sidebarFolders = UserDataScope::rootFolders($request->user())
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        return view('reports.index', compact('data', 'sidebarFolders'));
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->hasPermission('view_files'), 403);

        $csv = $this->reports->csv($request->user(), $request->query('from'), $request->query('to'));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="dms-document-report.csv"',
        ]);
    }
    // UI-REDESIGN END
}
