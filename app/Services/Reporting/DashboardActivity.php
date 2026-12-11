<?php

namespace App\Services\Reporting;

use App\Models\PaymentTransaction;
use App\Models\Shipment;
use Carbon\CarbonImmutable;

class DashboardActivity
{
    /** Daily shipment creations and completed wallet recharges for the last fortnight. */
    public function series(?int $agentId = null): array
    {
        $end = CarbonImmutable::today();
        $start = $end->subDays(13);
        $window = [$start, $end->endOfDay()];
        $shipments = Shipment::query()->when($agentId, fn ($query) => $query->where('user_id', $agentId))
            ->whereBetween('created_at', $window)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')->pluck('total', 'day');
        $recharges = PaymentTransaction::where('status', 'completed')
            ->when($agentId, fn ($query) => $query->where('user_id', $agentId))
            ->whereBetween('updated_at', $window)
            ->selectRaw('DATE(updated_at) as day, SUM(amount_paise) as total')
            ->groupBy('day')->pluck('total', 'day');

        $series = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $date = $day->toDateString();
            $series[] = [
                'date' => $day->format('d M'),
                'shipments' => (int) ($shipments[$date] ?? 0),
                'recharges' => (int) ($recharges[$date] ?? 0),
            ];
        }

        return $series;
    }
}
