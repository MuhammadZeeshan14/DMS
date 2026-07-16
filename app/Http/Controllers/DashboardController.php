<?php
namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardStatsService;
use App\Support\UserContext;
use App\Support\UserDataScope;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(DashboardStatsService $statsService)
    {
        $employee = Auth::user();
        $context  = UserContext::from($employee);
        $payload  = $statsService->build($context);

        $sidebarFolders = UserDataScope::rootFolders($employee)
            ->select('id', 'name', 'color')
            ->limit($context->isAdmin ? 20 : 10)
            ->get();

        $breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
        ];

        return view('dashboard.index', array_merge($payload, [
            'context'        => $context,
            'isAdmin'        => $context->isAdmin,
            'sidebarFolders' => $sidebarFolders,
            'breadcrumbs'  => $breadcrumbs,
        ]));
    }
}
