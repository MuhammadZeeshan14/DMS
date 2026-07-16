<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportsAnalyticsService;
use App\Support\UserContext;
use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function index(Request $request, ReportsAnalyticsService $reports)
    {
        $employee = Auth::user();
        $context  = UserContext::from($employee);

        $range  = $reports->resolveDateRange($request->query('from'), $request->query('to'));
        $report = $reports->build($context, $range['from'], $range['to']);

        $sidebarFolders = UserDataScope::rootFolders($employee)
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        $from = $range['from']->toDateString();
        $to   = $range['to']->toDateString();

        return view('reports.index', compact('report', 'context', 'sidebarFolders', 'from', 'to'));
    }

    public function export(Request $request, ReportsAnalyticsService $reports): StreamedResponse
    {
        $employee = Auth::user();
        $context  = UserContext::from($employee);
        $range    = $reports->resolveDateRange($request->query('from'), $request->query('to'));

        $filename = sprintf(
            'dms-report-%s-to-%s.csv',
            $range['from']->toDateString(),
            $range['to']->toDateString()
        );

        return response()->streamDownload(function () use ($reports, $context, $range) {
            $out = fopen('php://output', 'w');
            $reports->writeCsv($out, $context, $range['from'], $range['to']);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
