<?php

namespace App\Services\Courier;

use App\Models\AuditLog;
use App\Models\CourierPickupLocation;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Commission\CommissionCalculator;
use App\Services\Commission\AgentPrice;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class BookingService
{
    public function __construct(private CourierManager $manager, private CommissionCalculator $calculator, private WalletService $wallets, private PickupLocationService $locations) {}

    public function quote(User $agent, array $data): array
    {
        $mode = $data['shipping_mode'] ?? 'surface';
        $options = $this->quoteOptions($agent, $data);
        if (! in_array($mode, ['surface', 'express'], true) || ! $options['modes'][$mode]['available']) {
            throw ValidationException::withMessages(['shipping_mode' => 'Selected shipping mode is unavailable.']);
        }

        return $options['modes'][$mode]['quote'];
    }

    public function quoteOptions(User $agent, array $data): array
    {
        $weights = ShipmentWeight::from($data);
        $provider = $this->manager->active('delhivery');
        if (! $agent->isActiveAgent()) {
            throw ValidationException::withMessages(['agent' => 'Agent approval is required.']);
        }
        $pickup = $this->locations->select($agent, $provider, $data['pickup_location_id'] ?? null);
        $origin = $pickup?->pincode ?: ((! $pickup || $pickup->user_id === $agent->id) ? $agent->profile?->pincode : null);
        if (! preg_match('/^[1-9][0-9]{5}$/', (string) $origin) || ! preg_match('/^[1-9][0-9]{5}$/', (string) $data['destination_pincode'])) {
            throw ValidationException::withMessages(['pincode' => 'Valid six-digit origin and destination pincodes are required.']);
        }
        $courier = $this->manager->provider('delhivery');
        if (! $courier->serviceable($provider, $origin) || ! $courier->serviceable($provider, $data['destination_pincode'])) {
            throw ValidationException::withMessages(['pincode' => 'Origin or destination is not serviceable for prepaid shipping.']);
        }
        $rates = $courier->estimateModes($provider, $origin, $data['destination_pincode'], $weights['chargeable_weight_grams']);
        $modes = [];
        foreach ($rates as $mode => $rate) {
            $modes[$mode] = ['available' => $rate !== null, 'quote' => $rate ? $this->calculator->quote($provider, $rate['charge_paise']) : null, 'estimated_delivery_days' => $rate['estimated_delivery_days'] ?? null];
        }

        return ['weights' => $weights, 'modes' => $modes];
    }

    public function book(User $agent, array $data): Shipment
    {
        if (array_key_exists('agent_commission_paise', $data) && (! is_int($data['agent_commission_paise']) || $data['agent_commission_paise'] < 0)) {
            throw ValidationException::withMessages(['agent_commission_rupees' => 'Enter a valid nonnegative commission.']);
        }
        $provider = $this->manager->active('delhivery');
        $courier = $this->manager->provider('delhivery');
        if (! $provider->client_name) {
            throw ValidationException::withMessages(['courier' => 'Delhivery client account name is missing.']);
        }
        if (! $courier->supportsLiveBooking()) {
            throw ValidationException::withMessages(['courier' => 'Booking is disabled pending operational approval.']);
        }
        $existing = Shipment::where('idempotency_key', $data['idempotency_key'])->first();
        if ($existing) {
            if ($existing->user_id !== $agent->id) {
                abort(403);
            }

            return $existing;
        }
        $pickup = $this->locations->select($agent, $provider, $data['pickup_location_id'] ?? null, registeredOnly: true);
        if (! $pickup || $pickup->status !== 'registered' || ! trim((string) $pickup->external_id)) {
            throw ValidationException::withMessages(['pickup_location_id' => 'Select one of your registered pickup locations.']);
        }
        $data['pickup_location_id'] = $pickup->id;
        $data['shipping_mode'] ??= 'surface';
        $weights = ShipmentWeight::from($data);
        $quote = $this->quote($agent, $data);
        $data['agent_commission_paise'] ??= AgentPrice::defaultPaise($agent, $quote['total_paise']);
        [$shipment,$created] = DB::transaction(function () use ($agent, $data, $provider, $pickup, $quote, $weights) {
            $existing = Shipment::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return [$existing, false];
            }
            $wallet = $this->wallets->ensure($agent);
            $reference = 'PI-'.strtoupper(substr(str_replace('-', '', $data['idempotency_key']), 0, 20));
            $shipment = Shipment::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'courier_pickup_location_id' => $pickup->id, 'reference' => $reference, 'idempotency_key' => $data['idempotency_key'], 'direction' => 'outward', 'status' => 'reserved', 'sender_name' => $data['sender_name'], 'sender_mobile' => $data['sender_mobile'], 'recipient_name' => $data['recipient_name'], 'recipient_mobile' => $data['recipient_mobile'], 'destination_address' => $data['destination_address'], 'destination_pincode' => $data['destination_pincode'], 'weight_grams' => $weights['actual_weight_grams'], 'actual_weight_grams' => $weights['actual_weight_grams'], 'volumetric_weight_grams' => $weights['volumetric_weight_grams'], 'chargeable_weight_grams' => $weights['chargeable_weight_grams'], 'shipping_mode' => $data['shipping_mode'], 'length_cm' => $data['length_cm'], 'width_cm' => $data['width_cm'], 'height_cm' => $data['height_cm'], 'seller_gst_tin' => $data['seller_gst_tin'], 'hsn_code' => $data['hsn_code'], 'product_description' => $data['product_description'], 'invoice_reference' => $data['invoice_reference'], 'package_value_paise' => $data['package_value_rupees'] * 100, 'base_rate_paise' => $quote['base_paise'], 'commission_paise' => $quote['margin_paise'], 'quoted_amount_paise' => $quote['total_paise'], 'agent_commission_paise' => $data['agent_commission_paise'] ?? 0, 'retail_charge_paise' => $quote['total_paise'] + ($data['agent_commission_paise'] ?? 0)]);
            $this->wallets->apply($wallet, 'hold', $quote['total_paise'], 'booking:'.$reference.':hold', 'Booking charge reserved');
            $shipment->events()->create(['status' => 'reserved', 'occurred_at' => now()]);

            return [$shipment, true];
        }, 3);
        if (! $created) {
            return $shipment;
        }

        try {
            $result = $courier->createShipment($provider, $shipment, $pickup);
        } catch (\Throwable $e) {
            Log::warning('Delhivery manifest adapter failed', ['shipment_id' => $shipment->id]);
            $result = ['status' => 'uncertain'];
        }
        if ($result['status'] === 'success') {
            try {
                return $this->settle($shipment, 'booked', $result['awb']);
            } catch (\Throwable $e) {
                Log::warning('Delhivery booking settlement needs review', ['shipment_id' => $shipment->id]);
                $result = ['status' => 'uncertain'];
            }
        }
        if ($result['status'] === 'failure') {
            return $this->settle($shipment, 'failed', null, $result['error'] ?? null);
        }
        $shipment->update(['status' => 'needs_reconciliation', 'reconciliation_note' => ($result['error'] ?? 'Delhivery response was uncertain; verify order reference before resolving.').(isset($result['awb']) ? ' Reported AWB: '.preg_replace('/[^A-Za-z0-9-]/', '', (string) $result['awb']) : '')]);
        $shipment->events()->create(['status' => 'needs_reconciliation', 'occurred_at' => now()]);

        return $shipment->fresh();
    }

    public function settle(Shipment $shipment, string $outcome, ?string $awb = null, ?string $reason = null): Shipment
    {
        return DB::transaction(function () use ($shipment, $outcome, $awb, $reason) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['booked', 'failed'], true)) {
                return $locked;
            }
            if (! in_array($locked->status, ['reserved', 'needs_reconciliation'], true)) {
                throw ValidationException::withMessages(['shipment' => 'Shipment cannot be resolved.']);
            }
            if ($outcome === 'booked' && (! $awb || Shipment::where('tracking_number', $awb)->whereKeyNot($locked->id)->exists())) {
                throw ValidationException::withMessages(['awb' => 'A unique confirmed AWB is required.']);
            }
            if (! in_array($outcome, ['booked', 'failed'], true)) {
                throw ValidationException::withMessages(['shipment' => 'Invalid outcome.']);
            }
            $wallet = $this->wallets->ensure($locked->user);
            $amount = (int) $locked->quoted_amount_paise;
            $this->wallets->apply($wallet, 'release', $amount, 'booking:'.$locked->reference.':release', 'Booking hold resolved');
            if ($outcome === 'booked') {
                $this->wallets->apply($wallet, 'debit', $amount, 'booking:'.$locked->reference.':debit', 'Confirmed Delhivery booking');
            }
            $locked->update(['status' => $outcome, 'tracking_number' => $outcome === 'booked' ? $awb : null, 'reconciliation_note' => $outcome === 'failed' ? $reason : null]);
            $locked->events()->create(['status' => $outcome, 'occurred_at' => now()]);

            return $locked;
        }, 3);
    }

    public function cancel(Shipment $shipment, int $actorId): Shipment
    {
        $provider = $this->manager->active('delhivery');
        $courier = $this->manager->provider('delhivery');
        DB::transaction(function () use ($shipment, $actorId) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages(['shipment' => 'This shipment is already cancelled.']);
            }
            if ($locked->status === 'cancellation_pending') {
                throw ValidationException::withMessages(['shipment' => 'Cancellation is awaiting Delhivery confirmation.']);
            }
            if ($locked->status !== 'booked' || ! $locked->tracking_number) {
                throw ValidationException::withMessages(['shipment' => 'Only a confirmed shipment can be cancelled.']);
            }
            $locked->update(['status' => 'cancellation_pending', 'reconciliation_note' => 'Cancellation submitted; verify Delhivery if the response is uncertain.']);
            $locked->events()->create(['status' => 'cancellation_pending', 'occurred_at' => now()]);
            AuditLog::create(['actor_id' => $actorId, 'action' => 'shipment.cancellation_requested', 'subject_type' => Shipment::class, 'subject_id' => $locked->id, 'metadata' => ['awb' => $locked->tracking_number]]);
        }, 3);

        try {
            $result = $courier->cancelShipment($provider, $shipment->fresh());
            if ($result['status'] !== 'success') {
                DB::transaction(function () use ($shipment, $result, $actorId) {
                    $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status === 'cancellation_pending') {
                        $locked->update(['status' => 'booked', 'reconciliation_note' => null]);
                        $locked->events()->create(['status' => 'booked', 'occurred_at' => now()]);
                        AuditLog::create(['actor_id' => $actorId, 'action' => 'shipment.cancellation_rejected', 'subject_type' => Shipment::class, 'subject_id' => $locked->id, 'metadata' => ['remark' => $result['remark'] ?? '']]);
                    }
                }, 3);
                throw new RuntimeException('Delhivery rejected shipment cancellation.');
            }

            return DB::transaction(function () use ($shipment, $actorId) {
                $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'cancellation_pending') {
                    throw ValidationException::withMessages(['shipment' => 'Shipment cancellation state changed unexpectedly.']);
                }
                $locked->update(['status' => 'cancelled', 'reconciliation_note' => 'Delhivery cancellation confirmed. Courier charges were not automatically refunded.']);
                $locked->events()->create(['status' => 'cancelled', 'occurred_at' => now()]);
                AuditLog::create(['actor_id' => $actorId, 'action' => 'shipment.cancelled', 'subject_type' => Shipment::class, 'subject_id' => $locked->id, 'metadata' => ['wallet_refunded' => false]]);

                return $locked->fresh();
            }, 3);
        } catch (ValidationException|RuntimeException $exception) {
            if ($exception instanceof RuntimeException && str_contains($exception->getMessage(), 'uncertain')) {
                $this->markCancellationPending($shipment, $actorId);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            $this->markCancellationPending($shipment, $actorId);
            throw new RuntimeException('Shipment cancellation outcome is uncertain.');
        }
    }

    public function reconcileCancellation(Shipment $shipment, string $outcome, int $actorId): Shipment
    {
        return DB::transaction(function () use ($shipment, $outcome, $actorId) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'cancellation_pending') {
                throw ValidationException::withMessages(['shipment' => 'Only an uncertain cancellation can be reconciled.']);
            }
            if (! in_array($outcome, ['cancelled', 'booked'], true)) {
                throw ValidationException::withMessages(['shipment' => 'Invalid cancellation outcome.']);
            }
            $locked->update(['status' => $outcome, 'reconciliation_note' => $outcome === 'cancelled' ? 'Cancellation manually confirmed in Delhivery; courier charges were not automatically refunded.' : null]);
            $locked->events()->create(['status' => $outcome, 'occurred_at' => now()]);
            AuditLog::create(['actor_id' => $actorId, 'action' => 'shipment.cancellation_reconciled', 'subject_type' => Shipment::class, 'subject_id' => $locked->id, 'metadata' => ['outcome' => $outcome, 'wallet_refunded' => false]]);

            return $locked->fresh();
        }, 3);
    }

    private function markCancellationPending(Shipment $shipment, int $actorId): void
    {
        DB::transaction(function () use ($shipment, $actorId) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancellation_pending') {
                $locked->update(['reconciliation_note' => 'Cancellation outcome is uncertain; verify the AWB in Delhivery before reconciling.']);
                AuditLog::create(['actor_id' => $actorId, 'action' => 'shipment.cancellation_uncertain', 'subject_type' => Shipment::class, 'subject_id' => $locked->id, 'metadata' => ['wallet_refunded' => false]]);
            }
        }, 3);
    }
}
