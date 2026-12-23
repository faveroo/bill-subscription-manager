<?php

namespace App\Http\Controllers;

use App\Services\DashboardLoaderService;

class MainController extends Controller
{
    public function dashboard(DashboardLoaderService $loader)
    {
        $dashboardData = $loader->load();

        return inertia('main/Dashboard', $dashboardData);
    }
}
