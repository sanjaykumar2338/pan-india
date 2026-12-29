<?php

namespace App\Services\Courier;

use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\Shipment;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DelhiveryProvider implements CourierProviderInterface
{
    public function code(): string
    {
        return 'delhivery';
    }

    public function supportsLiveBooking(): bool
    {
        return (bool) config('services.delhivery.mutations_enabled');
    }

    private function url(CourierProvider $provider, string $path): string
    {
        return ($provider->environment === 'production' ? 'https://track.delhivery.com' : 'https://staging-express.delhivery.com').$path;
    }

    private function client(CourierProvider $provider)
    {
        return Http::withHeaders(['Authorization' => 'Token '.$provider->api_token, 'Accept' => 'application/json'])->timeout(10)->connectTimeout(3);
    }

    private function mutationAllowed(): void
    {
        if (! $this->supportsLiveBooking()) {
            throw ValidationException::withMessages(['courier' => 'Courier mutations require operational approval and configuration.']);
        }
    }

    private function logFailure(string $operation, int $status): void
    {
        Log::warning('Delhivery operation failed', ['operation' => $operation, 'http_status' => $status]);
    }

    /**
     * Verify the token using only the documented read-only endpoints.
     * This deliberately does not check or enable any mutation capability.
     */
    public function verifyConnection(CourierProvider $provider): array
    {
        $origin = '110001';
        $destination = '400001';
        $weightGrams = 500;

        return [
            'pincode' => $destination,
            'serviceable' => $this->serviceable($provider, $destination),
            'rate_paise' => $this->estimate($provider, $origin, $destination, $weightGrams),
            'origin' => $origin,
            'weight_grams' => $weightGrams,
        ];
    }

    public function track(CourierProvider $provider, string $awb): array
    {
        $response = $this->client($provider)->retry(2, 200, throw: false)->get($this->url($provider, '/api/v1/packages/json/'), ['waybill' => $awb]);
        if (! $response->successful()) {
            throw new RuntimeException('Tracking lookup unavailable.');
        }
        $shipment = $response->json('ShipmentData.0') ?? $response->json('ShipmentData.0.Shipment') ?? [];
        $status = $shipment['Shipment']['Status'] ?? $shipment['Status'] ?? [];

        return ['status' => (string) ($status['Status'] ?? ''), 'status_code' => (string) ($shipment['Shipment']['NSLCode'] ?? $shipment['NSLCode'] ?? $status['StatusCode'] ?? ''), 'remarks' => (string) ($status['Instructions'] ?? ''), 'raw' => $shipment];
    }

    /** Read-only public lookup. Never return a shipment for a different AWB. */
    public function trackPublic(CourierProvider $provider, string $awb): array
    {
        try {
            $response = $this->client($provider)->get($this->url($provider, '/api/v1/packages/json/'), ['waybill' => $awb]);
        } catch (\Throwable) {
            return ['outcome' => 'unavailable'];
        }
        if ($response->status() === 429) {
            return ['outcome' => 'rate_limited'];
        }
        if ($response->status() === 404) {
            return ['outcome' => 'unknown'];
        }
        $error = $response->json('Error') ?? $response->json('error');
        if (is_string($error) && str_contains(strtolower($error), 'data does not exists for provided waybill')) {
            return ['outcome' => 'unknown'];
        }
        if (! $response->successful()) {
            return ['outcome' => 'unavailable'];
        }
        $rows = $response->json('ShipmentData');
        if (is_array($rows) && $rows === []) {
            return ['outcome' => 'unknown'];
        }
        if (! is_array($rows) || count($rows) !== 1 || ! is_array($rows[0])) {
            return ['outcome' => 'unavailable'];
        }
        $shipment = $rows[0]['Shipment'] ?? null;
        if (! is_array($shipment)) {
            return ['outcome' => 'unavailable'];
        }
        $returnedAwb = $shipment['AWB'] ?? $shipment['Waybill'] ?? null;
        if ((string) $returnedAwb !== $awb) {
            return ['outcome' => 'unavailable'];
        }

        return ['outcome' => 'found', 'tracking' => [
            'status' => (string) ($shipment['Status']['Status'] ?? ''),
            'raw' => $shipment,
        ]];
    }

    public function requestNdrReattempt(CourierProvider $provider, string $awb, string $statusCode): array
    {
        if (! $this->supportsLiveBooking()) {
            throw new ValidationException(['ndr' => 'Delhivery mutations are disabled; use the manual NDR workflow.']);
        }
        $allowed = ['EOD-74', 'EOD-15', 'EOD-104', 'EOD-43', 'EOD-86', 'EOD-11', 'EOD-16', 'EOD-69', 'EOD-6', 'ST-108'];
        if (! in_array($statusCode, $allowed, true)) {
            throw new ValidationException(['ndr' => 'Delhivery does not allow re-attempt for this tracking status.']);
        }
        $response = $this->client($provider)->asJson()->post($this->url($provider, '/api/p/update'), ['data' => [['waybill' => $awb, 'act' => 'RE-ATTEMPT']]]);
        if (! $response->successful()) {
            throw new RuntimeException('NDR re-attempt request failed.');
        }
        $reference = $response->json('upload_wbn') ?? $response->json('upl_id');
        if (! is_scalar($reference) || (string) $reference === '') {
            throw new RuntimeException('NDR re-attempt response was not accepted.');
        }

        return ['reference' => (string) $reference];
    }

    public function serviceable(CourierProvider $provider, string $pin): bool
    {
        if (! preg_match('/^[1-9][0-9]{5}$/', $pin)) {
            throw ValidationException::withMessages(['pincode' => 'Enter a valid six-digit pincode.']);
        }
        try {
            $r = $this->client($provider)->retry(2, 200, throw: false)->get($this->url($provider, '/c/api/pin-codes/json/'), ['filter_codes' => $pin]);
        } catch (\Throwable $e) {
            $this->logFailure('serviceability', 0);
            throw new RuntimeException('Pincode lookup unavailable.');
        }
        if (! $r->successful()) {
            $this->logFailure('serviceability', $r->status());
            throw new RuntimeException('Pincode lookup unavailable.');
        }
        $delivery = $r->json('delivery_codes');
        if (! is_array($delivery) || count($delivery) === 0) {
            return false;
        }
        foreach ($delivery as $row) {
            $p = $row['postal_code'] ?? [];
            if ((string) ($p['pin'] ?? '') === $pin && ($p['pre_paid'] ?? 'N') === 'Y' && strcasecmp(trim((string) ($p['remarks'] ?? '')), 'Embargo') !== 0) {
                return true;
            }
        }

        return false;
    }

    public function estimate(CourierProvider $provider, string $origin, string $destination, int $weightGrams): int
    {
        if ($weightGrams < 1) {
            throw ValidationException::withMessages(['weight_grams' => 'Weight must be positive.']);
        }
        try {
            $r = $this->client($provider)->retry(2, 200, throw: false)->get($this->url($provider, '/api/kinko/v1/invoice/charges/.json'), $this->rateParams($origin, $destination, $weightGrams, 'S'));
        } catch (\Throwable $e) {
            $this->logFailure('estimate', 0);
            throw new RuntimeException('Rate lookup unavailable.');
        }
        if (! $r->successful()) {
            $this->logFailure('estimate', $r->status());
            throw new RuntimeException('Rate lookup unavailable.');
        }
        return $this->parseRate($r)['charge_paise'];
    }

    public function estimateModes(CourierProvider $provider, string $origin, string $destination, int $weightGrams): array
    {
        try {
            $responses = Http::pool(fn (Pool $pool) => [
            $pool->as('surface')->withHeaders(['Authorization' => 'Token '.$provider->api_token, 'Accept' => 'application/json'])->timeout(10)->get($this->url($provider, '/api/kinko/v1/invoice/charges/.json'), $this->rateParams($origin, $destination, $weightGrams, 'S')),
            $pool->as('express')->withHeaders(['Authorization' => 'Token '.$provider->api_token, 'Accept' => 'application/json'])->timeout(10)->get($this->url($provider, '/api/kinko/v1/invoice/charges/.json'), $this->rateParams($origin, $destination, $weightGrams, 'E')),
            ], 2);
        } catch (\Throwable $exception) {
            $this->logFailure('estimate_modes', 0);
            return ['surface' => null, 'express' => null];
        }
        $modes = [];
        foreach (['surface', 'express'] as $mode) {
            try {
                $response = $responses[$mode] ?? null;
                $modes[$mode] = $response instanceof \Illuminate\Http\Client\Response && $response->successful() ? $this->parseRate($response) : null;
            } catch (\Throwable $exception) {
                $modes[$mode] = null;
                $this->logFailure('estimate_'.$mode, 0);
            }
        }

        return $modes;
    }

    private function rateParams(string $origin, string $destination, int $grams, string $mode): array
    {
        return ['md' => $mode, 'cgm' => $grams, 'o_pin' => $origin, 'd_pin' => $destination, 'ss' => 'Delivered', 'pt' => 'Pre-paid'];
    }

    private function parseRate($r): array
    {
        $value = $r->json('total_amount');
        if (is_array($r->json()) && array_is_list($r->json())) {
            $value = $r->json('0.total_amount');
        }
        if (! is_numeric($value) || (float) $value <= 0) {
            throw new RuntimeException('Rate response unavailable.');
        }
        $decimal = (string) $value;
        if (! preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/', $decimal, $parts)) {
            throw new RuntimeException('Invalid rate precision.');
        }

        $payload = $r->json();
        if (is_array($payload) && array_is_list($payload)) {
            $payload = $payload[0] ?? [];
        }
        $days = $payload['estimated_delivery_days'] ?? $payload['delivery_days'] ?? null;

        return ['charge_paise' => (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0'), 'estimated_delivery_days' => filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null];
    }

    public function registerPickup(CourierProvider $provider, CourierPickupLocation $location): array
    {
        $this->mutationAllowed();
        $name = $location->warehouse_name ?: $location->name;
        // The official B2C schema has no contact_person field; include it in the address.
        $address = $location->contact_person ? 'C/O '.$location->contact_person.', '.$location->address : $location->address;
        $body = ['phone' => $location->phone, 'city' => $location->city, 'name' => $name, 'pin' => $location->pincode, 'address' => $address, 'country' => 'India', 'email' => $location->email, 'registered_name' => $name, 'return_address' => $address, 'return_pin' => $location->pincode, 'return_city' => $location->city, 'return_state' => $location->state, 'return_country' => 'India'];
        try {
            $r = $this->client($provider)->post($this->url($provider, '/api/backend/clientwarehouse/create/'), $body);
        } catch (\Throwable $e) {
            $this->logFailure('warehouse', 0);

            return ['status' => 'uncertain'];
        }
        if ($r->successful() && $r->json('success') === true) {
            $confirmed = $r->json('data.name') ?? $r->json('name') ?? $name;
            if (! is_string($confirmed) || $confirmed !== $name) {
                return ['status' => 'uncertain'];
            }
            return ['status' => 'success', 'external_id' => $confirmed];
        }
        $this->logFailure('warehouse', $r->status());
        $error = WarehouseError::message($r->json(), $r->status());
        $responseText = json_encode($r->json());
        // A timeout, duplicate or malformed/server response may mean it already exists.
        $uncertain = $r->serverError() || in_array($r->status(), [408, 409, 429], true)
            || preg_match('/duplicate|already|saved|warehouse.{0,80}exists/i', $responseText)
            || (! $r->clientError() && $r->json('success') !== false);
        return ['status' => $uncertain ? 'uncertain' : 'failure', 'error' => $error.($uncertain ? ' Verify in Delhivery One before retrying.' : ' Correct details/configuration and retry.')];
    }

    public function updatePickup(CourierProvider $provider, CourierPickupLocation $location, array $details): array
    {
        $this->mutationAllowed();
        if (! config('services.delhivery.warehouse_updates_enabled')) {
            return ['status' => 'failure', 'error' => 'Warehouse API updates are disabled or unsupported for this account. Reconcile manually with Delhivery.'];
        }
        $address = $location->contact_person ? 'C/O '.$location->contact_person.', '.$details['address'] : $details['address'];
        try {
            // Official B2C edit schema. Identity is immutable; never fall back to create.
            $response = $this->client($provider)->asJson()->post($this->url($provider, '/api/backend/clientwarehouse/edit/'), [
                'name' => $location->external_id, 'registered_name' => $location->external_id,
                'address' => $address, 'pin' => $details['pincode'], 'phone' => $details['phone'],
            ]);
        } catch (\Throwable $exception) {
            $this->logFailure('warehouse_update', 0);
            return ['status' => 'uncertain', 'error' => 'Warehouse update outcome is uncertain. Verify the existing warehouse in Delhivery One before reconciliation.'];
        }
        if ($response->successful() && $response->json('success') === true
            && $response->json('data.name') === $location->external_id
            && $response->json('data.address') === $address
            && (string) $response->json('data.pincode') === $details['pincode']
            && (string) $response->json('data.phone') === $details['phone']) {
            return ['status' => 'success'];
        }
        $this->logFailure('warehouse_update', $response->status());
        return ['status' => 'uncertain', 'error' => WarehouseError::message($response->json(), $response->status()).' Verify all proposed details in Delhivery One before reconciliation.'];
    }

    public function createShipment(CourierProvider $provider, Shipment $shipment, CourierPickupLocation $pickup): array
    {
        $this->mutationAllowed();
        $body = ['shipments' => [['client' => $provider->client_name, 'seller_gst_tin' => $shipment->seller_gst_tin, 'hsn_code' => $shipment->hsn_code, 'seller_inv' => $shipment->invoice_reference, 'products_desc' => $shipment->product_description, 'total_amount' => $shipment->package_value_paise / 100, 'name' => $shipment->recipient_name, 'add' => $shipment->destination_address, 'pin' => $shipment->destination_pincode, 'phone' => $shipment->recipient_mobile, 'order' => $shipment->reference, 'payment_mode' => 'Prepaid', 'shipping_mode' => $shipment->shipping_mode === 'express' ? 'Express' : 'Surface', 'weight' => $shipment->actual_weight_grams ?? $shipment->weight_grams, 'shipment_length' => $shipment->length_cm, 'shipment_width' => $shipment->width_cm, 'shipment_height' => $shipment->height_cm]], 'pickup_location' => ['name' => $pickup->external_id]];
        try {
            $r = $this->client($provider)->asForm()->post($this->url($provider, '/api/cmu/create.json'), ['format' => 'json', 'data' => json_encode($body, JSON_THROW_ON_ERROR)]);
        } catch (\Throwable $e) {
            Log::warning('Delhivery manifest outcome uncertain', ['shipment_id' => $shipment->id, 'http_status' => 0]);

            return ['status' => 'uncertain', 'error' => 'Delhivery response could not be confirmed. Verify the order before resolving.'];
        }
        $packages = $r->json('packages');
        $package = is_array($packages) && count($packages) === 1 ? $packages[0] : null;
        $awb = is_array($package) ? $package['waybill'] ?? null : null;
        $packageSucceeded = is_array($package) && is_string($package['status'] ?? null)
            && strcasecmp(trim($package['status']), 'Success') === 0;
        if ($r->successful() && $r->json('success') === true
            && $packageSucceeded
            && ($package['refnum'] ?? null) === $shipment->reference
            && is_string($awb) && preg_match('/^[A-Za-z0-9-]{6,40}$/D', $awb)) {
            return ['status' => 'success', 'awb' => $awb];
        }
        $rejection = DelhiveryRejection::fromResponse($r->json(), $r->status());
        $outcome = $rejection && $rejection['definite'] && ! $awb ? 'failure' : 'uncertain';
        $decoded = $r->json();
        $responseShape = match (true) {
            trim($r->body()) === '' => 'empty',
            ! is_array($decoded) => 'invalid_or_scalar_json',
            str_starts_with(ltrim($r->body()), '{') => 'json_object',
            default => 'json_list',
        };
        $successType = is_array($decoded) && array_key_exists('success', $decoded) ? get_debug_type($decoded['success']) : 'missing';
        Log::warning($outcome === 'failure' ? 'Delhivery manifest rejected' : 'Delhivery manifest outcome uncertain', [
            'shipment_id' => $shipment->id,
            'http_status' => $r->status(),
            'reason_code' => $rejection['code'] ?? null,
            'response_shape' => $responseShape,
            'success_type' => $successType,
            'packages_present' => is_array($decoded) && array_key_exists('packages', $decoded),
            'response_success' => $r->json('success') === true,
            'package_success' => $packageSucceeded,
            'reference_matches' => is_array($package) && ($package['refnum'] ?? null) === $shipment->reference,
            'awb_present' => is_string($awb) && $awb !== '',
        ]);

        return ['status' => $outcome, 'error' => $rejection['message'] ?? 'Delhivery did not confirm the shipment. Verify the order before resolving.'];
    }

    public function cancelShipment(CourierProvider $provider, Shipment $shipment): array
    {
        if (! $shipment->tracking_number) {
            throw ValidationException::withMessages(['shipment' => 'A confirmed AWB is required for Delhivery cancellation.']);
        }
        try {
            $response = $this->client($provider)->asJson()->post($this->url($provider, '/api/p/edit'), ['waybill' => $shipment->tracking_number, 'cancellation' => 'true']);
        } catch (\Throwable $exception) {
            $this->logFailure('cancellation', 0);
            throw new RuntimeException('Shipment cancellation outcome is uncertain.');
        }
        $status = $response->json('status');
        if ($response->successful() && ($status === true || strtolower((string) $status) === 'true')) {
            return ['status' => 'success', 'remark' => (string) ($response->json('remark') ?? '')];
        }
        $this->logFailure('cancellation', $response->status());

        return ['status' => 'failure', 'remark' => (string) ($response->json('remark') ?? 'Delhivery rejected cancellation.')];
    }

    public function packingSlip(CourierProvider $provider, string $awb): array
    {
        if (! preg_match('/^[A-Za-z0-9-]{6,40}$/', $awb)) {
            throw ValidationException::withMessages(['awb' => 'Invalid AWB.']);
        }
        try {
            $response = $this->client($provider)->retry(2, 200, throw: false)
                ->get($this->url($provider, '/api/p/packing_slip'), ['wbns' => $awb]);
        } catch (\Throwable $exception) {
            $this->logFailure('packing_slip', 0);
            throw new RuntimeException('Packing slip lookup unavailable.');
        }
        if (! $response->successful()) {
            $this->logFailure('packing_slip', $response->status());
            throw new RuntimeException('Packing slip lookup unavailable.');
        }
        $packages = $response->json('packages');
        if ((int) $response->json('packages_found') !== 1 || ! is_array($packages) || count($packages) !== 1 || ! is_array($packages[0])) {
            throw ValidationException::withMessages(['label' => 'Delhivery has not confirmed a packing slip for this AWB.']);
        }
        $slip = $packages[0];
        $returnedAwb = $slip['waybill'] ?? $slip['wbn'] ?? $slip['awb'] ?? null;
        if ($returnedAwb !== null && (string) $returnedAwb !== $awb) {
            throw ValidationException::withMessages(['label' => 'Packing slip AWB does not match the shipment.']);
        }

        return $slip;
    }

    public function createPickup(CourierProvider $provider, CourierPickupLocation $pickup, string $date, string $time, int $count): array
    {
        $this->mutationAllowed();
        try {
            $r = $this->client($provider)->post($this->url($provider, '/fm/request/new/'), ['pickup_time' => $time, 'pickup_date' => $date, 'pickup_location' => $pickup->external_id, 'expected_package_count' => $count]);
        } catch (\Throwable $e) {
            $this->logFailure('pickup', 0);

            return ['status' => 'uncertain', 'error' => 'Delhivery response could not be confirmed. Verify the pickup before resolving.'];
        }
        $id = $r->json('pickup_id');
        if ($r->successful() && $r->json('success') !== false && (is_string($id) || is_int($id)) && (string) $id !== '') {
            return ['status' => 'success', 'external_id' => (string) $id];
        }
        $rejection = DelhiveryRejection::fromResponse($r->json(), $r->status());
        $outcome = $rejection && $rejection['definite'] && ! $id ? 'failure' : 'uncertain';
        Log::warning($outcome === 'failure' ? 'Delhivery pickup rejected' : 'Delhivery pickup outcome uncertain', [
            'http_status' => $r->status(), 'reason_code' => $rejection['code'] ?? null, 'pickup_id_present' => (bool) $id,
        ]);

        return ['status' => $outcome, 'error' => $rejection['message'] ?? 'Delhivery did not confirm the pickup. Verify it before resolving.'];
    }
}
