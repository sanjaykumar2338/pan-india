<?php

namespace App\Services\Courier;

use App\Jobs\RegisterDelhiveryWarehouse;
use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PickupLocationService
{
    public function __construct(private CourierManager $manager) {}

    public function delhivery(): CourierProvider
    {
        return CourierProvider::firstOrCreate(['code' => 'delhivery'], ['name' => 'Delhivery One', 'enabled' => false, 'environment' => 'sandbox']);
    }

    public function authorized(User $user, CourierProvider $provider): Builder
    {
        $query = CourierPickupLocation::where('courier_provider_id', $provider->id);
        if (! $user->hasPermission('calculator.view')) {
            $query->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'));
        }

        return $query->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])
            ->orderByRaw("CASE WHEN status = 'registered' AND external_id IS NOT NULL AND external_id <> '' THEN 0 ELSE 1 END")
            ->orderBy('id');
    }

    public function select(User $user, CourierProvider $provider, ?int $id = null, bool $registeredOnly = false): ?CourierPickupLocation
    {
        $query = $this->authorized($user, $provider);
        if ($id !== null) {
            $location = $query->whereKey($id)->first();
            if (! $location) {
                throw ValidationException::withMessages(['pickup_location_id' => 'Select an authorized pickup location.']);
            }
            return $location;
        }
        if ($registeredOnly) {
            $query->where('status', 'registered')->whereNotNull('external_id')->where('external_id', '!=', '');
        }
        return $query->first();
    }

    public function ensure(User $agent, CourierProvider $provider): CourierPickupLocation
    {
        // Serialize signup/backfill/approval against the owner, even with multiple locations.
        return DB::transaction(function () use ($agent, $provider) {
            User::whereKey($agent->id)->lockForUpdate()->firstOrFail();
            $profile = $agent->profile;
            $details = ['name' => $profile?->shop_name, 'contact_person' => $agent->name, 'phone' => $agent->mobile, 'email' => $agent->email,
                'address' => $profile?->shop_address, 'city' => $profile?->city, 'state' => $profile?->state, 'pincode' => $profile?->pincode];
            $location = $this->authorized($agent, $provider)->where('user_id', $agent->id)->first();
            if (! $location) {
                return CourierPickupLocation::create($details + ['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'status' => 'not_registered']);
            }
            // Repair legacy empty local fields without replacing registered identifiers/details.
            foreach ($details as $field => $value) {
                if (! $location->{$field} && $value) {
                    $location->{$field} = $value;
                }
            }
            $location->save();
            return $location;
        });
    }

    public function queue(CourierPickupLocation $location): void
    {
        DB::transaction(function () use ($location) {
            $locked = CourierPickupLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
            if ($locked->user_id && ! $locked->user?->isActiveAgent()) {
                throw ValidationException::withMessages(['pickup' => 'KYC approval is required before warehouse registration.']);
            }
            if (! in_array($locked->status, ['not_registered', 'failed'], true)) {
                return;
            }
            $locked->update(['status' => 'queued', 'last_error' => null]);
            // Database job and state commit together; no network call in the approval request.
            RegisterDelhiveryWarehouse::dispatch($locked->id)->onConnection('database')->beforeCommit();
        });
    }

    public function register(CourierPickupLocation $location): CourierPickupLocation
    {
        $claimed = DB::transaction(function () use ($location) {
            $locked = CourierPickupLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['not_registered', 'failed', 'queued'], true)) {
                return null;
            }
            try {
                $provider = $this->manager->active('delhivery');
                if ($locked->courier_provider_id !== $provider->id || ($locked->user_id && ! $locked->user?->isActiveAgent())) {
                    throw ValidationException::withMessages(['pickup' => 'KYC approval is required before warehouse registration.']);
                }
                if ($agent = $locked->user) {
                    $profile = $agent->profile;
                    foreach (['name' => $profile?->shop_name, 'contact_person' => $agent->name, 'phone' => $agent->mobile, 'email' => $agent->email,
                        'address' => $profile?->shop_address, 'city' => $profile?->city, 'state' => $profile?->state, 'pincode' => $profile?->pincode] as $field => $value) {
                        if (! $locked->{$field} && $value) {
                            $locked->{$field} = $value;
                        }
                    }
                }
                Validator::make($locked->toArray(), ['name' => 'required|string|max:100', 'contact_person' => 'required|string|max:100', 'phone' => 'required|regex:/^[6-9][0-9]{9}$/', 'email' => 'required|email', 'address' => 'required|string', 'city' => 'required|string', 'state' => 'required|string', 'pincode' => 'required|regex:/^[1-9][0-9]{5}$/'])->validate();
                if (! $this->manager->provider('delhivery')->supportsLiveBooking()) {
                    throw ValidationException::withMessages(['pickup' => 'Courier mutations are disabled. Ask an administrator to review configuration, then retry.']);
                }
            } catch (ValidationException $exception) {
                $locked->update(['status' => 'failed', 'last_error' => implode(' ', $exception->validator->errors()->all())]);
                return null;
            }
            $locked->update(['status' => 'registering', 'last_error' => null, 'warehouse_name' => $locked->warehouse_name ?: mb_substr($locked->name, 0, 70).'-ZUP-'.$locked->id]);
            return $locked;
        });
        if (! $claimed) {
            return $location->fresh();
        }
        try {
            $result = $this->manager->provider('delhivery')->registerPickup($claimed->provider, $claimed);
        } catch (\Throwable $exception) {
            $result = ['status' => 'uncertain'];
        }
        $success = $result['status'] === 'success' && ! empty($result['external_id']);
        $claimed->update(['status' => $success ? 'registered' : ($result['status'] === 'failure' ? 'failed' : 'needs_reconciliation'),
            'external_id' => $success ? $result['external_id'] : null, 'registered_at' => $success ? now() : null,
            'last_error' => $success ? null : ($result['error'] ?? 'Outcome uncertain. Verify the exact warehouse name in Delhivery One before retrying.')]);
        return $claimed->fresh();
    }
}
