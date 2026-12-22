<?php

namespace App\Services\Commission;

use Illuminate\Validation\ValidationException;

class AgentPrice
{
    public static function paise(?string $rupees): int
    {
        $rupees = $rupees === null || $rupees === '' ? '0' : $rupees;
        if (! preg_match('/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D', $rupees)) {
            throw ValidationException::withMessages(['agent_commission_rupees' => 'Enter a valid nonnegative amount with up to two decimal places.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $rupees, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
