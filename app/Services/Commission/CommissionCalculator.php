<?php

namespace App\Services\Commission;

use App\Models\CourierProvider;
use InvalidArgumentException;

class CommissionCalculator
{
    public function quote(CourierProvider $provider, int $basePaise): array
    {
        if ($basePaise < 0) {
            throw new InvalidArgumentException('Base rate must be nonnegative.');
        }
        $setting = $provider->commission;
        $margin = $setting?->type === 'percentage' ? intdiv($basePaise * (int) $setting->percentage_basis_points + 5000, 10000) : (int) ($setting?->fixed_paise ?? 0);

        return ['base_paise' => $basePaise, 'margin_paise' => $margin, 'total_paise' => $basePaise + $margin];
    }
}
