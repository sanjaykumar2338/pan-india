<?php

namespace App\Services\Courier;

interface CourierProviderInterface
{
    public function code(): string;

    public function supportsLiveBooking(): bool;
}
