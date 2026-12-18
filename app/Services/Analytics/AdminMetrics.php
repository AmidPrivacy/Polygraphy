<?php

namespace App\Services\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Admin dashboard metrics for one period. Every query is a single aggregate
 * over a created_at range, so MySQL can use the created_at indexes.
 * Approved template copies (template_source_id set) are not customer designs
 * and are left out.
 */
final class AdminMetrics
{
    public function __construct(
        private readonly CarbonImmutable $from,
        private readonly CarbonImmutable $to,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'period' => ['from' => $this->from->toIso8601String(), 'to' => $this->to->toIso8601String()],
            'funnel' => $this->funnel(),
            'ai' => $this->ai(),
            'payments' => $this->payments(),
            'templates' => $this->templates(),
        ];
    }

    /**
     * Designs created in the period, then orders placed in the period and how far they got.
     *
     * @return array<string, int|float|null>
     */
    public function funnel(): array
    {
        $designs = DB::table('designs')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->whereNull('template_source_id')
            ->count();

        $orders = DB::table('orders')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw('COUNT(*) AS placed')
            ->selectRaw("SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid")
            ->selectRaw("SUM(CASE WHEN status = 'shipped' THEN 1 ELSE 0 END) AS shipped")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled")
            ->first();

        $placed = (int) $orders->placed;
        $paid = (int) $orders->paid;
        $shipped = (int) $orders->shipped;

        return [
            'designs_created' => $designs,
            'orders_placed' => $placed,
            'orders_paid' => $paid,
            'orders_shipped' => $shipped,
            'orders_cancelled' => (int) $orders->cancelled,
            'design_to_order_rate' => self::rate($placed, $designs),
            'order_to_paid_rate' => self::rate($paid, $placed),
            'paid_to_shipped_rate' => self::rate($shipped, $paid),
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    public function ai(): array
    {
        $row = DB::table('ai_generation_logs')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw('COUNT(*) AS generations')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) AS input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) AS output_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) AS cost_usd')
            ->selectRaw('AVG(latency_ms) AS avg_latency_ms')
            ->selectRaw('SUM(CASE WHEN used_fallback THEN 1 ELSE 0 END) AS fallbacks')
            ->first();

        $generations = (int) $row->generations;

        return [
            'generations' => $generations,
            'input_tokens' => (int) $row->input_tokens,
            'output_tokens' => (int) $row->output_tokens,
            'estimated_cost_usd' => round((float) $row->cost_usd, 4),
            'avg_cost_usd' => $generations > 0 ? round((float) $row->cost_usd / $generations, 6) : null,
            'avg_latency_ms' => $row->avg_latency_ms !== null ? (int) round((float) $row->avg_latency_ms) : null,
            'fallbacks' => (int) $row->fallbacks,
            'fallback_rate' => self::rate((int) $row->fallbacks, $generations),
        ];
    }

    /**
     * Orders by manual payment method, and how long payment verification took
     * (order created_at to paid_at) for orders that are paid.
     *
     * @return array<string, mixed>
     */
    public function payments(): array
    {
        $rows = DB::table('orders')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->groupBy('payment_method')
            ->select('payment_method')
            ->selectRaw('COUNT(*) AS orders')
            ->selectRaw("SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid")
            ->selectRaw("COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_price_azn ELSE 0 END), 0) AS paid_azn")
            ->selectRaw('AVG(CASE WHEN paid_at IS NOT NULL THEN '.$this->verificationSeconds().' END) AS avg_seconds')
            ->get()
            ->keyBy('payment_method');

        $methods = [];
        foreach (['card_to_card', 'terminal', 'cash'] as $method) {
            $row = $rows->get($method);
            $methods[$method] = [
                'orders' => (int) ($row->orders ?? 0),
                'paid' => (int) ($row->paid ?? 0),
                'paid_azn' => number_format((float) ($row->paid_azn ?? 0), 2, '.', ''),
                'avg_verification_hours' => self::hours($row->avg_seconds ?? null),
            ];
        }

        $overall = DB::table('orders')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->whereNotNull('paid_at')
            ->selectRaw('AVG('.$this->verificationSeconds().') AS avg_seconds')
            ->value('avg_seconds');

        return [
            'by_method' => $methods,
            'avg_verification_hours' => self::hours($overall),
        ];
    }

    /**
     * Opt-in: share of designs ordered in the period whose owner agreed to share them.
     * Approval: share of all shared customer designs that an admin approved.
     *
     * @return array<string, int|float|null>
     */
    public function templates(): array
    {
        $optIn = DB::table('designs')
            ->whereIn('id', DB::table('orders')
                ->whereBetween('created_at', [$this->from, $this->to])
                ->select('design_id'))
            ->whereNull('template_source_id')
            ->selectRaw('COUNT(*) AS ordered')
            ->selectRaw('SUM(CASE WHEN share_as_template THEN 1 ELSE 0 END) AS shared')
            ->first();

        // Uses the (share_as_template, template_approved) index.
        $review = DB::table('designs')
            ->where('share_as_template', true)
            ->whereNull('template_source_id')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->selectRaw('COUNT(*) AS shared')
            ->selectRaw('SUM(CASE WHEN template_approved THEN 1 ELSE 0 END) AS approved')
            ->first();

        return [
            'ordered_designs' => (int) $optIn->ordered,
            'opted_in' => (int) $optIn->shared,
            'opt_in_rate' => self::rate((int) $optIn->shared, (int) $optIn->ordered),
            'shared_designs' => (int) $review->shared,
            'approved' => (int) $review->approved,
            'approval_rate' => self::rate((int) $review->approved, (int) $review->shared),
        ];
    }

    /**
     * Seconds from order creation to payment. SQLite is only used by the tests.
     *
     * @return literal-string
     */
    private function verificationSeconds(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? '((julianday(paid_at) - julianday(created_at)) * 86400)'
            : 'TIMESTAMPDIFF(SECOND, created_at, paid_at)';
    }

    private static function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole, 4) : null;
    }

    private static function hours(mixed $seconds): ?float
    {
        return $seconds !== null ? round((float) $seconds / 3600, 2) : null;
    }
}
