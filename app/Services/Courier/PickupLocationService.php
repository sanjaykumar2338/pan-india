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
        $profile = $agent->profile;
        $location = CourierPickupLocation::firstOrCreate(['user_id' => $agent->id, 'courier_provider_id' => $provider->id], [
            'status' => 'not_registered', 'name' => $profile?->shop_name, 'contact_person' => $agent->name, 'phone' => $agent->mobile, 'email' => $agent->email,
            'address' => $profile?->shop_address, 'city' => $profile?->city, 'state' => $profile?->state, 'pincode' => $profile?->pincode,
        ]);

        if ($location->status !== 'registered' && ! $location->name && $profile) {
            $location->update(['name' => $profile->shop_name, 'contact_person' => $agent->name, 'phone' => $agent->mobile, 'email' => $agent->email, 'address' => $profile->shop_address, 'city' => $profile->city, 'state' => $profile->state, 'pincode' => $profile->pincode]);
        }

        return $location->fresh();
    }

    public function register(CourierPickupLocation $location): CourierPickupLocation
    {
        $provider = $this->manager->active('delhivery');
        if ($location->courier_provider_id !== $provider->id || ($location->user && ! $location->user->isActiveAgent())) {
            throw ValidationException::withMessages(['pickup' => 'A valid Delhivery pickup location is required.']);
        }
        if ($location->user && (! $location->name || ! $location->pincode)) {
            $agent = $location->user;
            $profile = $agent->profile;
            $location->update(['name' => $location->name ?: $profile?->shop_name, 'contact_person' => $location->contact_person ?: $agent->name, 'phone' => $location->phone ?: $agent->mobile, 'email' => $location->email ?: $agent->email, 'address' => $location->address ?: $profile?->shop_address, 'city' => $location->city ?: $profile?->city, 'state' => $location->state ?: $profile?->state, 'pincode' => $location->pincode ?: $profile?->pincode]);
            $location->refresh();
        }
        foreach (['name', 'phone', 'address', 'city', 'state', 'pincode'] as $field) {
            if (! $location->{$field}) {
                throw ValidationException::withMessages(['pickup' => 'Complete all pickup details before registration.']);
            }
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
            $result = $this->manager->provider('delhivery')->registerPickup($provider, $location);
        } catch (\Throwable $e) {
            Log::warning('Delhivery warehouse adapter failed', ['location_id' => $location->id]);
            $result = ['status' => 'uncertain'];
        }
        $location->update(['status' => $result['status'] === 'success' ? 'registered' : ($result['status'] === 'failure' ? 'failed' : 'needs_reconciliation'), 'external_id' => $result['status'] === 'success' ? $result['external_id'] : null, 'registered_at' => $result['status'] === 'success' ? now() : null, 'last_error' => $result['status'] === 'success' ? null : ($result['error'] ?? 'Verify registration with Delhivery before retrying.')]);

        return $location->fresh();
    }
}
