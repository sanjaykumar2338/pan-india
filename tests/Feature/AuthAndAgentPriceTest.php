<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\CourierProvider;
use App\Models\CommissionSetting;
use App\Models\AgentProfile;
use App\Services\Commission\AgentPrice;
use App\Services\Commission\CommissionCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuthAndAgentPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_login_logout_for_admin_staff_and_agent_with_back_navigation(): void
    {
        foreach (['super_admin', 'operations', 'agent'] as $role) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.(10 + count(User::all()))]);
            $user = User::factory()->create(['role' => $role, 'status' => 'active', 'password' => 'LongPassword#123']);
            $login = $role === 'agent' ? 'login' : 'admin.login';
            $post = $role === 'agent' ? 'login.store' : 'admin.login.store';
            for ($i = 0; $i < 2; $i++) {
                $response = $this->get(route($login))->assertOk();
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
                $this->post(route($post), ['email' => $user->email, 'password' => 'LongPassword#123', 'remember' => '1'])->assertRedirect();
                $this->assertAuthenticatedAs($user);
                $this->post(route('logout'))->assertRedirect(route($login));
                $this->assertGuest();
                $this->get($role === 'agent' ? route('agent.dashboard') : route('admin.calculator'))->assertRedirect();
            }
        }
    }

    public function test_agent_commission_parses_exact_paise_and_rejects_negative_and_invalid_values(): void
    {
        $this->assertSame(0, AgentPrice::paise(null));
        $this->assertSame(2001, AgentPrice::paise('20.01'));
        foreach (['-1', '1.001', 'abc'] as $invalid) {
            try {
                AgentPrice::paise($invalid);
                $this->fail('Invalid commission accepted: '.$invalid);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('agent_commission_rupees', $e->errors());
            }
        }
    }

    public function test_decimal_courier_rate_and_fixed_admin_commission_remain_exact(): void
    {
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'enabled' => true, 'environment' => 'sandbox']);
        CommissionSetting::create(['courier_provider_id' => $provider->id, 'type' => 'fixed', 'fixed_paise' => 1000, 'percentage_basis_points' => 0]);
        $quote = app(CommissionCalculator::class)->quote($provider->load('commission'), 6598);
        $this->assertSame(7598, $quote['total_paise']);
        $this->assertSame(9598, $quote['total_paise'] + AgentPrice::paise('20.00'));
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'Shop', 'shop_address' => 'Road', 'city' => 'City', 'state' => 'State', 'pincode' => '380001', 'default_commission_type' => 'percentage', 'default_commission_basis_points' => 1000]);
        $this->assertSame(760, AgentPrice::defaultPaise($agent, 7598));
        $this->assertSame(8358, 7598 + AgentPrice::defaultPaise($agent, 7598));
    }
}
