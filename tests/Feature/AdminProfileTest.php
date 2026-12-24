<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordChangedMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_update_own_details_with_current_password(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active', 'password' => 'CurrentAdminPassword#123']);
        $other = User::factory()->create(['role' => 'agent', 'email' => 'taken@example.test']);

        $this->actingAs($admin)->get(route('admin.profile'))
            ->assertOk()->assertSee('Manage profile')->assertSee($admin->email)->assertSee('receive password reset links');
        $this->get(route('admin.dashboard'))->assertSee(route('admin.profile'));

        $details = ['name' => 'New Admin Name', 'email' => 'new-admin@example.test', 'mobile' => '9876543210'];
        $this->patch(route('admin.profile.update'), $details + ['current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame($admin->email, $admin->fresh()->email);

        $this->patch(route('admin.profile.update'), array_replace($details, ['email' => $other->email, 'current_password' => 'CurrentAdminPassword#123']))
            ->assertSessionHasErrors('email');

        $this->patch(route('admin.profile.update'), $details + ['current_password' => 'CurrentAdminPassword#123'])
            ->assertRedirect(route('admin.profile'));
        $this->assertSame('New Admin Name', $admin->fresh()->name);
        $this->assertSame('new-admin@example.test', $admin->fresh()->email);
        $this->assertSame('new-admin@example.test', $admin->fresh()->routeNotificationForMail(new \App\Notifications\ResetPasswordMail('token')));
        $this->assertSame('9876543210', $admin->fresh()->mobile);
        $this->assertSame('super_admin', $admin->fresh()->role);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'admin.profile.updated']);

        $this->post(route('logout'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.store'), ['email' => 'new-admin@example.test', 'password' => 'CurrentAdminPassword#123'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_super_admin_can_change_password_but_other_roles_cannot_manage_admin_profile(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active', 'password' => 'CurrentAdminPassword#123']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $staff = User::factory()->create(['role' => 'operations', 'status' => 'active']);

        foreach ([$agent, $staff] as $user) {
            $this->actingAs($user)->get(route('admin.profile'))->assertForbidden();
            $this->patch(route('admin.profile.update'), ['name' => 'Changed'])->assertForbidden();
            $this->patch(route('admin.profile.password'), ['password' => 'NewAdminPassword#456'])->assertForbidden();
        }

        $this->actingAs($admin)->patch(route('admin.profile.password'), [
            'current_password' => 'wrong',
            'password' => 'NewAdminPassword#456',
            'password_confirmation' => 'NewAdminPassword#456',
        ])->assertSessionHasErrors('current_password');

        $this->patch(route('admin.profile.password'), [
            'current_password' => 'CurrentAdminPassword#123',
            'password' => 'NewAdminPassword#456',
            'password_confirmation' => 'NewAdminPassword#456',
        ])->assertRedirect(route('admin.profile'));

        $this->assertTrue(Hash::check('NewAdminPassword#456', $admin->fresh()->password));
        $this->assertFalse(Hash::check('CurrentAdminPassword#123', $admin->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'admin.password.changed']);
        Notification::assertSentTo($admin, PasswordChangedMail::class);

        $this->post(route('logout'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'NewAdminPassword#456'])
            ->assertRedirect(route('admin.dashboard'));
    }
}
