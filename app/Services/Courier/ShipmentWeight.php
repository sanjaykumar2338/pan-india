<?php

namespace App\Services\Courier;

use Illuminate\Validation\ValidationException;

class ShipmentWeight
{
    public static function from(array $data): array
    {
        $unit = $data['weight_unit'] ?? 'gm';
        $value = (string) ($data['weight_grams'] ?? '');
        if (! in_array($unit, ['gm', 'kg'], true) || ! preg_match($unit === 'kg' ? '/^\d{1,2}(?:\.\d{1,3})?$/D' : '/^\d{1,5}$/D', $value)) {
            throw ValidationException::withMessages(['weight_grams' => 'Enter a positive weight in grams or kilograms (up to three decimal places).']);
        }
        $actual = $unit === 'kg' ? (int) round((float) $value * 1000) : (int) $value;
        foreach (['length_cm', 'width_cm', 'height_cm'] as $dimension) {
            if (! isset($data[$dimension]) || filter_var($data[$dimension], FILTER_VALIDATE_INT) === false || (int) $data[$dimension] < 1 || (int) $data[$dimension] > 200) {
                throw ValidationException::withMessages([$dimension => 'Enter a dimension from 1 to 200 cm.']);
            }
        }
        // Delhivery requires integer grams for cgm. Round fractional volumetric grams upward.
        $volumetric = intdiv((int) $data['length_cm'] * (int) $data['width_cm'] * (int) $data['height_cm'] + 4, 5);
        $chargeable = max($actual, $volumetric);
        if ($actual < 1 || $chargeable > 30000) {
            throw ValidationException::withMessages(['weight_grams' => 'Chargeable weight must be between 1 and 30,000 grams.']);
        }

        return ['actual_weight_grams' => $actual, 'volumetric_weight_grams' => $volumetric, 'chargeable_weight_grams' => $chargeable];
    }
}
