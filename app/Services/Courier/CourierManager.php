<?php

namespace App\Services\Courier;

use InvalidArgumentException;

class CourierManager
{
    public function __construct(private readonly DelhiveryProvider $delhivery) {}

    public function provider(string $code): CourierProviderInterface
    {
        return match ($code) {
            'delhivery' => $this->delhivery, default => throw new InvalidArgumentException('Unknown courier provider.')
        };
    }
}
