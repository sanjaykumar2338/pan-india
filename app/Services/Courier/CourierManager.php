<?php

namespace App\Services\Courier;

use App\Models\CourierProvider;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CourierManager
{
    public function __construct(private readonly DelhiveryProvider $delhivery) {}

    public function provider(string $code): CourierProviderInterface
    {
        return match ($code) {
            'delhivery' => $this->delhivery,default => throw new InvalidArgumentException('Unknown courier provider.')
        };
    }

    public function active(string $code): CourierProvider
    {
        $provider = CourierProvider::where('code', $code)->first();
        if (! $provider || ! $provider->enabled || ! $provider->api_token) {
            throw ValidationException::withMessages(['courier' => 'Courier integration is not configured or enabled.']);
        }

        return $provider;
    }
}
