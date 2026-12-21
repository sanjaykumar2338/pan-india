<?php

namespace App\Jobs;

use App\Services\Courier\PickupLocationChangeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class UpdateDelhiveryWarehouse implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 30;

    public function __construct(public int $changeId) {}

    public function handle(PickupLocationChangeService $changes): void
    {
        $changes->synchronize($this->changeId);
    }
}
