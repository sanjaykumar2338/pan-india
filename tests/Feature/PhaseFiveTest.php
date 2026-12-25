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

    public function test_weight_dispute_holds_then_settles_only_after_agent_accepts(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $wallets = app(WalletService::class);
        $wallet = $wallets->ensure($agent);
        $wallets->apply($wallet, 'credit', 100000, 'initial-credit');
        $shipment = Shipment::create(['user_id' => $agent->id, 'reference' => 'BOOKED-1', 'tracking_number' => 'AWB-1', 'direction' => 'outward', 'status' => 'booked', 'recipient_name' => 'Customer', 'quoted_amount_paise' => 1000]);
        $data = ['reference' => 'CASE-1', 'revised_weight_grams' => 1500, 'amount_paise' => 30000, 'reason' => 'Reweighed by courier'];
        $this->actingAs($agent)->post(route('admin.parcels.weight-disputes', $shipment), $data)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.parcels.weight-disputes', $shipment), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('weight_disputes', ['reference' => 'CASE-1', 'status' => 'pending', 'recovered_paise' => 0]);
        $this->assertSame(30000, (int) $wallet->fresh()->security_hold_paise);
        $this->assertSame(40000, $wallets->available($wallet->fresh()));
        $this->post(route('admin.parcels.weight-disputes', $shipment), $data)->assertSessionHasErrors('reference');
        $dispute = \App\Models\WeightDispute::firstOrFail();
        $this->actingAs($agent)->post(route('agent.weight-disputes.answer', $dispute), ['action' => 'accept'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('weight_disputes', ['id' => $dispute->id, 'status' => 'settled', 'recovered_paise' => 30000]);
        $this->assertSame(70000, (int) $wallet->fresh()->balance_paise);
        $this->assertSame(0, (int) $wallet->fresh()->security_hold_paise);
        $this->post(route('agent.weight-disputes.answer', $dispute), ['action' => 'accept'])->assertSessionHasErrors('dispute');
        $this->assertSame(1, WalletTransaction::where('reference', 'weight-dispute:'.$dispute->id.':debit')->count());
    }
}
