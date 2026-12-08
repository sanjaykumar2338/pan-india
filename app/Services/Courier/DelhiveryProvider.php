<?php

namespace App\Services\Courier;

class DelhiveryProvider implements CourierProviderInterface
{
    public function code(): string
    {
        return 'delhivery';
    }

    public function supportsLiveBooking(): bool
    {
        return false;
    }
}
