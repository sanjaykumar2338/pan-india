<?php

namespace Tests\Feature;

use App\Jobs\RegisterDelhiveryWarehouse;
use App\Models\AgentProfile;
use App\Models\CommissionSetting;
use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\User;
use App\Services\Courier\BookingService;
use App\Services\Courier\PickupLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PickupLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.delhivery.mutations_enabled' => true]);
    }

    private function setupShop(string $status = 'active'): array
    {
        $provider = CourierProvider::firstOrCreate(['code' => 'delhivery'], ['name' => 'Delhivery', 'enabled' => true, 'api_token' => 'test-only', 'environment' => 'sandbox', 'client_name' => 'TEST']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => $status, 'mobile' => fake()->unique()->numerify('98########')]);
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'Test Shop', 'shop_address' => 'Shop Road', 'city' => 'Delhi', 'state' => 'Delhi', 'pincode' => '110001']);
        $location = app(PickupLocationService::class)->ensure($agent, $provider);

        return [$agent, $provider, $location];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
    }

    private function quoteData(): array
    {
        return ['destination_pincode' => '400001', 'weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10];
    }

    public function test_signup_creates_local_details_without_external_registration(): void
    {
        Http::fake();
        Storage::fake('local');
        $this->post('/register', ['name' => 'New Agent', 'shop_name' => 'Signup Shop', 'email' => 'signup@example.test', 'mobile' => '9876543210', 'shop_address' => 'Shop Road', 'city' => 'Delhi', 'state' => 'Delhi', 'pincode' => '110001',
            'identity_proof' => UploadedFile::fake()->image('id.jpg'), 'address_proof' => UploadedFile::fake()->image('address.jpg'), 'shop_photograph' => UploadedFile::fake()->image('shop.jpg'), 'password' => 'LongPassword#123', 'password_confirmation' => 'LongPassword#123'])->assertRedirect(route('login'));
        $agent = User::where('email', 'signup@example.test')->firstOrFail();
        $this->assertDatabaseHas('courier_pickup_locations', ['user_id' => $agent->id, 'status' => 'not_registered', 'name' => 'Signup Shop', 'contact_person' => 'New Agent', 'pincode' => '110001']);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_approval_queues_once_and_database_worker_registers_once(): void
    {
        [$agent, , $location] = $this->setupShop('pending');
        Http::fake(['*/clientwarehouse/create/' => Http::response(['success' => true, 'data' => ['name' => 'Test Shop-ZUP-'.$location->id]])]);
        $this->actingAs($this->admin())->patch(route('admin.agent.status', $agent), ['status' => 'active'])->assertRedirect();
        $this->patch(route('admin.agent.status', $agent), ['status' => 'active'])->assertRedirect();
        $this->assertSame('queued', $location->fresh()->status);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->assertSame('registered', $location->fresh()->status);
        $this->assertSame('Test Shop-ZUP-'.$location->id, $location->fresh()->external_id);
        (new RegisterDelhiveryWarehouse($location->id))->handle(app(PickupLocationService::class));
        app(PickupLocationService::class)->register($location);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['name'] === 'Test Shop-ZUP-'.$location->id && $request['email'] === $agent->email && $request['phone'] === $agent->mobile && str_contains($request['address'], $agent->name) && $request['return_state'] === 'Delhi');
    }

    public function test_queued_registration_rechecks_approval_and_mutation_guard(): void
    {
        [$agent, , $location] = $this->setupShop();
        Http::fake();
        app(PickupLocationService::class)->queue($location);
        $agent->update(['status' => 'suspended']);
        (new RegisterDelhiveryWarehouse($location->id))->handle(app(PickupLocationService::class));
        $this->assertSame('failed', $location->fresh()->status);
        $this->assertStringContainsString('KYC', $location->fresh()->last_error);
        $agent->update(['status' => 'active']);
        config(['services.delhivery.mutations_enabled' => false]);
        app(PickupLocationService::class)->queue($location->fresh());
        (new RegisterDelhiveryWarehouse($location->id))->handle(app(PickupLocationService::class));
        $this->assertStringContainsString('mutations are disabled', $location->fresh()->last_error);
        Http::assertNothingSent();
    }

    public function test_unapproved_agents_cannot_be_queued_by_admin(): void
    {
        [, , $location] = $this->setupShop('pending');
        $this->actingAs($this->admin())->post(route('admin.pickup-locations.register', $location))->assertSessionHasErrors('pickup');
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_zero_wallet_and_pending_warehouse_can_quote_but_cannot_book(): void
    {
        [$agent, $provider, $location] = $this->setupShop();
        CommissionSetting::create(['courier_provider_id' => $provider->id, 'type' => 'fixed', 'fixed_paise' => 500]);
        Http::fake(fn ($request) => str_contains($request->url(), '/pin-codes/')
            ? Http::response(['delivery_codes' => [['postal_code' => ['pin' => $request['filter_codes'], 'pre_paid' => 'Y']]]])
            : Http::response(['total_amount' => '100.00']));
        $this->assertSame(['base_paise' => 10000, 'margin_paise' => 500, 'total_paise' => 10500], app(BookingService::class)->quote($agent, $this->quoteData()));
        $this->actingAs($agent)->get(route('agent.book-parcel'))->assertOk()->assertSee('Test Shop')->assertSee('Origin pincode: 110001');
        $this->assertSame(0, (int) $agent->wallet->balance_paise);
        try {
            app(BookingService::class)->book($agent, $this->quoteData() + ['idempotency_key' => fake()->uuid()]);
            $this->fail('Booking should require registration.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pickup_location_id', $exception->errors());
        }
        Http::assertSentCount(4);
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_selection_prefers_owned_registered_shop_and_rejects_foreign_id(): void
    {
        [$agent, $provider, $pending] = $this->setupShop();
        [$other, , $foreign] = $this->setupShop();
        $registered = $pending->replicate();
        $registered->fill(['status' => 'registered', 'external_id' => 'owned-warehouse', 'name' => 'Second Shop'])->save();
        $service = app(PickupLocationService::class);
        $this->assertSame($registered->id, $service->select($agent, $provider)->id);
        $this->assertSame($registered->id, $service->ensure($agent, $provider)->id);
        $this->actingAs($agent)->post(route('agent.book-parcel.quote'), $this->quoteData() + ['pickup_location_id' => $foreign->id])->assertSessionHasErrors('pickup_location_id');
        $this->assertSame($foreign->id, $service->select($this->admin(), $provider, $foreign->id)->id);
        Http::assertNothingSent();
    }

    public function test_failure_retry_uses_same_name_and_uncertain_outcomes_are_not_retried(): void
    {
        [, , $location] = $this->setupShop();
        Http::fakeSequence()->push(['success' => false, 'message' => 'Invalid pincode'], 400)->push(['success' => true]);
        $service = app(PickupLocationService::class);
        $this->assertSame('failed', $service->register($location)->status);
        $name = $location->fresh()->warehouse_name;
        $this->assertSame('registered', $service->register($location->fresh())->status);
        $this->assertSame($name, $location->fresh()->external_id);
        Http::assertSentCount(2);
        [, , $second] = $this->setupShop();
        Http::fake(['*' => Http::response(['message' => 'Warehouse already exists'], 409)]);
        $this->assertSame('needs_reconciliation', $service->register($second)->status);
        $service->register($second->fresh());
        $service->queue($second->fresh());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertNotSame($name, $second->fresh()->warehouse_name);
    }

    public function test_malformed_server_and_connection_failures_require_reconciliation(): void
    {
        foreach ([Http::response('not-json', 200), Http::response([], 503), Http::failedConnection()] as $response) {
            [, , $location] = $this->setupShop();
            Http::fake(['*' => $response]);
            $this->assertSame('needs_reconciliation', app(PickupLocationService::class)->register($location)->status);
        }
    }

    public function test_sync_preserves_registered_and_business_locations_and_repairs_missing_agents(): void
    {
        [$agent, $provider, $location] = $this->setupShop();
        $location->update(['status' => 'registered', 'external_id' => 'legacy-shop', 'name' => null, 'pincode' => null]);
        [$missing, , $empty] = $this->setupShop();
        $empty->delete();
        $business = CourierPickupLocation::create(['courier_provider_id' => $provider->id, 'name' => 'Business Hub', 'status' => 'registered', 'external_id' => 'business-hub']);
        $this->artisan('courier:sync-pickups', ['--queue' => true])->assertSuccessful();
        $this->artisan('courier:sync-pickups', ['--queue' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('legacy-shop', $location->fresh()->external_id);
        $this->assertSame('110001', $location->fresh()->pincode);
        $this->assertSame('business-hub', $business->fresh()->external_id);
        $this->assertDatabaseHas('courier_pickup_locations', ['user_id' => $missing->id, 'status' => 'queued']);
        Http::assertNothingSent();
    }

    public function test_interrupted_registration_requires_admin_verification_and_cannot_be_edited(): void
    {
        [, , $location] = $this->setupShop();
        $location->update(['status' => 'registering', 'warehouse_name' => 'pending-name', 'updated_at' => now()->subHour()]);
        $this->artisan('courier:sync-pickups')->assertSuccessful();
        $this->assertSame('needs_reconciliation', $location->fresh()->status);
        $this->actingAs($this->admin())->patch(route('admin.pickup-locations.update', $location), [])->assertStatus(422);
        $this->post(route('admin.pickup-locations.resolve', $location), ['outcome' => 'registered', 'external_id' => 'confirmed-existing'])->assertRedirect();
        $this->assertSame('confirmed-existing', $location->fresh()->external_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pickup_location.reconciled', 'subject_id' => $location->id]);
        Http::assertNothingSent();
    }

    public function test_booking_default_skips_pending_shop_for_authorized_registered_business_location(): void
    {
        [$agent, $provider] = $this->setupShop();
        $business = CourierPickupLocation::create(['courier_provider_id' => $provider->id, 'name' => 'Business Hub', 'status' => 'registered', 'external_id' => 'business-hub']);
        $this->assertSame($business->id, app(PickupLocationService::class)->select($agent, $provider, registeredOnly: true)->id);
        Http::assertNothingSent();
    }

    public function test_selected_location_with_missing_pin_does_not_quote_a_different_origin(): void
    {
        [$agent, , $location] = $this->setupShop();
        $location->update(['user_id' => null, 'pincode' => null]);
        $this->actingAs($agent)->post(route('agent.book-parcel.quote'), $this->quoteData() + ['pickup_location_id' => $location->id])->assertSessionHasErrors('pincode');
        Http::assertNothingSent();
    }
}
