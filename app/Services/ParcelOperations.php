<?php

namespace App\Services;

use App\Models\ParcelHandover;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParcelOperations
{
    public function parseAwbs(string $input): array
    {
        $awbs = array_values(array_filter(preg_split('/[\s,;]+/', strtoupper(trim($input)))));
        if (! $awbs || count($awbs) > 100) {
            throw ValidationException::withMessages(['awbs' => 'Enter 1 to 100 barcodes.']);
        }
        foreach ($awbs as $awb) {
            if (! preg_match('/^[A-Z0-9-]{6,40}$/', $awb)) {
                throw ValidationException::withMessages(['awbs' => 'A barcode contains invalid characters.']);
            }
        }
        if (count(array_unique($awbs)) !== count($awbs)) {
            throw ValidationException::withMessages(['awbs' => 'Duplicate barcodes in this batch.']);
        }

        return $awbs;
    }

    public function handover(User $agent, PickupRequest $pickup, string $input): int
    {
        $awbs = $this->parseAwbs($input);
        if (! $agent->isActiveAgent() || $pickup->user_id !== $agent->id || $pickup->status !== 'scheduled' || ! $pickup->external_id) {
            throw ValidationException::withMessages(['pickup' => 'A scheduled pickup from your shop is required.']);
        }

        return DB::transaction(function () use ($agent, $pickup, $awbs) {
            $shipments = Shipment::where('user_id', $agent->id)->where('status', 'booked')->whereIn('tracking_number', $awbs)->lockForUpdate()->get()->keyBy(fn (Shipment $s) => strtoupper($s->tracking_number));
            if ($shipments->count() !== count($awbs)) {
                throw ValidationException::withMessages(['awbs' => 'Each barcode must belong to one of your booked shipments.']);
            }
            foreach ($shipments as $shipment) {
                if ($shipment->courier_provider_id !== $pickup->courier_provider_id || ($shipment->courier_pickup_location_id !== null && $shipment->courier_pickup_location_id !== $pickup->courier_pickup_location_id)) {
                    throw ValidationException::withMessages(['awbs' => 'A parcel does not belong to this pickup location.']);
                }
            }
            if (ParcelHandover::whereIn('shipment_id', $shipments->pluck('id'))->exists()) {
                throw ValidationException::withMessages(['awbs' => 'One or more parcels were already handed over.']);
            }
            foreach ($awbs as $awb) {
                ParcelHandover::create(['user_id' => $agent->id, 'shipment_id' => $shipments[$awb]->id, 'pickup_request_id' => $pickup->id, 'awb' => $shipments[$awb]->tracking_number, 'handed_at' => now(), 'status' => 'handed_over']);
            }

            return count($awbs);
        }, 3);
    }
}
