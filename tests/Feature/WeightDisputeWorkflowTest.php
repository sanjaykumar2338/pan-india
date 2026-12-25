<?php

namespace Tests\Feature;

use App\Models\Shipment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WeightDispute;
use App\Notifications\WeightDisputeNotice;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WeightDisputeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(int $balance = 100000): array
    {
        Notification::fake();
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        if ($balance) app(WalletService::class)->apply($agent->wallet, 'credit', $balance, 'opening');
        $shipment = Shipment::create(['user_id' => $agent->id, 'reference' => 'BOOKED-1', 'tracking_number' => 'AWB-1', 'direction' => 'outward', 'status' => 'booked', 'recipient_name' => 'Customer', 'quoted_amount_paise' => 1000]);
        return [$admin, $agent, $shipment];
    }

    private function input(): array
    {
        return ['awb' => 'AWB-1', 'reference' => 'CASE-1', 'revised_weight_grams' => 1700, 'amount_paise' => 15000, 'reason' => 'Courier reweigh'];
    }

    public function test_awb_owner_hold_duplicate_and_insufficient_balance(): void
    {
        [$admin, $agent, $shipment] = $this->fixture(40000);
        $this->actingAs($admin)->post(route('admin.weight-disputes.by-awb'), $this->input())->assertSessionHasErrors('wallet');
        $this->assertDatabaseCount('weight_disputes', 0);
        $this->assertSame(40000, (int) $agent->wallet->fresh()->balance_paise);
        app(WalletService::class)->apply($agent->wallet, 'credit', 20000, 'recharge');
        $this->post(route('admin.weight-disputes.by-awb'), $this->input())->assertSessionHasNoErrors();
        $dispute = WeightDispute::firstOrFail();
        $this->assertSame($shipment->id, $dispute->shipment_id);
        $this->assertSame(15000, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(15000, app(WalletService::class)->available($agent->wallet->fresh()));
        $this->post(route('admin.weight-disputes.by-awb'), array_replace($this->input(), ['reference' => 'CASE-2']))->assertSessionHasErrors('reference');
        $this->assertDatabaseCount('weight_disputes', 1);
        $second = Shipment::create(['user_id' => $agent->id, 'reference' => 'BOOKED-2', 'tracking_number' => 'AWB-2', 'direction' => 'outward', 'status' => 'booked', 'recipient_name' => 'Customer']);
        $this->post(route('admin.weight-disputes.by-awb'), ['awb' => $second->tracking_number, 'reference' => 'CASE-3', 'revised_weight_grams' => 2000, 'amount_paise' => 16000, 'reason' => 'Second reweigh'])->assertSessionHasErrors('wallet');
        $this->assertDatabaseCount('weight_disputes', 1);
        Notification::assertSentTo($agent, WeightDisputeNotice::class);
    }

    public function test_dispute_proof_is_private_and_approval_releases_once(): void
    {
        [$admin, $agent] = $this->fixture();
        $other = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $this->actingAs($admin)->post(route('admin.weight-disputes.by-awb'), $this->input())->assertSessionHasNoErrors();
        $dispute = WeightDispute::firstOrFail();
        $this->actingAs($other)->post(route('agent.weight-disputes.answer', $dispute), ['action' => 'accept'])->assertForbidden();
        $this->get(route('weight-disputes.proof', $dispute))->assertForbidden();
        $this->actingAs($agent)->post(route('agent.weight-disputes.answer', $dispute), ['action' => 'dispute', 'comment' => 'Bad file', 'proof' => UploadedFile::fake()->create('proof.txt', 1, 'text/plain')])->assertSessionHasErrors('proof');
        $this->assertSame('pending', $dispute->fresh()->status);
        $this->actingAs($agent)->post(route('agent.weight-disputes.answer', $dispute), ['action' => 'dispute', 'comment' => 'Measured again', 'proof' => UploadedFile::fake()->image('proof.jpg')])->assertSessionHasNoErrors();
        $dispute->refresh();
        $this->assertSame('disputed', $dispute->status);
        Storage::disk('local')->assertExists($dispute->proof_path);
        $this->get(route('weight-disputes.proof', $dispute))->assertOk();
        $this->actingAs($other)->get(route('weight-disputes.proof', $dispute))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.weight-disputes.review', $dispute), ['decision' => 'approve', 'reason' => 'Proof accepted'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(100000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertDatabaseHas('weight_disputes', ['id' => $dispute->id, 'status' => 'approved', 'review_reason' => 'Proof accepted']);
        $this->post(route('admin.weight-disputes.review', $dispute), ['decision' => 'approve', 'reason' => 'Again'])->assertSessionHasErrors('dispute');
        $this->assertSame(1, WalletTransaction::where('reference', 'weight-dispute:'.$dispute->id.':release')->count());
        Notification::assertSentTo($agent, WeightDisputeNotice::class);
    }

    public function test_rejected_dispute_settles_held_charge_once(): void
    {
        [$admin, $agent] = $this->fixture();
        $this->actingAs($admin)->post(route('admin.weight-disputes.by-awb'), $this->input())->assertSessionHasNoErrors();
        $dispute = WeightDispute::firstOrFail();
        $this->actingAs($agent)->post(route('agent.weight-disputes.answer', $dispute), ['action' => 'dispute', 'comment' => 'Please review', 'proof' => UploadedFile::fake()->image('proof.png')])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.weight-disputes.review', $dispute), ['decision' => 'reject', 'reason' => 'Courier measurement verified'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('weight_disputes', ['id' => $dispute->id, 'status' => 'settled', 'recovered_paise' => 15000]);
        $this->assertSame(85000, (int) $agent->wallet->fresh()->balance_paise);
        $this->assertSame(0, (int) $agent->wallet->fresh()->security_hold_paise);
        $this->assertSame(1, WalletTransaction::where('reference', 'weight-dispute:'.$dispute->id.':debit')->count());
    }
}
