<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dashboard\IndexDashboardRequest;
use App\Services\DashboardService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboardService) {}

    public function index(IndexDashboardRequest $request): View
    {
        $counts = $this->dashboardService->counts();
        $totals = $request->user()->can('view-payment-totals')
            ? $this->dashboardService->paymentTotals($request->validated('from'), $request->validated('to'))
            : null;

        return view('dashboard', compact('counts', 'totals'));
    }
}
