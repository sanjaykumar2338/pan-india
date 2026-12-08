<?php

namespace App\Services\Courier;

use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PickupLocationService
{
    public function __construct(private CourierManager $manager) {}

    public function ensure(User $agent, CourierProvider $provider): CourierPickupLocation
    {
        return CourierPickupLocation::firstOrCreate(['user_id' => $agent->id, 'courier_provider_id' => $provider->id], ['status' => 'not_registered']);
    }

    public function register(CourierPickupLocation $location): CourierPickupLocation
    {
        $provider = $this->manager->active('delhivery');
        if ($location->courier_provider_id !== $provider->id || ! $location->user->isActiveAgent()) {
            throw ValidationException::withMessages(['pickup' => 'An active agent and Delhivery provider are required.']);
        }
        if (! $this->manager->provider('delhivery')->supportsLiveBooking()) {
            throw ValidationException::withMessages(['pickup' => 'Courier mutations are disabled pending approval.']);
        }
        $location = DB::transaction(function () use ($location) {
            $locked = CourierPickupLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['not_registered', 'failed'], true)) {
                throw ValidationException::withMessages(['pickup' => 'Registration is already complete or needs reconciliation.']);
            }
            $locked->update(['status' => 'registering', 'last_error' => null]);

            return $locked;
        });
        $name = 'PI-'.$location->user_id;
        try {
            $result = $this->manager->provider('delhivery')->registerPickup($provider, $location->user, $name);
        } catch (\Throwable $e) {
            Log::warning('Delhivery warehouse adapter failed', ['location_id' => $location->id]);
            $result = ['status' => 'uncertain'];
        }
        $location->update(['status' => $result['status'] === 'success' ? 'registered' : ($result['status'] === 'failure' ? 'failed' : 'needs_reconciliation'), 'external_id' => $result['status'] === 'success' ? $result['external_id'] : null, 'registered_at' => $result['status'] === 'success' ? now() : null, 'last_error' => $result['status'] === 'success' ? null : 'Verify registration with Delhivery before retrying.']);

        return $location->fresh();
    }
}
