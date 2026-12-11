<?php

namespace Tests\Feature;

use App\Models\CourierProvider;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_charts_scope_records_and_fill_missing_days(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        $admin = User::factory()->create(['role' => 'super_admin']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        foreach ([$agent, $other] as $owner) {
            Shipment::create(['user_id' => $owner->id, 'reference' => 'S'.$owner->id, 'direction' => 'outward', 'recipient_name' => 'Recipient', 'created_at' => now()->subDay()]);
            PaymentTransaction::create(['user_id' => $owner->id, 'reference' => 'P'.$owner->id, 'status' => 'completed', 'amount_paise' => 1205, 'method' => 'razorpay']);
        }
        foreach (['pending' => now(), 'completed' => now()->subDays(14)] as $status => $date) {
            PaymentTransaction::create(['user_id' => $agent->id, 'reference' => $status, 'status' => $status, 'amount_paise' => 80000, 'method' => 'razorpay', 'updated_at' => $date]);
        }

        foreach ([[$agent, 'agent.dashboard', 1], [$admin, 'admin.dashboard', 2]] as [$user, $route, $count]) {
            $series = $this->actingAs($user)->get(route($route))->assertOk()->viewData('series');
            $this->assertCount(14, $series);
            $this->assertSame($count, $series[12]['shipments']);
            $this->assertSame($count, array_sum(array_column($series, 'shipments')));
            $this->assertSame(1205 * $count, $series[13]['recharges']);
            $this->assertSame(1205 * $count, array_sum(array_column($series, 'recharges')));
        }
    }

    public function test_decimal_form_values_are_validated_and_preserved_exactly_in_minor_units(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery']);
        $fields = ['name' => 'Delhivery', 'environment' => 'sandbox', 'type' => 'percentage',
            'fixed_rupees' => '10.01', 'commission_percent' => '2.75', 'master_wallet_alert_rupees' => '2000.50',
            'recorded_master_wallet_rupees' => ''];
        $this->put(route('admin.provider.update', $provider), $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commission_settings', ['fixed_paise' => 1001, 'percentage_basis_points' => 275]);
        $this->assertDatabaseHas('courier_providers', ['master_wallet_alert_paise' => 200050, 'recorded_master_wallet_paise' => null]);
        $this->get(route('admin.commissions.quote', ['provider_id' => $provider->id, 'base_rupees' => '25.75']))
            ->assertViewHas('quote', fn ($quote) => $quote['base_paise'] === 2575 && $quote['margin_paise'] === 71);

        foreach (['100.01','1.001','1e1','-1'] as $invalid) {
            $this->put(route('admin.provider.update', $provider), ['commission_percent' => $invalid] + $fields)
                ->assertSessionHasErrors('commission_percent');
        }
        $this->put(route('admin.settings.update'), ['app_name' => 'Courier Portal', 'minimum_recharge_rupees' => '500.01', 'security_hold_rupees' => '200.50'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('system_settings', ['key' => 'minimum_recharge_paise', 'value' => '50001']);
        $this->assertDatabaseHas('system_settings', ['key' => 'security_hold_paise', 'value' => '20050']);
    }
}
