<?php

namespace Tests\Feature;

use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhaseFiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_export_only_confirmed_transactions_and_isolate_agents(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        foreach ([$agent, $other] as $user) {
            $shipment = Shipment::create(['user_id' => $user->id, 'reference' => 'BOOKING-REPORT-'.$user->id, 'direction' => 'outward', 'status' => 'booked', 'recipient_name' => 'Customer', 'base_rate_paise' => 10000, 'commission_paise' => 2000, 'quoted_amount_paise' => 12000, 'retail_charge_paise' => 15000]);
            $shipment->events()->create(['status' => 'booked', 'occurred_at' => now()]);
            PaymentTransaction::create(['user_id' => $user->id, 'reference' => 'P'.$user->id, 'status' => 'completed', 'amount_paise' => 50000, 'method' => 'razorpay']);
        }
        Shipment::create(['user_id' => $agent->id, 'reference' => 'UNCONFIRMED', 'direction' => 'outward', 'status' => 'reserved', 'recipient_name' => 'Customer', 'base_rate_paise' => 99999, 'commission_paise' => 99999, 'quoted_amount_paise' => 99999]);
        PaymentTransaction::create(['user_id' => $agent->id, 'reference' => 'PENDING', 'status' => 'pending', 'amount_paise' => 90000, 'method' => 'razorpay']);
        $this->actingAs($agent)->get(route('agent.reports'))->assertOk()->assertSee('BOOKING-REPORT-'.$agent->id)->assertDontSee('BOOKING-REPORT-'.$other->id)->assertDontSee('UNCONFIRMED')->assertDontSee('PENDING');
        $csv = $this->get(route('agent.reports.export', ['format' => 'csv', 'agent_id' => $other->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('BOOKING-REPORT-'.$agent->id, $csv);
        $this->assertStringNotContainsString('BOOKING-REPORT-'.$other->id, $csv);
        $this->get(route('admin.reports'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.reports', ['agent_id' => $agent->id]))->assertOk()->assertSee('BOOKING-REPORT-'.$agent->id)->assertDontSee('BOOKING-REPORT-'.$other->id);
        $this->get(route('admin.reports.export', ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_weight_dispute_recovery_is_ledgered_and_blocks_bookings_until_paid_and_reserve_restored(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $wallets = app(WalletService::class);
        $wallet = $wallets->ensure($agent);
        $wallets->apply($wallet, 'credit', 25000, 'initial-credit');
        $shipment = Shipment::create(['user_id' => $agent->id, 'reference' => 'BOOKED-1', 'direction' => 'outward', 'status' => 'booked', 'recipient_name' => 'Customer', 'quoted_amount_paise' => 1000]);
        $this->actingAs($agent)->post(route('admin.parcels.weight-disputes', $shipment), [])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.parcels.weight-disputes', $shipment), ['reference' => 'CASE-1', 'amount_paise' => 30000, 'reason' => 'Reweighed by courier'])->assertRedirect();
        $this->assertDatabaseHas('weight_disputes', ['reference' => 'CASE-1', 'recovered_paise' => 25000]);
        $this->assertDatabaseHas('wallet_transactions', ['type' => 'weight_dispute', 'amount_paise' => 25000]);
        $this->actingAs($agent)->get(route('agent.reports'))->assertOk()->assertViewHas('summary', fn ($summary) => $summary['weight_charges'] === 30000 && $summary['courier_cost'] === 30000);
        $this->actingAs($admin);
        $this->post(route('admin.parcels.weight-disputes', $shipment), ['reference' => 'CASE-1', 'amount_paise' => 30000, 'reason' => 'Duplicate'])->assertSessionHasErrors('reference');
        try { $wallets->apply($wallet, 'hold', 1, 'blocked-hold'); $this->fail('Booking hold should be blocked'); } catch (ValidationException $e) {}
        $wallets->apply($wallet, 'credit', 30000, 'recharge');
        $this->assertDatabaseHas('weight_disputes', ['reference' => 'CASE-1', 'recovered_paise' => 30000]);
        $this->assertSame(5000, $wallets->available($wallet->fresh()));
        $wallets->apply($wallet, 'hold', 1000, 'new-hold');
        $this->assertSame(2, WalletTransaction::where('type', 'weight_dispute')->count());
    }
}
