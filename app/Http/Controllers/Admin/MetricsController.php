<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Analytics\AdminMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MetricsController extends Controller
{
    private const TZ = 'Asia/Baku';

    /**
     * GET /admin/metrics?from=2026-11-01&to=2026-11-30 (default: last 30 days, Asia/Baku days).
     * JSON for API clients, the admin page otherwise.
     */
    public function __invoke(Request $request): JsonResponse|Response
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($validated['to'])
            ? CarbonImmutable::parse($validated['to'], self::TZ)->endOfDay()
            : CarbonImmutable::now(self::TZ)->endOfDay();
        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'], self::TZ)->startOfDay()
            : $to->subDays(29)->startOfDay();
        $appTz = config('app.timezone');

        $metrics = (new AdminMetrics($from->setTimezone($appTz), $to->setTimezone($appTz)))->summary();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($metrics);
        }

        return Inertia::render('admin/metrics', [
            'metrics' => $metrics,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }
}
