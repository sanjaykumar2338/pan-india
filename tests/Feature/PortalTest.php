<?php

namespace Tests\Feature;

use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\ResetPasswordMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
    }

    private function agent(string $status = 'active'): User
    {
        $user = User::factory()->create(['role' => 'agent', 'status' => $status]);

        return $user;
    }

    public function test_agent_registration_approval_and_kyc_access(): void
    {
        Storage::fake('local');
        $response = $this->post('/register', ['name' => 'New Agent', 'shop_name' => 'Parcel Shop', 'email' => 'new@example.test', 'mobile' => '9876543210', 'shop_address' => 'Main Road', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'pincode' => '380001', 'identity_proof' => UploadedFile::fake()->image('id.jpg'), 'address_proof' => UploadedFile::fake()->image('address.jpg'), 'shop_photograph' => UploadedFile::fake()->image('shop.jpg'), 'password' => 'LongPassword#123', 'password_confirmation' => 'LongPassword#123']);
        $response->assertRedirect(route('login'));
        $agent = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('pending', $agent->status);
        $this->assertCount(3, $agent->documents);
        foreach ($agent->documents as $doc) {
            Storage::disk('local')->assertExists($doc->path);
        }
        $this->actingAs($agent)->get('/agent')->assertForbidden();
        $doc = $agent->documents->first();
        $this->get(route('admin.document', $doc))->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.document', $doc))->assertOk();
        $this->patch(route('admin.agent.status', $agent), ['status' => 'active'])->assertRedirect();
        $this->assertSame('active', $agent->fresh()->status);
        $this->actingAs($agent->fresh())->get('/agent')->assertOk();
        $this->actingAs($admin)->patch(route('admin.agent.status', $agent), ['status' => 'suspended'])->assertRedirect();
        $this->actingAs($agent->fresh())->get('/agent')->assertForbidden();
    }

    public function test_role_isolation_and_own_shipments_only(): void
    {
        $a = $this->agent();
        $b = $this->agent();
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One']);
        Shipment::create(['user_id' => $b->id, 'courier_provider_id' => $provider->id, 'reference' => 'OTHER-1', 'direction' => 'outward', 'recipient_name' => 'Other Recipient']);
        $this->actingAs($a)->get('/admin')->assertForbidden();
        $this->get('/agent/shipments')->assertOk()->assertDontSee('OTHER-1');
        $this->actingAs($this->admin())->get('/admin/parcels')->assertOk()->assertSee('OTHER-1');
        $this->get('/agent')->assertForbidden();
    }

    public function test_credentials_are_encrypted_and_masked(): void
    {
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One']);
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.provider.update', $provider), ['name' => 'Delhivery One', 'enabled' => '1', 'api_token' => 'secret-token-123', 'environment' => 'sandbox', 'type' => 'fixed', 'fixed_paise' => 500, 'percentage_basis_points' => 0, 'master_wallet_alert_paise' => 200000])->assertRedirect();
        $this->assertNotSame('secret-token-123', $provider->fresh()->getRawOriginal('api_token'));
        $this->get(route('admin.providers'))->assertOk()->assertDontSee('secret-token-123');
        $this->assertSame('secret-token-123', $provider->fresh()->api_token);
    }

    public function test_login_and_logout(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active', 'password' => 'LongPassword#123']);
        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'LongPassword#123'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->post(route('logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_dashboard_and_navigation_pages_render(): void
    {
        $this->seed();
        $admin = User::where('role', 'super_admin')->firstOrFail();
        $agent = User::where('role', 'agent')->firstOrFail();
        $this->actingAs($admin);
        foreach (['admin.dashboard', 'admin.agents', 'admin.parcels', 'admin.pickup-locations', 'admin.pickup-requests', 'admin.inward', 'admin.outward', 'admin.labels', 'admin.wallets', 'admin.transactions', 'admin.providers', 'admin.commissions', 'admin.reports', 'admin.settings'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->actingAs($agent);
        foreach (['agent.dashboard', 'agent.shipments', 'agent.book-parcel', 'agent.pickup-request', 'agent.inward', 'agent.outward', 'agent.labels', 'agent.wallet', 'agent.transactions', 'agent.profile'] as $route) {
            $this->get(route($route))->assertOk();
        }
        foreach (['inward-entry', 'outward-entry', 'pickup-manifest', 'print-labels'] as $feature) {
            $this->get(route('agent.future', $feature))->assertRedirect();
        }
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        $user = $this->agent();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPasswordMail::class);
        $notification = Notification::sent($user, ResetPasswordMail::class)->first();
        $this->post(route('password.update'), [
            'token' => basename(parse_url($notification->toMail($user)->viewData['actionUrl'], PHP_URL_PATH)),
            'email' => $user->email,
            'password' => 'NewLongPassword#456',
            'password_confirmation' => 'NewLongPassword#456',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewLongPassword#456', $user->fresh()->password));
    }

    public function test_super_admin_password_reset_updates_the_admin_user_and_allows_admin_login(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active', 'password' => 'OldAdminPassword#123']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'password' => 'AgentPassword#123']);

        $this->get(route('admin.login'))->assertSee(route('password.request', ['admin' => 1]));
        $this->get(route('password.request', ['admin' => 1]))->assertSee(route('admin.login'));
        $this->post(route('password.email'), ['email' => $admin->email])->assertSessionHas('status');
        Notification::assertSentTo($admin, ResetPasswordMail::class);

        $notification = Notification::sent($admin, ResetPasswordMail::class)->first();
        $resetUrl = $notification->toMail($admin)->viewData['actionUrl'];
        $this->get($resetUrl)->assertOk()->assertSee(route('admin.login'));

        $this->post(route('password.update'), [
            'token' => basename(parse_url($resetUrl, PHP_URL_PATH)),
            'email' => $admin->email,
            'password' => 'NewAdminPassword#456',
            'password_confirmation' => 'NewAdminPassword#456',
        ])->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check('NewAdminPassword#456', $admin->fresh()->password));
        $this->assertFalse(Hash::check('OldAdminPassword#123', $admin->fresh()->password));
        $this->assertTrue(Hash::check('AgentPassword#123', $agent->fresh()->password));

        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'NewAdminPassword#456'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_reseeding_does_not_replace_a_reset_super_admin_password(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        $admin->update(['password' => 'NewAdminPassword#456']);

        $this->seed();

        $this->assertTrue(Hash::check('NewAdminPassword#456', $admin->fresh()->password));
    }

    public function test_super_admin_with_a_non_bcrypt_password_can_recover_through_reset(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        DB::table('users')->where('id', $admin->id)->update(['password' => 'legacy-non-bcrypt-hash']);

        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'OldAdminPassword#123'])
            ->assertRedirect()->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('password.email'), ['email' => $admin->email])->assertSessionHas('status');
        $notification = Notification::sent($admin, ResetPasswordMail::class)->first();
        $resetUrl = $notification->toMail($admin)->viewData['actionUrl'];
        $this->post(route('password.update'), [
            'token' => basename(parse_url($resetUrl, PHP_URL_PATH)),
            'email' => $admin->email,
            'password' => 'NewAdminPassword#456',
            'password_confirmation' => 'NewAdminPassword#456',
        ])->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check('NewAdminPassword#456', $admin->fresh()->password));
        $this->assertSame('bcrypt', Hash::info($admin->fresh()->password)['algoName']);
        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'NewAdminPassword#456'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }
}
