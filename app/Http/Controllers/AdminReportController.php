<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Models\User;
use App\Services\PixelforgeClient;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    protected PixelforgeClient $client;

    public function __construct(PixelforgeClient $client)
    {
        $this->client = $client;
    }

    public function index(Request $request): Response
    {
        $startDate = $request->query('start_date', Carbon::now()->subDays(14)->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->toDateString());

        // 1. Daily Aggregation from local database
        $dailyRecords = Generation::query()
            ->selectRaw("DATE(created_at) as date, 
                         COUNT(*) as total_generations,
                         SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) as successful_generations,
                         SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_generations,
                         COALESCE(SUM(actual_cost_provider), 0) as provider_cost,
                         COALESCE(SUM(actual_cost_user), 0) as user_spend,
                         COALESCE(SUM(actual_cost_user - actual_cost_provider), 0) as profit")
            ->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderByDesc('date')
            ->get();

        // 2. Per-User Breakdown
        $userBreakdown = User::query()
            ->withCount(['generations' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate]);
            }])
            ->withSum(['generations as total_provider_cost' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate]);
            }], 'actual_cost_provider')
            ->withSum(['generations as total_user_spend' => function ($q) use ($startDate, $endDate) {
                $q->whereBetween(DB::raw('DATE(created_at)'), [$startDate, $endDate]);
            }], 'actual_cost_user')
            ->get()
            ->map(function ($u) {
                $spend = (float) ($u->total_user_spend ?: 0);
                $cost = (float) ($u->total_provider_cost ?: 0);
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'generations_count' => $u->generations_count,
                    'provider_cost' => round($cost, 6),
                    'user_spend' => round($spend, 6),
                    'profit' => round($spend - $cost, 6),
                    'current_balance' => (float) $u->credit_balance,
                ];
            });

        // 3. Fetch Official Pixelforge Usage for Reconciliation
        $pixelforgeUsage = null;
        try {
            $pixelforgeUsage = $this->client->getUsage($startDate, $endDate);
        } catch (Exception $e) {
            // If offline or test sandbox, provide graceful empty data
            $pixelforgeUsage = ['data' => [], 'error' => $e->getMessage()];
        }

        return Inertia::render('Admin/Report', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dailyRecords' => $dailyRecords,
            'userBreakdown' => $userBreakdown,
            'pixelforgeUsage' => $pixelforgeUsage,
            'summary' => [
                'total_generations' => $dailyRecords->sum('total_generations'),
                'total_provider_cost' => round($dailyRecords->sum('provider_cost'), 6),
                'total_user_spend' => round($dailyRecords->sum('user_spend'), 6),
                'total_profit' => round($dailyRecords->sum('profit'), 6),
            ],
        ]);
    }
}
