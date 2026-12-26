<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicController;
use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Courier\DelhiveryProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicHomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_contacts_appear_on_all_public_pages_and_can_be_hidden(): void
    {
        foreach (array_merge(['/'], array_map(fn ($slug) => '/'.$slug, array_keys(PublicController::POLICIES))) as $path) {
            $response = $this->get($path)->assertOk()
                ->assertSee('tel:+919511731524', false)
                ->assertSee('+91 9511731524')
                ->assertSee('mailto:support@zupomni.com', false)
                ->assertSee('https://wa.me/919511731524', false)
                ->assertSee('Near Pulse Hospital, Tathawade Chowk, Pune, Maharashtra – 411033')
                ->assertSee('whatsapp-support');
            if ($path === '/') {
                $response->assertSee(route('admin.login'))->assertSee('Super Admin Login');
            } else {
                $response->assertDontSee('/admin-access');
            }
            if ($path !== '/') {
                $response->assertDontSee('Draft — pending client approval');
            }
        }
        foreach (['public_phone', 'public_whatsapp'] as $key) {
            SystemSetting::where('key', $key)->update(['value' => '']);
        }
        $this->get('/')->assertDontSee('tel:')->assertDontSee('wa.me')->assertDontSee('class="whatsapp-support"', false);
        $this->get('/register')->assertOk();
    }

    public function test_admin_contact_updates_reach_homepage_and_all_policies_without_changing_drafts(): void
    {
        $drafts = [];
        foreach (PublicController::POLICIES as $slug => $title) {
            $drafts[$slug] = 'Preserved draft for '.$title;
            SystemSetting::updateOrCreate(['key' => $slug], ['value' => $drafts[$slug]]);
            SystemSetting::updateOrCreate(['key' => $slug.'_format'], ['value' => 'text']);
            SystemSetting::updateOrCreate(['key' => $slug.'_status'], ['value' => 'draft']);
        }
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $data = ['app_name' => 'ZUPOMNI', 'minimum_recharge_rupees' => '500', 'security_hold_rupees' => '300',
            'public_brand' => 'ZUPOMNI Support', 'public_phone' => '+919876543210', 'public_whatsapp' => '919876543210',
            'public_email' => 'help@example.com', 'public_address' => 'Updated office <script>alert(1)</script>'];
        $this->actingAs($admin)->put('/admin/settings', $data)->assertSessionHasNoErrors()->assertRedirect();
        foreach (array_merge(['/'], array_map(fn ($slug) => '/'.$slug, array_keys($drafts))) as $path) {
            $this->get($path)->assertSee('ZUPOMNI Support')->assertSee('mailto:help@example.com', false)
                ->assertSee('tel:+919876543210', false)->assertSee('https://wa.me/919876543210', false)
                ->assertSee('Updated office &lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        }
        foreach ($drafts as $slug => $content) {
            $this->get('/'.$slug)->assertSee($content)->assertSee('pending client approval');
            $this->assertSame($content, SystemSetting::where('key', $slug)->value('value'));
        }
        $this->put('/admin/settings', array_merge($data, ['public_email' => 'javascript:bad']))->assertSessionHasErrors('public_email');
    }

    public function test_login_endpoints_enforce_roles(): void
    {
        foreach (['agent', 'super_admin', 'operations', 'support_ndr', 'finance', 'kyc_staff'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => 'active', 'password' => 'Password123!']);
            $credentials = ['email' => $user->email, 'password' => 'Password123!'];
            $this->post($role === 'agent' ? '/admin-access' : '/login', $credentials)->assertSessionHasErrors('email');
            $this->assertGuest();
            // Separate client IPs avoid consuming the intentional login throttle.
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($user->id + 1)]);
            $this->post($role === 'agent' ? '/login' : '/admin-access', $credentials)->assertRedirect();
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }

    public function test_unknown_awbs_do_not_call_provider_and_inputs_are_limited(): void
    {
        $this->mock(DelhiveryProvider::class)->shouldNotReceive('track');
        $this->post('/track', ['awb' => '<script>'])->assertSessionHasErrors('awb');
        $this->post('/track', ['awb' => 'UNKNOWN123'])->assertOk()->assertSee('Shipment not found');
        for ($i = 0; $i < 8; $i++) {
            $this->post('/track', ['awb' => 'UNKNOWN123']);
        }
        $this->post('/track', ['awb' => 'UNKNOWN123'])->assertStatus(429);
    }

    public function test_tracking_exposes_only_safe_status_and_dates(): void
    {
        $user = User::factory()->create();
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery', 'api_token' => 'fake']);
        Shipment::create(['user_id' => $user->id, 'courier_provider_id' => $provider->id, 'reference' => 'PUBLIC-1', 'direction' => 'outward', 'tracking_number' => '123456789', 'recipient_name' => 'Private Customer']);
        $this->mock(DelhiveryProvider::class)->shouldReceive('track')->once()->andReturn(['status' => 'Delivered', 'remarks' => 'Private phone', 'raw' => ['Shipment' => ['Consignee' => 'Private Customer', 'Status' => ['StatusDateTime' => '2026-12-19 12:00:00'], 'Scans' => [['ScanDetail' => ['Scan' => 'In Transit', 'ScanDateTime' => '2026-12-18 12:00:00', 'Instructions' => 'Private address']]]]]]);
        $this->post('/track', ['awb' => '123456789'])->assertOk()->assertSee('Delivered')->assertSee('In Transit')->assertSee('19 Dec 2026')->assertDontSee('Private');
    }

    public function test_inactive_staff_cannot_authenticate(): void
    {
        $user = User::factory()->create(['role' => 'operations', 'status' => 'suspended', 'password' => 'Password123!']);
        $this->post('/admin-access', ['email' => $user->email, 'password' => 'Password123!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_only_admin_can_edit_public_settings_and_policy_text_is_escaped(): void
    {
        $data = ['app_name' => 'ZUPOMNI', 'minimum_recharge_rupees' => '500', 'security_hold_rupees' => '300', 'public_phone' => '+919876543210', 'public_whatsapp' => '919876543210', 'privacy-policy' => '<script>alert(1)</script>', 'privacy-policy_format' => 'text'];
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $this->actingAs($agent)->put('/admin/settings', $data)->assertForbidden();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->put('/admin/settings', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->get('/privacy-policy')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->put('/admin/settings', array_merge($data, ['public_whatsapp' => 'javascript:alert(1)']))->assertSessionHasErrors('public_whatsapp');
    }

    public function test_tracking_outage_is_generic(): void
    {
        $user = User::factory()->create();
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery', 'api_token' => 'fake']);
        Shipment::create(['user_id' => $user->id, 'courier_provider_id' => $provider->id, 'reference' => 'PUBLIC-2', 'recipient_name' => 'Private Customer', 'direction' => 'outward', 'tracking_number' => '123456789']);
        $this->mock(DelhiveryProvider::class)->shouldReceive('track')->andThrow(new \RuntimeException('secret'));
        $this->post('/track', ['awb' => '123456789'])->assertSee('temporarily unavailable')->assertDontSee('secret');
    }
}
