<?php

namespace Tests\Feature;

use App\Models\AgentProfile;
use App\Models\CommissionSetting;
use App\Models\CourierProvider;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\MasterWalletLow;
use App\Services\Commission\CommissionCalculator;
use App\Services\Wallet\WalletService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WalletPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private function agent(): User
    {
        return User::factory()->create(['role' => 'agent', 'status' => 'active']);
    }

    private function razorpay(): void
    {
        config()->set('services.razorpay', ['mode' => 'test', 'key_id' => 'rzp_test_123', 'key_secret' => 'secret', 'webhook_secret' => 'hook-secret', 'live_enabled' => false]);
    }

    public function test_wallet_locks_latest_balance_and_enforces_reserve_holds_and_unique_references(): void
    {
        $a = $this->agent();
        $wallet = $a->wallet;
        $service = app(WalletService::class);
        $this->assertSame(0, $service->available($wallet));
        $service->apply($wallet, 'credit', 50000, 'credit-1');
        $this->assertSame(30000, $service->available($wallet->fresh()));
        $service->apply($wallet, 'hold', 10000, 'hold-1');
        $this->assertSame(20000, $service->available($wallet->fresh()));
        $service->apply($wallet, 'debit', 20000, 'debit-1');
        try {
            $service->apply($wallet, 'debit', 1, 'debit-2');
            $this->fail('Should reject stale-wallet overspend');
        } catch (ValidationException $e) {
            $this->assertSame(30000, (int) $wallet->fresh()->balance_paise);
        }
        $service->apply($wallet, 'release', 10000, 'release-1');
        $service->apply($wallet, 'refund', 500, 'refund-1');
        $this->assertSame(10500, $service->available($wallet->fresh()));
        try {
            $service->apply($wallet, 'credit', 500, 'credit-1');
            $this->fail('Should reject duplicate reference');
        } catch (ValidationException $e) {
            $this->assertCount(5, WalletTransaction::all());
        }
        try {
            DB::table('wallet_transactions')->where('id', 1)->update(['amount_paise' => 1]);
            $this->fail('Database should reject ledger edits');
        } catch (QueryException $e) {
            $this->assertSame(50000, (int) WalletTransaction::first()->amount_paise);
        }
        $this->expectException(\LogicException::class);
        WalletTransaction::first()->update(['amount_paise' => 1]);
    }

    public function test_recharge_checkout_and_duplicate_verified_webhooks_credit_once(): void
    {
        $this->razorpay();
        $a = $this->agent();
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_1', 'amount' => 50000, 'currency' => 'INR'], 200)]);
        $this->actingAs($a)->post(route('agent.wallet.recharge'), ['amount_rupees' => 499])->assertSessionHasErrors();
        $this->post(route('agent.wallet.recharge'), ['amount_rupees' => 500])->assertOk()->assertSee('order_1');
        $payment = PaymentTransaction::firstOrFail();
        $payload = ['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_1', 'status' => 'captured', 'amount' => 50000, 'currency' => 'INR']]]];
        $body = json_encode($payload);
        $headers = ['X-Razorpay-Signature' => hash_hmac('sha256', $body, 'hook-secret'), 'X-Razorpay-Event-Id' => 'evt_1'];
        $this->call('POST', route('razorpay.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'bad', 'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_bad'], $body)->assertForbidden();
        $this->call('POST', route('razorpay.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $headers['X-Razorpay-Signature'], 'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_1'], $body)->assertOk();
        $this->call('POST', route('razorpay.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $headers['X-Razorpay-Signature'], 'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_1'], $body)->assertOk();
        $this->assertSame(50000, (int) $a->wallet->fresh()->balance_paise);
        $this->assertSame('completed', $payment->fresh()->status);
        $this->assertSame(1, WalletTransaction::count());
    }

    public function test_failed_event_can_be_followed_by_capture_and_mismatched_amount_never_credits(): void
    {
        $this->razorpay();
        $a = $this->agent();
        PaymentTransaction::create(['user_id' => $a->id, 'reference' => 'retry-1', 'status' => 'pending', 'amount_paise' => 50000, 'method' => 'razorpay', 'order_id' => 'order_retry']);
        $send = function (string $event, string $eventId, int $amount, string $status) {
            $body = json_encode(['event' => $event, 'payload' => ['payment' => ['entity' => ['id' => 'pay_retry', 'order_id' => 'order_retry', 'status' => $status, 'amount' => $amount, 'currency' => 'INR']]]]);

            return $this->call('POST', route('razorpay.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'hook-secret'), 'HTTP_X_RAZORPAY_EVENT_ID' => $eventId], $body);
        };
        $send('payment.failed', 'evt_failed', 50000, 'failed')->assertOk();
        $this->assertSame('failed', PaymentTransaction::first()->status);
        $send('payment.captured', 'evt_bad_amount', 49999, 'captured')->assertUnprocessable();
        $this->assertSame(0, (int) $a->wallet->fresh()->balance_paise);
        $send('payment.captured', 'evt_captured', 50000, 'captured')->assertOk();
        $this->assertSame(50000, (int) $a->wallet->fresh()->balance_paise);
        $send('payment.failed', 'evt_late_failed', 50000, 'failed')->assertOk();
        $this->assertSame('completed', PaymentTransaction::first()->status);
    }

    public function test_callback_requires_signature_and_captured_api_payment(): void
    {
        $this->razorpay();
        $a = $this->agent();
        PaymentTransaction::create(['user_id' => $a->id, 'reference' => 'r1', 'status' => 'pending', 'amount_paise' => 50000, 'method' => 'razorpay', 'order_id' => 'order_2']);
        $data = ['razorpay_order_id' => 'order_2', 'razorpay_payment_id' => 'pay_2', 'razorpay_signature' => 'wrong'];
        $this->actingAs($a)->post(route('agent.wallet.callback'), $data)->assertForbidden();
        $data['razorpay_signature'] = hash_hmac('sha256', 'order_2|pay_2', 'secret');
        Http::fake(['api.razorpay.com/v1/payments/pay_2' => Http::response(['id' => 'pay_2', 'order_id' => 'order_2', 'status' => 'captured', 'amount' => 50000, 'currency' => 'INR'])]);
        $this->post(route('agent.wallet.callback'), $data)->assertRedirect(route('agent.wallet'));
        $this->post(route('agent.wallet.callback'), $data)->assertRedirect(route('agent.wallet'));
        $this->assertSame(1, WalletTransaction::count());
    }

    public function test_wallet_views_distinguish_agent_identity_security_reserve_and_shipment_holds(): void
    {
        $agent = $this->agent();
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'Distinct Shop', 'shop_address' => 'Main Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001']);
        app(WalletService::class)->apply($agent->wallet, 'credit', 50000, 'wallet-ui-credit');
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);

        $this->actingAs($admin)->get(route('admin.wallets'))->assertOk()->assertSee('#'.$agent->id)->assertSee('Distinct Shop')->assertSee('Security reserve')->assertSee('Shipment holds')->assertSee('Available');
        $this->actingAs($admin)->get(route('admin.transactions'))->assertOk()->assertSee('#'.$agent->id)->assertSee('Security reserve after')->assertSee('Shipment holds after')->assertSee('Total protected after');
        $this->actingAs($agent)->get(route('agent.wallet'))->assertOk()->assertSee('Security reserve')->assertSee('Shipment holds')->assertSee('Available balance');
    }

    public function test_role_isolation_reports_commission_and_manual_master_alert(): void
    {
        Notification::fake();
        $a = $this->agent();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One']);
        CommissionSetting::create(['courier_provider_id' => $provider->id, 'type' => 'percentage', 'percentage_basis_points' => 1250, 'fixed_paise' => 0]);
        $this->assertSame(['base_paise' => 10001, 'margin_paise' => 1250, 'total_paise' => 11251], app(CommissionCalculator::class)->quote($provider, 10001));
        $this->actingAs($a)->get(route('admin.reports'))->assertForbidden();
        $this->get(route('admin.recharges.csv'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.reports'))->assertOk();
        $this->get(route('admin.recharges.csv'))->assertOk();
        $this->put(route('admin.provider.update',$provider),['name' => 'Delhivery One', 'environment' => 'sandbox', 'type' => 'percentage', 'fixed_paise' => 0, 'percentage_basis_points' => 1250, 'master_wallet_alert_paise' => 200000, 'recorded_master_wallet_paise' => 150000])->assertRedirect();
        Notification::assertSentTo($admin,MasterWalletLow::class);
    }
}
