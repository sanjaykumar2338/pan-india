<?php

namespace App\Jobs;

use App\Models\CourierPickupLocation;
use App\Services\Courier\PickupLocationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RegisterDelhiveryWarehouse implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(public int $locationId) {}

    public function handle(PickupLocationService $locations): void
    {
        $location = CourierPickupLocation::find($this->locationId);
        if ($location?->status === 'queued') {
            $locations->register($location);
        }
    }
}
