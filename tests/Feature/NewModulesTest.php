<?php

namespace Tests\Feature;

use App\Models\CommissionSetting;
use App\Models\CourierProvider;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_permissions_and_support_workflow_are_enforced(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Support Desk', 'email' => 'support@example.test', 'mobile' => '9000000011', 'role' => 'support_ndr',
            'permissions' => ['support.manage'], 'password' => 'Pass1234', 'password_confirmation' => 'Pass1234',
        ])->assertRedirect();
        $staff = User::where('email', 'support@example.test')->firstOrFail();
        $this->assertSame('9000000011', $staff->mobile);
        $this->actingAs($staff)->get(route('admin.support'))->assertOk();
        $this->actingAs($staff)->get(route('admin.calculator'))->assertForbidden();
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $this->actingAs($agent)->post(route('agent.support.store'), ['subject' => 'Need help', 'category' => 'shipment', 'message' => 'Please check AWB', 'awb' => 'AWB-1'])->assertRedirect();
        $ticket = SupportTicket::firstOrFail();
        $this->actingAs($staff)->patch(route('admin.support.update', $ticket), ['status' => 'resolved', 'admin_reply' => 'Resolved'])->assertRedirect();
        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->actingAs($staff)->get(route('admin.support.show', $ticket))->assertOk()->assertSee('Ticket information')->assertSee('Resolved');
        $this->actingAs($agent)->get(route('agent.support.show', $ticket))->assertSee('Resolved')->assertSee('Support Desk');
        $this->actingAs($agent)->post(route('agent.support.reply', $ticket), ['message' => 'Here is a follow-up.'])->assertRedirect();
        $this->actingAs($staff)->post(route('admin.support.reply', $ticket), ['message' => 'We are checking this now.'])->assertRedirect();
        $this->actingAs($staff)->patch(route('admin.support.update', $ticket), ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', $ticket->fresh()->status);
        $this->assertCount(4, $ticket->fresh()->messages);
    }

    public function test_staff_creation_allows_mobile_used_by_an_agent(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        User::factory()->create(['role' => 'agent', 'status' => 'active', 'mobile' => '9000000001']);
        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Operations Staff', 'email' => 'operations@example.test', 'mobile' => '9000000001', 'role' => 'operations',
            'password' => 'Pass1234', 'password_confirmation' => 'Pass1234',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'operations@example.test', 'mobile' => '9000000001', 'role' => 'operations']);
    }

    public function test_staff_creation_rejects_duplicate_mobile_with_another_staff_account(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        User::factory()->create(['role' => 'operations', 'status' => 'active', 'mobile' => '9000000003']);

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Duplicate Mobile', 'email' => 'duplicate-mobile@example.test', 'mobile' => '9000000003', 'role' => 'finance',
            'password' => 'Pass1234', 'password_confirmation' => 'Pass1234',
        ])->assertSessionHasErrors('mobile')->assertRedirect();
    }

    public function test_staff_creation_rejects_duplicate_email_with_validation(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        User::factory()->create(['email' => 'existing@example.test', 'role' => 'agent', 'status' => 'active']);

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Duplicate Email', 'email' => 'existing@example.test', 'mobile' => '9000000012', 'role' => 'operations',
            'password' => 'Pass1234', 'password_confirmation' => 'Pass1234',
        ])->assertRedirect()->assertSessionHasErrors(['email' => 'This email address is already registered with another account.']);

        $this->assertDatabaseMissing('users', ['mobile' => '9000000012']);
    }

    public function test_staff_edit_form_is_prefilled_and_keeps_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $staff = User::factory()->create(['name' => 'Operations Desk', 'email' => 'desk@example.test', 'mobile' => '9000000013', 'role' => 'operations', 'permissions' => ['operations.view']]);

        $this->actingAs($admin)->get(route('admin.staff', ['edit' => $staff->id]))
            ->assertOk()
            ->assertSee('Edit staff account')
            ->assertSee('value="Operations Desk"', false)
            ->assertSee('value="desk@example.test"', false)
            ->assertSee('value="9000000013"', false)
            ->assertSee('name="permissions[]" value="operations.view" checked', false);
    }

    public function test_staff_update_redirects_to_reset_create_form(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $staff = User::factory()->create(['role' => 'operations', 'status' => 'active', 'permissions' => ['operations.view']]);

        $this->actingAs($admin)->patch(route('admin.staff.update', $staff), [
            'name' => 'Updated Desk', 'email' => $staff->email, 'mobile' => '9000000014', 'role' => 'finance',
            'permissions' => ['finance.view'],
        ])->assertRedirect(route('admin.staff'))->assertSessionHas('status', 'Staff account updated.');

        $this->actingAs($admin)->get(route('admin.staff'))
            ->assertSee('Create staff account')
            ->assertDontSee('Edit staff account');
    }

    public function test_ndr_reattempt_uses_manual_fallback_and_blocks_duplicates(): void
    {
        config(['services.delhivery.mutations_enabled' => false]);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'api_token' => 'test-token', 'environment' => 'sandbox']);
        $shipment = Shipment::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'reference' => 'NDR-1', 'direction' => 'outward', 'status' => 'booked', 'tracking_number' => 'AWB-NDR-1', 'recipient_name' => 'Recipient', 'ndr_status' => 'open']);
        $this->actingAs($agent)->post(route('agent.ndr.reattempt', $shipment))->assertRedirect()->assertSessionHas('status');
        $this->assertSame('reattempt_requested', $shipment->fresh()->ndr_status);
        $this->actingAs($agent)->post(route('agent.ndr.reattempt', $shipment->fresh()))->assertSessionHasErrors('ndr');
    }

    public function test_ndr_and_rto_listings_filter_history_and_scope_agents(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'name' => 'NDR Agent']);
        $otherAgent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'name' => 'Other Agent']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'api_token' => 'test-token', 'environment' => 'sandbox']);
        $shipment = Shipment::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'reference' => 'NDR-FILTER-1', 'direction' => 'outward', 'status' => 'booked', 'tracking_number' => 'AWB-NDR-FILTER', 'recipient_name' => 'Receiver', 'destination_pincode' => '306703', 'ndr_status' => 'open', 'failure_reason' => 'Customer unavailable', 'delivery_remarks' => 'Call before delivery']);
        ShipmentEvent::create(['shipment_id' => $shipment->id, 'status' => 'ndr', 'description' => 'Customer unavailable', 'occurred_at' => now()]);
        Shipment::create(['user_id' => $otherAgent->id, 'courier_provider_id' => $provider->id, 'reference' => 'RTO-FILTER-1', 'direction' => 'outward', 'status' => 'booked', 'tracking_number' => 'AWB-RTO-FILTER', 'recipient_name' => 'Other receiver', 'rto_status' => 'initiated']);

        $this->actingAs($admin)->get(route('admin.ndr', ['awb' => 'AWB-NDR-FILTER', 'agent_id' => $agent->id, 'status' => 'open']))
            ->assertOk()
            ->assertSee('AWB-NDR-FILTER')
            ->assertSee('Customer unavailable')
            ->assertSee('Call before delivery')
            ->assertSee('Tracking history')
            ->assertDontSee('AWB-RTO-FILTER');
        $this->actingAs($agent)->get(route('agent.ndr'))->assertSee('AWB-NDR-FILTER')->assertDontSee('AWB-RTO-FILTER');
        $this->actingAs($agent)->get(route('agent.rto'))->assertDontSee('AWB-RTO-FILTER');
        $this->actingAs($otherAgent)->get(route('agent.rto'))->assertSee('AWB-RTO-FILTER')->assertDontSee('AWB-NDR-FILTER');
    }

    public function test_tracking_refresh_classifies_delhivery_ndr_without_mutating_courier(): void
    {
        config(['services.delhivery.mutations_enabled' => false]);
        Http::fake([
            '*packages/json*' => Http::response(['ShipmentData' => [[
                'Shipment' => [
                    'Status' => ['Status' => 'Undelivered', 'Instructions' => 'Customer unavailable'],
                    'NSLCode' => 'EOD-74',
                ],
            ]]]),
        ]);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'api_token' => 'read-only-token', 'environment' => 'sandbox']);
        $shipment = Shipment::create(['user_id' => $admin->id, 'courier_provider_id' => $provider->id, 'reference' => 'TRACK-1', 'direction' => 'outward', 'status' => 'booked', 'tracking_number' => 'AWB-TRACK-1', 'recipient_name' => 'Receiver']);

        $this->actingAs($admin)->post(route('admin.ndr.sync', $shipment))->assertRedirect()->assertSessionHas('status');
        $shipment = $shipment->fresh();
        $this->assertSame('open', $shipment->ndr_status);
        $this->assertSame('Undelivered · EOD-74', $shipment->latest_tracking_status);
        $this->assertSame('Customer unavailable', $shipment->delivery_remarks);
        $this->assertDatabaseHas('shipment_events', ['shipment_id' => $shipment->id, 'status' => 'open']);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), 'packages/json'));
    }

    public function test_admin_calculator_uses_read_only_delhivery_services(): void
    {
        Http::fake([
            '*pin-codes*' => Http::response(['delivery_codes' => [['postal_code' => ['pin' => '110001', 'pre_paid' => 'Y', 'remarks' => '']]]]),
            '*invoice/charges*' => Http::response(['total_amount' => '125.00']),
        ]);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'api_token' => 'read-only-token', 'environment' => 'production']);
        CommissionSetting::create(['courier_provider_id' => $provider->id, 'type' => 'fixed', 'fixed_paise' => 2500]);
        $this->actingAs($admin)->post(route('admin.calculator'), ['origin' => '110001', 'destination' => '110001', 'weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10, 'payment_mode' => 'Pre-paid'])->assertOk()->assertSee('Final shipping price')->assertSee('Origin')->assertSee('110001')->assertSee('500 grams');
        Http::assertSentCount(3);
    }

    public function test_new_module_navigation_is_available_to_admins_and_agents(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('Support Tickets')->assertSee('NDR Management')->assertSee('RTO Management');
        $this->actingAs($agent)->get(route('agent.dashboard'))->assertSee('Support Tickets')->assertSee('NDR Management')->assertSee('RTO Management');
        $this->actingAs($admin)->get(route('admin.support'))->assertOk();
        $this->actingAs($admin)->get(route('admin.ndr'))->assertOk();
        $this->actingAs($admin)->get(route('admin.rto'))->assertOk();
    }

    public function test_completed_recharge_has_downloadable_pdf_receipt(): void
    {
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $payment = PaymentTransaction::create(['user_id' => $agent->id, 'reference' => 'PAY-RECEIPT-1', 'status' => 'completed', 'amount_paise' => 50000, 'external_id' => 'pay_test_1']);
        $this->actingAs($agent)->get(route('agent.wallet.recharge.receipt', $payment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
