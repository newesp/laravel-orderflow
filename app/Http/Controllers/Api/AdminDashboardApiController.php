<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class AdminDashboardApiController extends Controller
{
    public function index(DashboardService $dashboardService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $dashboardService->getMetrics(),
        ]);
    }
}
