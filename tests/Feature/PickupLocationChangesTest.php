<?php

namespace Tests\Feature;

use App\Jobs\UpdateDelhiveryWarehouse;
use App\Models\AgentProfile;
use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\PickupLocationChange;
use App\Models\User;
use App\Services\Courier\PickupLocationChangeService;
use App\Services\Courier\PickupLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PickupLocationChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;
    private User $admin;
    private CourierPickupLocation $location;
    private array $proposed = ['address' => 'New Shop Road', 'phone' => '9123456789', 'pincode' => '400001'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.delhivery.mutations_enabled' => true, 'services.delhivery.warehouse_updates_enabled' => true]);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery', 'enabled' => true, 'environment' => 'sandbox', 'api_token' => 'private-test-token']);
        $this->agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'mobile' => '9876543210']);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        AgentProfile::create(['user_id' => $this->agent->id, 'shop_name' => 'Test Shop', 'shop_address' => 'Old Shop Road', 'city' => 'Delhi', 'state' => 'Delhi', 'pincode' => '110001']);
        $this->location = app(PickupLocationService::class)->ensure($this->agent, $provider);
        $this->location->update(['status' => 'registered', 'external_id' => 'existing-warehouse', 'warehouse_name' => 'existing-warehouse', 'registered_at' => now()]);
    }

    private function submit(): PickupLocationChange
    {
        $this->actingAs($this->agent)->post(route('agent.shop-changes.store', $this->location), $this->proposed)->assertRedirect()->assertSessionHasNoErrors();
        return PickupLocationChange::latest('id')->firstOrFail();
    }

    private function approve(PickupLocationChange $change): void
    {
        $this->actingAs($this->admin)->post(route('admin.shop-changes.review', $change), ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function runSync(PickupLocationChange $change): void
    {
        (new UpdateDelhiveryWarehouse($change->id))->handle(app(PickupLocationChangeService::class));
    }

    public function test_submission_notifies_admin_and_preserves_details_until_confirmed_update(): void
    {
        Http::fake(['*/clientwarehouse/edit/' => fn ($request) => Http::response(['success' => true, 'data' => ['name' => $request['name'], 'address' => $request['address'], 'pincode' => (int) $request['pin'], 'phone' => (int) $request['phone']]])]);
        $change = $this->submit();
        $this->assertSame('Old Shop Road', $this->location->fresh()->address);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('1 shop change request(s)');
        $this->get(route('admin.shop-changes'))->assertOk()->assertSee('Old Shop Road')->assertSee('New Shop Road')->assertSee('Previous registered details');
        $this->approve($change);
        $this->assertSame('Old Shop Road', $this->location->fresh()->address);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->runSync($change);
        $this->assertSame('applied', $change->fresh()->status);
        $this->assertSame($this->proposed, $this->location->fresh()->only(['address', 'phone', 'pincode']));
        $this->assertSame('existing-warehouse', $this->location->fresh()->external_id);
        $this->assertSame('9876543210', $this->agent->fresh()->mobile);
        $this->assertSame('New Shop Road', $this->agent->profile->fresh()->shop_address);
        $this->assertSame('400001', $this->agent->profile->fresh()->pincode);
        $this->assertDatabaseCount('courier_pickup_locations', 1);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), 'staging-express.delhivery.com/api/backend/clientwarehouse/edit/') && $request['name'] === 'existing-warehouse' && $request['registered_name'] === 'existing-warehouse' && $request['pin'] === '400001');
        $this->assertDatabaseHas('audit_logs', ['action' => 'pickup_change.applied', 'subject_id' => $change->id]);
        $this->actingAs($this->agent)->get(route('agent.shop-changes'))->assertOk()->assertSee('New Shop Road')->assertSee('Change history');
    }

    public function test_validation_ownership_and_duplicate_submission_and_approval_are_enforced(): void
    {
        Http::fake();
        $this->actingAs($this->agent)->post(route('agent.shop-changes.store', $this->location), ['address' => 'Changed', 'phone' => '123', 'pincode' => '012345'])->assertSessionHasErrors(['phone', 'pincode']);
        $this->post(route('agent.shop-changes.store', $this->location), $this->location->only(['address', 'phone', 'pincode']))->assertSessionHasErrors('shop');
        $other = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $this->actingAs($other)->post(route('agent.shop-changes.store', $this->location), $this->proposed)->assertForbidden();
        $change = $this->submit();
        $this->post(route('agent.shop-changes.store', $this->location), $this->proposed)->assertSessionHasErrors('shop');
        $this->actingAs($other)->get(route('agent.shop-changes'))->assertDontSee('New Shop Road');
        $this->post(route('admin.shop-changes.review', $change), ['decision' => 'approve'])->assertForbidden();
        $this->approve($change);
        $this->post(route('admin.shop-changes.review', $change), ['decision' => 'approve'])->assertSessionHasErrors('shop');
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('pickup_location_changes', 1);
        Http::assertNothingSent();
    }

    public function test_rejection_preserves_registered_details_and_allows_new_request(): void
    {
        Http::fake();
        $change = $this->submit();
        $this->actingAs($this->admin)->post(route('admin.shop-changes.review', $change), ['decision' => 'reject', 'note' => 'Please verify the address.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $change->fresh()->status);
        $this->assertNull($change->fresh()->active_location_id);
        $this->assertSame('Old Shop Road', $this->location->fresh()->address);
        $this->submit();
        $this->assertDatabaseCount('pickup_location_changes', 2);
        Http::assertNothingSent();
    }

    public static function failureResponses(): array
    {
        return [
            'invalid pincode' => [['success' => false, 'error' => 'Pincode does not exist. private-test-token'], 400, 'pincode'],
            'invalid phone' => [['success' => false, 'error' => ['phone' => ['Invalid number']]], 400, 'phone'],
            'unsupported endpoint' => [['message' => 'Not found'], 404, 'warehouse'],
            'server error with credentials' => [['message' => 'secret private-test-token'], 500, 'warehouse'],
            'duplicate' => [['success' => false, 'error' => 'Warehouse already exists'], 409, 'duplicate'],
            'malformed success' => [['success' => true, 'data' => ['name' => 'other-warehouse']], 200, 'warehouse'],
            'partial success' => [['success' => true, 'data' => ['name' => 'existing-warehouse', 'address' => 'Old Shop Road']], 200, 'warehouse'],
        ];
    }

    #[DataProvider('failureResponses')]
    public function test_update_failures_require_manual_reconciliation_without_retry_or_creation(array $body, int $status, string $unused): void
    {
        Http::fake(['*/clientwarehouse/edit/' => Http::response($body, $status)]);
        $change = $this->submit();
        $this->approve($change);
        $this->runSync($change);
        $this->runSync($change);
        $this->assertSame('needs_reconciliation', $change->fresh()->status);
        $this->assertSame('Old Shop Road', $this->location->fresh()->address);
        $this->get(route('admin.shop-changes'))->assertOk()->assertSee('Manual reconciliation')->assertDontSee('private-test-token');
        $this->assertStringNotContainsString('private-test-token', $change->fresh()->last_error);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/create/'));
    }

    public function test_timeout_and_interrupted_worker_do_not_repeat_updates_and_require_verification(): void
    {
        Http::fake(['*/clientwarehouse/edit/' => Http::failedConnection()]);
        $change = $this->submit();
        $this->approve($change);
        $this->runSync($change);
        $this->assertSame('needs_reconciliation', $change->fresh()->status);
        $change->update(['status' => 'syncing', 'sync_started_at' => now()]);
        $payload = ['outcome' => 'updated', 'warehouse_name' => 'existing-warehouse', 'note' => 'Verified with account support, reference TEST-42.', 'verified' => '1'];
        $this->post(route('admin.shop-changes.reconcile', $change), $payload)->assertSessionHasErrors('shop');
        $this->travel(3)->minutes();
        $this->runSync($change);
        $this->post(route('admin.shop-changes.reconcile', $change), array_replace($payload, ['warehouse_name' => 'replacement']))->assertSessionHasErrors('warehouse_name');
        $this->post(route('admin.shop-changes.reconcile', $change), array_replace($payload, ['verified' => '0']))->assertSessionHasErrors('verified');
        $this->post(route('admin.shop-changes.reconcile', $change), $payload)->assertSessionHasNoErrors();
        $this->assertSame('reconciled', $change->fresh()->status);
        $this->assertSame($this->proposed, $this->location->fresh()->only(['address', 'phone', 'pincode']));
        $this->assertDatabaseHas('audit_logs', ['action' => 'pickup_change.manually_updated', 'actor_id' => $this->admin->id]);
    }

    public function test_disabled_mutations_and_unsupported_account_make_no_http_calls(): void
    {
        Http::fake();
        foreach (['services.delhivery.mutations_enabled', 'services.delhivery.warehouse_updates_enabled'] as $flag) {
            config([$flag => false]);
            $change = $this->submit();
            $this->approve($change);
            $this->runSync($change);
            $this->assertSame('needs_reconciliation', $change->fresh()->status);
            $this->assertSame('Old Shop Road', $this->location->fresh()->address);
            $this->post(route('admin.shop-changes.reconcile', $change), ['outcome' => 'unchanged', 'warehouse_name' => 'existing-warehouse', 'note' => 'Confirmed original details remain in Delhivery.', 'verified' => '1'])->assertSessionHasNoErrors();
            $this->assertSame('closed_unchanged', $change->fresh()->status);
            config([$flag => true]);
        }
        Http::assertNothingSent();
    }

    public function test_registration_rejections_are_safe_and_edit_retry_controls_remain_available(): void
    {
        $this->location->update(['status' => 'not_registered', 'external_id' => null]);
        Http::fake(['*/clientwarehouse/create/' => Http::sequence()->push(['success' => false, 'error' => ['pincode' => ['Invalid pincode'], 'debug' => 'private-test-token <script>secret</script>']], 400)->push(['success' => true, 'data' => ['name' => 'existing-warehouse']])]);
        app(PickupLocationService::class)->register($this->location);
        $this->assertSame('failed', $this->location->fresh()->status);
        $this->actingAs($this->admin)->get(route('admin.pickup-locations'))->assertOk()->assertSee('rejected the pincode')->assertSee('Edit details')->assertSee('Retry registration')->assertDontSee('private-test-token')->assertDontSee('<script>secret</script>', false);
        $data = $this->location->fresh()->only(['user_id', 'name', 'contact_person', 'phone', 'email', 'address', 'city', 'state', 'pincode']);
        $this->patch(route('admin.pickup-locations.update', $this->location), array_replace($data, ['phone' => '123', 'pincode' => '000000']))->assertSessionHasErrors(['phone', 'pincode']);
        $this->patch(route('admin.pickup-locations.update', $this->location), array_replace($data, ['pincode' => '400001']))->assertSessionHasNoErrors();
        $this->post(route('admin.pickup-locations.register', $this->location))->assertSessionHasNoErrors();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->assertSame('registered', $this->location->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_duplicate_registration_requires_reconciliation_and_cannot_be_retried(): void
    {
        $this->location->update(['status' => 'failed', 'external_id' => null]);
        Http::fake(['*/clientwarehouse/create/' => Http::response(['success' => false, 'error' => 'Warehouse already exists private-test-token'], 409)]);
        app(PickupLocationService::class)->register($this->location);
        $this->assertSame('needs_reconciliation', $this->location->fresh()->status);
        $this->actingAs($this->admin)->get(route('admin.pickup-locations'))->assertSee('Verify')->assertDontSee('Retry registration')->assertDontSee('private-test-token');
        $this->post(route('admin.pickup-locations.register', $this->location))->assertRedirect();
        app(PickupLocationService::class)->register($this->location);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(1);
    }
}
