<?php

namespace Tests\Feature;

use App\Models\AgentProfile;
use App\Models\CommissionSetting;
use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Courier\BookingService;
use App\Services\Courier\ShipmentWeight;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShippingModesAndWeightTest extends TestCase
{
    use RefreshDatabase;

    private function setupAgent(int $balance = 100000): User
    {
        config()->set('services.delhivery.mutations_enabled', true);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'Shop', 'shop_address' => 'Road', 'city' => 'Delhi', 'state' => 'Delhi', 'pincode' => '110001']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery', 'enabled' => true, 'api_token' => 'test-token', 'client_name' => 'TEST', 'environment' => 'sandbox']);
        CommissionSetting::create(['courier_provider_id' => $provider->id, 'type' => 'fixed', 'fixed_paise' => 500]);
        CourierPickupLocation::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'status' => 'registered', 'external_id' => 'WH-1', 'pincode' => '110001']);
        if ($balance) app(WalletService::class)->apply($agent->wallet, 'credit', $balance, 'opening');
        return $agent;
    }

    private function fields(): array
    {
        return ['idempotency_key' => '11111111-1111-4111-8111-111111111111', 'sender_name' => 'Sender', 'sender_mobile' => '9876543210', 'recipient_name' => 'Receiver', 'recipient_mobile' => '9876543211', 'destination_address' => 'Road', 'destination_pincode' => '110001', 'weight_grams' => '1.250', 'weight_unit' => 'kg', 'length_cm' => 20, 'width_cm' => 20, 'height_cm' => 20, 'shipping_mode' => 'express', 'seller_gst_tin' => '24ABCDE1234F1Z5', 'hsn_code' => '6109', 'product_description' => 'Shirt', 'invoice_reference' => 'INV-1', 'package_value_rupees' => 500];
    }

    private function fakeRates(bool $expressAvailable = true): void
    {
        Http::fake(function (HttpRequest $r) use ($expressAvailable) {
            if (str_contains($r->url(), '/pin-codes/')) return Http::response(['delivery_codes' => [['postal_code' => ['pin' => $r['filter_codes'], 'pre_paid' => 'Y']]]]);
            if (str_contains($r->url(), '/invoice/charges/')) {
                $mode = $r['md'];
                return $mode === 'E' && ! $expressAvailable ? Http::response(['error' => 'unavailable'], 503) : Http::response(['total_amount' => $mode === 'E' ? '120.00' : '100.00', 'estimated_delivery_days' => $mode === 'E' ? 2 : 5]);
            }
            if (str_contains($r->url(), '/cmu/create.json')) return Http::response(['success' => true, 'packages' => [['status' => 'Success', 'refnum' => json_decode($r['data'], true)['shipments'][0]['order'], 'waybill' => 'AWB-EXPRESS']]]);
            return Http::response([], 404);
        });
    }

    public function test_kg_conversion_volumetric_weight_and_invalid_inputs(): void
    {
        $this->assertSame(['actual_weight_grams' => 1250, 'volumetric_weight_grams' => 1600, 'chargeable_weight_grams' => 1600], ShipmentWeight::from($this->fields()));
        $this->assertSame(500, ShipmentWeight::from(['weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10])['chargeable_weight_grams']);
        foreach (['0', '-1', '1.2345'] as $weight) {
            try { ShipmentWeight::from(array_replace($this->fields(), ['weight_grams' => $weight])); $this->fail('Invalid weight accepted'); }
            catch (ValidationException $exception) { $this->assertArrayHasKey('weight_grams', $exception->errors()); }
        }
    }

    public function test_both_modes_quote_chargeable_grams_and_express_manifest_uses_actual_grams(): void
    {
        $agent = $this->setupAgent();
        $this->fakeRates();
        $options = app(BookingService::class)->quoteOptions($agent, $this->fields());
        $this->assertSame(10500, $options['modes']['surface']['quote']['total_paise']);
        $this->assertSame(12500, $options['modes']['express']['quote']['total_paise']);
        $this->assertSame(2, $options['modes']['express']['estimated_delivery_days']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/invoice/charges/') && $r['md'] === 'E' && (int) $r['cgm'] === 1600);
        $shipment = app(BookingService::class)->book($agent, $this->fields());
        $this->assertSame('booked', $shipment->status);
        $this->assertSame('express', $shipment->shipping_mode);
        $this->assertSame(1250, (int) $shipment->actual_weight_grams);
        $this->assertSame(1600, (int) $shipment->chargeable_weight_grams);
        $this->assertSame(12500, (int) $shipment->quoted_amount_paise);
        Http::assertSent(function (HttpRequest $r) {
            if (! str_contains($r->url(), '/cmu/create.json')) return false;
            $body = json_decode($r['data'], true)['shipments'][0];
            return $body['shipping_mode'] === 'Express' && $body['weight'] === 1250 && $body['shipment_length'] === 20;
        });
    }

    public function test_calculator_and_booking_show_express_air_without_changing_mode_value(): void
    {
        $agent = $this->setupAgent();
        $this->actingAs($agent)->get(route('agent.book-parcel'))
            ->assertOk()
            ->assertSee('Express / Air')
            ->assertSee('value="express"', false)
            ->assertSee('Shipping mode:');

        $this->fakeRates();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->post(route('admin.calculator'), [
            'origin' => '110001', 'destination' => '110001',
            'weight_grams' => '1250', 'weight_unit' => 'gm',
            'length_cm' => 20, 'width_cm' => 20, 'height_cm' => 20,
            'payment_mode' => 'Pre-paid',
        ])->assertOk()->assertSee('Express / Air');
    }

    public function test_unavailable_express_does_not_hide_surface_or_create_hold(): void
    {
        $agent = $this->setupAgent();
        $this->fakeRates(false);
        $options = app(BookingService::class)->quoteOptions($agent, $this->fields());
        $this->assertTrue($options['modes']['surface']['available']);
        $this->assertFalse($options['modes']['express']['available']);
        try { app(BookingService::class)->book($agent, $this->fields()); $this->fail('Unavailable mode booked'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('shipping_mode', $exception->errors()); }
        $this->assertSame(0, Shipment::count());
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
    }

    public function test_legacy_reserve_setting_and_existing_balance_are_protected(): void
    {
        $agent = $this->setupAgent(40000);
        \App\Models\SystemSetting::create(['key' => 'security_hold_paise', 'value' => '20000']);
        $wallet = app(WalletService::class);
        $this->assertSame(30000, $wallet->reservePaise());
        $this->assertSame(10000, $wallet->available($agent->wallet->fresh()));
        $this->fakeRates();
        try { app(BookingService::class)->book($agent, $this->fields()); $this->fail('Booking consumed reserve'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('wallet', $exception->errors()); }
        $this->assertSame(40000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
    }
}
