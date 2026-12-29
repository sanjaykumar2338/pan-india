<?php

namespace Tests\Feature;

use App\Models\AgentProfile;
use App\Models\CommissionSetting;
use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Courier\BookingService;
use App\Services\Courier\DelhiveryProvider;
use App\Services\Courier\PickupLocationService;
use App\Services\Courier\PickupRequestService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DelhiveryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function setupCourier(): array
    {
        config()->set('services.delhivery.mutations_enabled', true);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'mobile' => '9876543210']);
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'Shop', 'shop_address' => 'Main Road', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'pincode' => '380001']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'enabled' => true, 'api_token' => 'test-token', 'client_name' => 'CLIENT', 'environment' => 'sandbox']);
        CommissionSetting::create(['courier_provider_id' => $provider->id, 'type' => 'fixed', 'fixed_paise' => 5000, 'percentage_basis_points' => 0]);
        $location = CourierPickupLocation::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'status' => 'registered', 'external_id' => 'PI-'.$agent->id]);
        app(WalletService::class)->apply($agent->wallet, 'credit', 100000, 'opening');

        return [$agent, $provider, $location];
    }

    private function data(): array
    {
        return ['idempotency_key' => '11111111-1111-4111-8111-111111111111', 'sender_name' => 'Sender', 'sender_mobile' => '9876543210', 'recipient_name' => 'Receiver', 'recipient_mobile' => '9876543211', 'destination_address' => 'Receiver Road', 'destination_pincode' => '110001', 'weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10, 'seller_gst_tin' => '24ABCDE1234F1Z5', 'hsn_code' => '6109', 'product_description' => 'Shirt', 'invoice_reference' => 'INV-1', 'package_value_rupees' => 500];
    }

    private function fakeCourier(array|string $manifest, int $manifestStatus = 200): void
    {
        Http::fake(function (HttpRequest $r) use ($manifest, $manifestStatus) {
            if (str_contains($r->url(), '/pin-codes/')) {
                $pin = $r->data()['filter_codes'];

                return Http::response(['delivery_codes' => [['postal_code' => ['pin' => $pin, 'pre_paid' => 'Y']]]]);
            }
            if (str_contains($r->url(), '/invoice/charges/')) {
                return Http::response(['total_amount' => '100.00']);
            }
            if (str_contains($r->url(), '/cmu/create.json')) {
                $response = $manifest;
                if (is_array($response) && ($response['success'] ?? false) === true) {
                    $order = json_decode($r['data'], true)['shipments'][0]['order'] ?? null;
                    foreach ($response['packages'] ?? [] as $index => $package) {
                        $response['packages'][$index] = array_replace(['status' => 'Success', 'refnum' => $order], $package);
                    }
                }

                return Http::response($response, $manifestStatus);
            }
            if (str_contains($r->url(), '/clientwarehouse/create/')) {
                return Http::response(['success' => true]);
            }
            if (str_contains($r->url(), '/fm/request/new/')) {
                return Http::response(['pickup_id' => 'PUR-EXT-1'], 201);
            }
            if (str_contains($r->url(), '/api/p/edit')) {
                return Http::response(['status' => true, 'remark' => 'Shipment has been cancelled']);
            }

            return Http::response([], 404);
        });
    }

    public function test_serviceability_and_commission_quote_use_documented_read_endpoints(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => false]);
        $quote = app(BookingService::class)->quote($agent, $this->data());
        $this->assertSame(['base_paise' => 10000, 'margin_paise' => 5000, 'total_paise' => 15000], $quote);
        $this->assertSame(4, Http::recorded()->count());
    }

    public function test_agent_quote_only_shows_wallet_rate_and_negative_margin_is_rejected(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => false]);
        $this->actingAs($agent)->post(route('agent.book-parcel.quote'), $this->data())->assertRedirect();
        $this->get(route('agent.book-parcel'))->assertOk()->assertSee('Courier Rate (Wallet Deduction)')->assertSee('150.00')->assertDontSee('Base courier estimate')->assertDontSee('Admin commission')->assertDontSee('Courier charge:');
        $quote = $this->postJson(route('agent.book-parcel.quote'), $this->data())->assertOk()->json();
        $this->assertSame(15000, $quote['modes']['surface']['wallet_charge_paise']);
        $this->assertArrayNotHasKey('courier_charge_paise', $quote['modes']['surface']);
        $this->assertArrayNotHasKey('admin_commission_paise', $quote['modes']['surface']);
        $this->post(route('agent.book-parcel.store'), $this->data() + ['agent_commission_rupees' => '-1'])->assertSessionHasErrors('agent_commission_rupees');
        $this->assertSame(0, Shipment::count());
    }

    public function test_agent_default_settings_persist_across_login_and_are_isolated(): void
    {
        [$agent] = $this->setupCourier();
        $agent->update(['password' => 'LongPassword#123']);
        $other = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        AgentProfile::create(['user_id' => $other->id, 'shop_name' => 'Other', 'shop_address' => 'Road', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395001']);

        $this->actingAs($agent)->patch(route('agent.profile.commission'), ['default_commission_type' => 'percentage', 'default_commission_value' => '10.00'])->assertRedirect();
        $this->assertDatabaseHas('agent_profiles', ['user_id' => $agent->id, 'default_commission_type' => 'percentage', 'default_commission_basis_points' => 1000]);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $agent->email, 'password' => 'LongPassword#123'])->assertRedirect();
        $this->get(route('agent.profile'))->assertOk()->assertSee('10.00');
        $this->actingAs($other)->get(route('agent.profile'))->assertOk()->assertSee('Default Commission');
        $this->assertSame(0, (int) $other->profile->default_commission_basis_points);
        $this->patch(route('agent.profile.commission'), ['default_commission_type' => 'percentage', 'default_commission_value' => '100.01'])->assertSessionHasErrors('default_commission_value');
        $this->patch(route('agent.profile.commission'), ['default_commission_type' => 'fixed', 'default_commission_value' => '-1'])->assertSessionHasErrors('default_commission_value');
        $this->assertSame(1000, (int) $agent->profile->fresh()->default_commission_basis_points);
    }

    public function test_fixed_default_applies_to_booking_without_changing_wallet_charge(): void
    {
        [$agent] = $this->setupCourier();
        $this->actingAs($agent)->patch(route('agent.profile.commission'), ['default_commission_type' => 'fixed', 'default_commission_value' => '20.01'])->assertRedirect();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-FIXED']]]);
        $shipment = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame(2001, (int) $shipment->agent_commission_paise);
        $this->assertSame(17001, (int) $shipment->retail_charge_paise);
        $this->assertSame(15000, (int) $shipment->quoted_amount_paise);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
    }

    public function test_percentage_default_and_explicit_zero_override_keep_receipts_private(): void
    {
        [$agent] = $this->setupCourier();
        $agent->profile->update(['default_commission_type' => 'percentage', 'default_commission_basis_points' => 1000]);
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-PERCENT']]]);
        $quote = $this->actingAs($agent)->postJson(route('agent.book-parcel.quote'), $this->data())->assertOk()->assertJson(['wallet_charge_paise' => 15000, 'agent_commission_paise' => 1500]);
        $this->assertArrayNotHasKey('base_paise', $quote->json());
        $this->assertArrayNotHasKey('margin_paise', $quote->json());
        $this->post(route('agent.book-parcel.store'), $this->data() + ['commission_override' => '0', 'agent_commission_rupees' => '0', 'retail_charge_paise' => 1])->assertRedirect(route('agent.shipments'));
        $shipment = Shipment::where('idempotency_key', $this->data()['idempotency_key'])->firstOrFail();
        $this->assertSame(1500, (int) $shipment->agent_commission_paise);
        $this->assertSame(16500, (int) $shipment->retail_charge_paise);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $receipt = view('pdf.receipt', ['shipment' => $shipment->load('user.profile'), 'layout' => 'thermal', 'retailPaise' => $shipment->retail_charge_paise])->render();
        $this->assertStringContainsString('165.00', $receipt);
        $this->assertStringNotContainsString('Admin commission', $receipt);
        $this->assertStringNotContainsString('Courier cost', $receipt);

    }

    public function test_zero_override_does_not_change_saved_percentage_or_wallet_charge(): void
    {
        [$agent] = $this->setupCourier();
        $agent->profile->update(['default_commission_type' => 'percentage', 'default_commission_basis_points' => 1000]);
        $data = $this->data();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-ZERO-OVERRIDE']]]);
        $this->actingAs($agent)->post(route('agent.book-parcel.store'), $data + ['commission_override' => '1', 'agent_commission_rupees' => '0', 'retail_charge_paise' => 1])->assertRedirect(route('agent.shipments'));
        $override = Shipment::where('idempotency_key', $data['idempotency_key'])->firstOrFail();
        $this->assertSame('booked', $override->status);
        $this->assertSame(0, (int) $override->agent_commission_paise);
        $this->assertSame(15000, (int) $override->retail_charge_paise);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertSame(1000, (int) $agent->profile->fresh()->default_commission_basis_points);
    }

    public function test_embargoed_pincode_is_not_treated_as_serviceable(): void
    {
        [, $provider] = $this->setupCourier();
        Http::fake(['*/c/api/pin-codes/json/*' => Http::response(['delivery_codes' => [['postal_code' => ['pin' => 110001, 'pre_paid' => 'Y', 'remarks' => 'Embargo']]]])]);
        $this->assertFalse(app(DelhiveryProvider::class)->serviceable($provider, '110001'));
    }

    public function test_admin_can_manually_verify_delhivery_without_mutations(): void
    {
        [, $provider] = $this->setupCourier();
        $provider->update(['connection_status' => 'not_connected']);
        $this->fakeCourier(['success' => false]);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.provider.test', $provider))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('connected', $provider->fresh()->connection_status);
        $this->assertSame(2, Http::recorded()->count());
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/pin-codes/') || str_contains($request->url(), '/invoice/charges/'));
    }

    public function test_saving_a_new_token_requires_manual_verification(): void
    {
        [, $provider] = $this->setupCourier();
        $provider->update(['connection_status' => 'connected']);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->put(route('admin.provider.update', $provider), [
                'name' => $provider->name,
                'client_name' => $provider->client_name,
                'environment' => $provider->environment,
                'api_token' => 'rotated-test-token',
                'type' => 'fixed',
                'fixed_rupees' => '50',
                'commission_percent' => '0',
                'master_wallet_alert_rupees' => '2000',
                'enabled' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('not_connected', $provider->fresh()->connection_status);
        Http::assertNothingSent();
    }

    public function test_confirmed_booking_debits_once_and_keeps_security_reserve(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB123']]]);
        $booking = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame('booked', $booking->status);
        $this->assertSame('AWB123', $booking->tracking_number);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertSame(55000, app(WalletService::class)->available($agent->wallet->fresh()));
        app(BookingService::class)->book($agent, $this->data());
        $this->assertSame(1, Shipment::count());
        $this->assertSame(4, WalletTransaction::count());
        Http::assertSentCount(5);
    }

    public function test_production_manifest_targets_production_with_the_saved_order_reference(): void
    {
        [$agent, $provider, $location] = $this->setupCourier();
        $provider->update(['environment' => 'production']);
        $location->update(['external_id' => 'Om sai mobile-ZUP-3']);
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-PRODUCTION']]]);

        $shipment = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame('booked', $shipment->status);
        Http::assertSent(function (HttpRequest $request) use ($shipment, $location) {
            if ($request->url() !== 'https://track.delhivery.com/api/cmu/create.json') {
                return false;
            }

            $body = json_decode($request['data'], true);
            return $body['shipments'][0]['order'] === $shipment->reference
                && $body['pickup_location']['name'] === 'Om sai mobile-ZUP-3'
                && $body['shipments'][0]['payment_mode'] === 'Prepaid'
                && $body['shipments'][0]['seller_inv'] === 'INV-1'
                && ! array_key_exists('invoice_reference', $body['shipments'][0])
                && $body['shipments'][0]['weight'] === 500
                && $body['shipments'][0]['shipping_mode'] === 'Surface'
                && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
                && $request['format'] === 'json';
        });
    }

    public function test_payment_mode_rejection_records_only_a_fixed_safe_reason(): void
    {
        [$agent] = $this->setupCourier();
        Log::spy();
        $this->fakeCourier(['success' => false, 'rmk' => 'Invalid payment mode. Phone 9876543211 token SECRET-123']);

        $shipment = app(BookingService::class)->book($agent, $this->data());

        $this->assertSame('failed', $shipment->status);
        $this->assertSame('Delhivery rejected the payment mode.', $shipment->reconciliation_note);
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::where('type', 'debit')->count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Delhivery manifest rejected'
            && $context['reason_code'] === 'payment_mode'
            && ! str_contains(json_encode($context), 'SECRET-123')
            && ! str_contains(json_encode($context), '9876543211'))->once();
    }

    public function test_unconfirmed_manifest_package_never_books_or_debits_the_wallet(): void
    {
        [$agent] = $this->setupCourier();
        $this->actingAs($agent);

        foreach ([['status' => 'Failed'], ['refnum' => 'OTHER-ORDER'], ['status' => null]] as $index => $package) {
            $this->fakeCourier(['success' => true, 'packages' => [array_replace(['waybill' => 'AWB-UNCONFIRMED'], $package)]]);
            $data = $this->data();
            $data['idempotency_key'] = sprintf('%08d-1111-4111-8111-111111111111', $index + 1);
            $this->post(route('agent.book-parcel.store'), $data)
                ->assertRedirect(route('agent.shipments'))
                ->assertSessionHas('error')
                ->assertSessionMissing('status');
        }

        $this->assertSame(3, Shipment::where('status', 'needs_reconciliation')->whereNull('tracking_number')->count());
        $this->assertSame(45000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::whereIn('type', ['debit', 'release'])->count());
        $this->get(route('agent.dashboard'))->assertOk()->assertViewHas('stats', fn ($stats) => $stats['total'] === 0);
    }

    public function test_http_200_without_confirmation_keeps_hold_and_logs_only_safe_response_shape(): void
    {
        [$agent] = $this->setupCourier();
        Log::spy();
        $this->fakeCourier(['success' => false, 'rmk' => 'Unrecognized provider response PRIVATE-CUSTOMER']);
        $shipment = app(BookingService::class)->book($agent, $this->data());

        $this->assertSame('needs_reconciliation', $shipment->status);
        $this->assertNull($shipment->tracking_number);
        $this->assertStringNotContainsString('PRIVATE-CUSTOMER', $shipment->reconciliation_note);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Delhivery manifest outcome uncertain'
            && $context['shipment_id'] === $shipment->id && $context['http_status'] === 200
            && $context['reason_code'] === null && $context['response_shape'] === 'json_object'
            && $context['success_type'] === 'bool' && $context['packages_present'] === false
            && $context['response_success'] === false && $context['package_success'] === false
            && $context['reference_matches'] === false && $context['awb_present'] === false
            && ! str_contains(json_encode($context), 'PRIVATE-CUSTOMER'))->once();
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::whereIn('type', ['release', 'debit'])->count());
    }

    public function test_http_200_non_json_response_is_uncertain_and_safe_to_log(): void
    {
        [$agent] = $this->setupCourier();
        Log::spy();
        $this->fakeCourier('<html>PRIVATE-CUSTOMER</html>');
        $shipment = app(BookingService::class)->book($agent, $this->data());

        $this->assertSame('needs_reconciliation', $shipment->status);
        $this->assertNull($shipment->tracking_number);
        $this->assertStringNotContainsString('PRIVATE-CUSTOMER', $shipment->reconciliation_note);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Delhivery manifest outcome uncertain'
            && $context['shipment_id'] === $shipment->id && $context['http_status'] === 200
            && $context['reason_code'] === null && $context['response_shape'] === 'invalid_or_scalar_json'
            && $context['success_type'] === 'missing' && $context['packages_present'] === false
            && $context['response_success'] === false && $context['package_success'] === false
            && $context['reference_matches'] === false && $context['awb_present'] === false
            && ! str_contains(json_encode($context), 'PRIVATE-CUSTOMER'))->once();
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::whereIn('type', ['release', 'debit'])->count());
    }

    public function test_unconfirmed_pickup_request_is_not_shown_as_success(): void
    {
        [$agent] = $this->setupCourier();
        Http::fake(['*/fm/request/new/' => Http::response(['success' => false])]);

        $this->actingAs($agent)->post(route('agent.pickup-request.store'), [
            'requested_date' => now()->addDay()->toDateString(),
            'requested_time' => '14:00',
            'package_count' => 1,
        ])->assertRedirect()->assertSessionHas('error')->assertSessionMissing('status');

        $this->assertDatabaseHas('pickup_requests', ['user_id' => $agent->id, 'status' => 'needs_reconciliation', 'external_id' => null]);
    }

    public function test_pickup_time_is_validated_in_india_time_before_any_courier_call(): void
    {
        [$agent, , $location] = $this->setupCourier();
        $location->update(['external_id' => 'Om sai mobile-ZUP-3']);
        $this->travelTo(CarbonImmutable::parse('2026-12-26 14:57:10', 'Asia/Kolkata'));
        config()->set('app.timezone', 'UTC');
        $this->fakeCourier(['success' => false]);
        $this->actingAs($agent);

        foreach (['14:57', '15:57'] as $time) {
            $this->post(route('agent.pickup-request.store'), [
                'requested_date' => '2026-12-26', 'requested_time' => $time, 'package_count' => 1,
            ])->assertSessionHasErrors('requested_time');
        }
        $this->post(route('agent.pickup-request.store'), [
            'requested_date' => '2027-01-03', 'requested_time' => '16:00', 'package_count' => 1,
        ])->assertSessionHasErrors('requested_date');
        $this->assertDatabaseCount('pickup_requests', 0);
        Http::assertNothingSent();

        $this->post(route('agent.pickup-request.store'), [
            'requested_date' => '2026-12-26', 'requested_time' => '16:00', 'package_count' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertDatabaseHas('pickup_requests', ['requested_date' => '2026-12-26', 'requested_time' => '16:00', 'status' => 'scheduled']);
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/fm/request/new/')
            && $request['pickup_date'] === '2026-12-26' && $request['pickup_time'] === '16:00:00'
            && $request['pickup_location'] === 'Om sai mobile-ZUP-3');
        $this->travelBack();
    }

    public function test_pickup_form_warns_until_its_warehouse_has_a_confirmed_awb(): void
    {
        [$agent, $provider, $location] = $this->setupCourier();
        $this->actingAs($agent)->get(route('agent.pickup-request'))->assertOk()
            ->assertSee('No confirmed AWB is saved for this pickup warehouse')
            ->assertSee('Asia/Kolkata');

        Shipment::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id,
            'courier_pickup_location_id' => $location->id, 'reference' => 'TEST-CONFIRMED-1',
            'direction' => 'outward', 'status' => 'booked', 'tracking_number' => 'AWB-CONFIRMED-1',
            'recipient_name' => 'Recipient']);
        $this->get(route('agent.pickup-request'))->assertOk()
            ->assertDontSee('No confirmed AWB is saved for this pickup warehouse');
    }

    public function test_agent_margin_is_persisted_without_affecting_wallet_or_exposing_admin_costs(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-MARGIN']]]);
        $data = $this->data() + ['agent_commission_paise' => 2001, 'quoted_amount_paise' => 1, 'retail_charge_paise' => 1];
        $shipment = app(BookingService::class)->book($agent, $data);
        $this->assertSame(15000, (int) $shipment->quoted_amount_paise);
        $this->assertSame(2001, (int) $shipment->agent_commission_paise);
        $this->assertSame(17001, (int) $shipment->retail_charge_paise);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $this->actingAs($agent)->get(route('agent.shipments'))->assertOk()->assertSee('170.01')->assertDontSee('Courier cost:')->assertDontSee('Admin commission:');
        $csv = $this->get(route('agent.reports.export', ['format' => 'csv', 'period' => 'daily']))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Admin commission paise', $csv);
        $this->assertStringNotContainsString('Courier cost paise', $csv);
        $this->assertStringContainsString('Courier Rate (Wallet Deduction) paise', $csv);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'status' => 'active']))->get(route('admin.parcels'))->assertOk()->assertSee('Courier cost:')->assertSee('Admin commission:');
    }

    public function test_zero_margin_and_insufficient_wallet_keep_prices_and_ledger_intact(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-ZERO']]]);
        $shipment = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame(0, (int) $shipment->agent_commission_paise);
        $this->assertSame(15000, (int) $shipment->retail_charge_paise);
        app(WalletService::class)->apply($agent->wallet, 'debit', 55000, 'prior-charge');
        $data = $this->data();
        $data['idempotency_key'] = '22222222-2222-4222-8222-222222222222';
        try {
            app(BookingService::class)->book($agent, $data);
            $this->fail('Booking should require available funds.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('wallet', $e->errors());
        }
        $this->assertSame(1, Shipment::count());
    }

    public function test_admin_cancellation_confirms_with_delhivery_without_refunding_wallet_charge(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'AWB-CANCEL-1']]]);
        $shipment = app(BookingService::class)->book($agent, $this->data());
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('admin.parcels.cancel', $shipment))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('cancelled', $shipment->fresh()->status);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shipment.cancelled', 'subject_id' => $shipment->id]);
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), '/api/p/edit') && $request->data() === ['waybill' => 'AWB-CANCEL-1', 'cancellation' => 'true']);

        $this->actingAs($admin)
            ->post(route('admin.parcels.cancel', $shipment))
            ->assertRedirect()
            ->assertSessionHasErrors('shipment');
        $this->assertSame(6, Http::recorded()->count());
    }

    public function test_uncertain_response_keeps_hold_until_confirmed_failure_releases_it(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => false, 'rmk' => 'Package might be saved']);
        $booking = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame('needs_reconciliation', $booking->status);
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(55000, app(WalletService::class)->available($agent->wallet->fresh()));
        app(BookingService::class)->book($agent, $this->data());
        $this->assertSame(1, Shipment::count());
        app(BookingService::class)->settle($booking, 'failed');
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(70000, app(WalletService::class)->available($agent->wallet->fresh()));
        $this->assertSame(100000, (int) $agent->wallet->fresh()->balance_paise);
    }

    public function test_explicit_manifest_rejection_is_safely_shown_and_releases_only_its_hold(): void
    {
        [$agent] = $this->setupCourier();
        Log::spy();
        $this->fakeCourier(['success' => false, 'rmk' => 'ClientWarehouse matching query does not exist. Customer phone 9876543211 token SECRET-123']);

        $response = $this->actingAs($agent)->post(route('agent.book-parcel.store'), $this->data())
            ->assertRedirect(route('agent.shipments'))->assertSessionHas('error');
        $shipment = Shipment::firstOrFail();
        $this->assertSame('failed', $shipment->status);
        $this->assertNull($shipment->tracking_number);
        $this->assertStringContainsString('pickup warehouse', $shipment->reconciliation_note);
        $this->assertStringNotContainsString('9876543211', $shipment->reconciliation_note);
        $response->assertSessionHas('error', fn ($error) => ! str_contains($error, 'SECRET-123'));
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::where('type', 'debit')->count());
        $this->assertSame(1, WalletTransaction::where('type', 'release')->count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Delhivery manifest rejected'
            && $context['reason_code'] === 'warehouse' && ! str_contains(json_encode($context), 'SECRET-123'))->once();
        $this->get(route('agent.shipments'))->assertSee('Delhivery rejected the pickup warehouse')->assertDontSee('SECRET-123');
    }

    public function test_manifest_timeout_stays_uncertain_and_retains_wallet_hold(): void
    {
        [$agent] = $this->setupCourier();
        Http::fake(function (HttpRequest $request) {
            if (str_contains($request->url(), '/pin-codes/')) {
                return Http::response(['delivery_codes' => [['postal_code' => ['pin' => $request['filter_codes'], 'pre_paid' => 'Y']]]]);
            }
            if (str_contains($request->url(), '/invoice/charges/')) {
                return Http::response(['total_amount' => '100.00']);
            }
            throw new ConnectionException('Simulated timeout');
        });

        $shipment = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame('needs_reconciliation', $shipment->status);
        $this->assertNull($shipment->tracking_number);
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::whereIn('type', ['debit', 'release'])->count());
    }

    public function test_unrecognized_http_400_does_not_prove_remote_failure(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['error' => 'Unrecognized response'], 400);

        $shipment = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame('needs_reconciliation', $shipment->status);
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(0, WalletTransaction::whereIn('type', ['debit', 'release'])->count());
    }

    public function test_pickup_rejection_and_timeout_have_distinct_safe_outcomes(): void
    {
        [$agent] = $this->setupCourier();
        Http::fake(['*/fm/request/new/' => Http::response(['error' => 'Wrong/Inactive center for this warehouse. Phone 9876543211'], 400)]);
        $first = app(PickupRequestService::class)->request($agent, ['requested_date' => now()->addDay()->toDateString(), 'requested_time' => '14:00', 'package_count' => 1]);
        $this->assertSame('failed', $first->status);
        $this->assertNull($first->active_key);
        $this->assertStringContainsString('pickup warehouse', $first->reconciliation_note);
        $this->assertStringNotContainsString('9876543211', $first->reconciliation_note);

        Http::fake(fn () => throw new ConnectionException('Simulated timeout'));
        $second = app(PickupRequestService::class)->request($agent, ['requested_date' => now()->addDays(2)->toDateString(), 'requested_time' => '14:00', 'package_count' => 1]);
        $this->assertSame('needs_reconciliation', $second->status);
        $this->assertNotNull($second->active_key);
        $this->assertStringContainsString('could not be confirmed', $second->reconciliation_note);
        $this->actingAs($agent)->get(route('agent.pickup-request'))->assertSee($first->reconciliation_note)->assertSee($second->reconciliation_note);
    }

    public function test_admin_confirmation_of_uncertain_booking_debits_once(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => false, 'rmk' => 'Package might be saved']);
        $booking = app(BookingService::class)->book($agent, $this->data());
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        app(BookingService::class)->settle($booking, 'booked', 'AWB-RECONCILED');
        app(BookingService::class)->settle($booking, 'booked', 'AWB-RECONCILED');
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(4, WalletTransaction::count());
    }

    public function test_unserviceable_or_insufficient_wallet_never_manifests(): void
    {
        [$agent] = $this->setupCourier();
        Http::fake(['*/pin-codes/*' => Http::response(['delivery_codes' => []])]);
        try {
            app(BookingService::class)->book($agent, $this->data());
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertSame(0, Shipment::count());
        }
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
    }

    public function test_insufficient_balance_blocks_manifestation_without_a_hold(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'NOPE']]]);
        app(WalletService::class)->apply($agent->wallet, 'debit', 70000, 'prior-booking');
        try {
            app(BookingService::class)->book($agent, $this->data());
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertSame(0, Shipment::count());
        }
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        Http::assertSentCount(4);
    }

    public function test_pickup_registration_and_duplicate_request_controls(): void
    {
        [$agent,$provider,$location] = $this->setupCourier();
        $this->fakeCourier(['success' => false]);
        $location->update(['status' => 'failed', 'external_id' => null]);
        $registered = app(PickupLocationService::class)->register($location);
        $this->assertSame('registered', $registered->status);
        $this->assertSame('Shop-ZUP-'.$location->id, $registered->external_id);
        $data = ['requested_date' => now()->addDay()->toDateString(), 'requested_time' => '10:00', 'package_count' => 2];
        $pickup = app(PickupRequestService::class)->request($agent, $data);
        $this->assertSame('scheduled', $pickup->status);
        $this->assertSame('PUR-EXT-1', $pickup->external_id);
        try {
            app(PickupRequestService::class)->request($agent, $data);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertSame(1, PickupRequest::count());
        }
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->post(route('admin.pickup-requests.resolve', $pickup), ['status' => 'completed'])->assertRedirect();
        $this->assertNull($pickup->fresh()->active_key);
        app(PickupRequestService::class)->request($agent, $data);
        $this->assertSame(2, PickupRequest::count());
    }

    public function test_admin_can_create_and_edit_a_business_pickup_location_without_registering_it(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'enabled' => false, 'environment' => 'sandbox']);
        $data = ['name' => 'OM SAI MOBILE', 'contact_person' => 'Subhash Kumar', 'phone' => '9892318774', 'email' => 'pickup@example.test', 'address' => 'Tathawade Chowk', 'city' => 'Pimpri-Chinchwad', 'state' => 'Maharashtra', 'pincode' => '411103'];

        $this->actingAs($admin)->post(route('admin.pickup-locations.store'), $data)->assertRedirect();
        $location = CourierPickupLocation::firstOrFail();
        $this->assertNull($location->user_id);
        $this->assertSame('not_registered', $location->status);

        $this->actingAs($admin)->patch(route('admin.pickup-locations.update', $location), array_merge($data, ['name' => 'OM SAI MOBILE UPDATED']))->assertRedirect();
        $this->assertSame('OM SAI MOBILE UPDATED', $location->fresh()->name);
        $this->actingAs($admin)->post(route('admin.pickup-locations.store'), array_merge($data, ['name' => 'OM SAI MOBILE UPDATED']))->assertSessionHasErrors('name');
    }

    public function test_agent_booking_form_lists_registered_business_pickups(): void
    {
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'Agent Shop', 'shop_address' => 'Main Road', 'city' => 'Pimpri', 'state' => 'Maharashtra', 'pincode' => '411103']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'enabled' => true, 'api_token' => 'test-token', 'client_name' => 'CLIENT', 'environment' => 'sandbox']);
        CourierPickupLocation::create(['courier_provider_id' => $provider->id, 'status' => 'registered', 'name' => 'Business Hub', 'contact_person' => 'Contact', 'phone' => '9892318774', 'email' => 'hub@example.test', 'address' => 'Hub Road', 'city' => 'Pimpri', 'state' => 'Maharashtra', 'pincode' => '411103', 'external_id' => 'Business Hub']);

        $this->actingAs($agent)->get(route('agent.book-parcel'))->assertOk()->assertSee('Business Hub')->assertSee('Origin pincode:');
    }

    public function test_agent_cannot_resolve_uncertain_booking_and_admin_can(): void
    {
        [$agent] = $this->setupCourier();
        $this->fakeCourier(['success' => false, 'rmk' => 'Package might be saved']);
        $booking = app(BookingService::class)->book($agent, $this->data());
        $this->actingAs($agent)->post(route('admin.parcels.reconcile', $booking), ['outcome' => 'failed'])->assertForbidden();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->post(route('admin.parcels.reconcile', $booking), ['outcome' => 'failed'])->assertRedirect();
        $this->assertSame('failed', $booking->fresh()->status);
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
    }

    public function test_mutations_are_disabled_without_explicit_flag(): void
    {
        [$agent] = $this->setupCourier();
        config()->set('services.delhivery.mutations_enabled', false);
        $this->fakeCourier(['success' => true, 'packages' => [['waybill' => 'x']]]);
        $this->expectException(ValidationException::class);
        app(BookingService::class)->book($agent, $this->data());
    }
}
