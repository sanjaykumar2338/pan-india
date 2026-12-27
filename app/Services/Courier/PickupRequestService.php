<?php

namespace App\Services\Courier;

use App\Models\CourierPickupLocation;
use App\Models\PickupRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PickupRequestService
{
    public const TIMEZONE = 'Asia/Kolkata';
    public const MIN_LEAD_MINUTES = 60;

    public function __construct(private CourierManager $manager) {}

    public function request(User $agent, array $data): PickupRequest
    {
        $this->validatePickupTime($data);
        $provider = $this->manager->active('delhivery');
        $courier = $this->manager->provider('delhivery');
        if (! $agent->isActiveAgent() || ! $courier->supportsLiveBooking()) {
            throw ValidationException::withMessages(['pickup' => 'Pickup requests are unavailable.']);
        }
        $location = CourierPickupLocation::where('user_id', $agent->id)->where('courier_provider_id', $provider->id)
            ->where('status', 'registered')->whereNotNull('external_id')->where('external_id', '!=', '')->first();
        if (! $location) {
            throw ValidationException::withMessages(['pickup' => 'Registered pickup location required.']);
        }
        $request = DB::transaction(function () use ($agent, $data, $provider, $location) {
            $existing = PickupRequest::where('active_key', 'location:'.$location->id)->first();
            if ($existing) {
                throw ValidationException::withMessages(['pickup' => 'An active pickup request already exists for this shop.']);
            }

            return PickupRequest::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'courier_pickup_location_id' => $location->id, 'reference' => 'PUR-'.strtoupper(Str::random(18)), 'active_key' => 'location:'.$location->id, 'status' => 'pending', 'requested_date' => $data['requested_date'], 'requested_time' => $data['requested_time'], 'package_count' => $data['package_count']]);
        }, 3);
        try {
            $result = $courier->createPickup($provider, $location, $data['requested_date'], $data['requested_time'].':00', (int) $data['package_count']);
        } catch (\Throwable $e) {
            Log::warning('Delhivery pickup adapter failed', ['request_id' => $request->id]);
            $result = ['status' => 'uncertain'];
        }
        $status = match ($result['status']) {
            'success' => 'scheduled',
            'failure' => 'failed',
            default => 'needs_reconciliation',
        };
        $request->update([
            'status' => $status,
            'external_id' => $result['external_id'] ?? null,
            'active_key' => $status === 'failed' ? null : $request->active_key,
            'reconciliation_note' => $status === 'scheduled' ? null : ($result['error'] ?? 'Delhivery pickup outcome is uncertain. Verify it before resolving.'),
        ]);

        return $request->fresh();
    }

    private function validatePickupTime(array $data): void
    {
        try {
            $pickupAt = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['requested_date'].' '.$data['requested_time'], self::TIMEZONE);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['requested_time' => 'Enter a valid pickup date and time in India Standard Time.']);
        }
        if (! $pickupAt) {
            throw ValidationException::withMessages(['requested_time' => 'Enter a valid pickup date and time in India Standard Time.']);
        }

        $now = CarbonImmutable::now(self::TIMEZONE);
        if ($pickupAt->toDateString() > $now->addDays(7)->toDateString()) {
            throw ValidationException::withMessages(['requested_date' => 'Choose a pickup date within the next seven days (India Standard Time).']);
        }
        if ($pickupAt->lessThan($now->addMinutes(self::MIN_LEAD_MINUTES))) {
            throw ValidationException::withMessages(['requested_time' => 'Choose a pickup time at least '.self::MIN_LEAD_MINUTES.' minutes from now (India Standard Time).']);
        }
    }
}
