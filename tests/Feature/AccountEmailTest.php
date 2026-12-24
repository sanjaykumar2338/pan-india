<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordChangedMail;
use App\Notifications\ResetPasswordMail;
use App\Notifications\WelcomeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_one_welcome_and_shows_success(): void
    {
        Notification::fake();
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII=');
        $data = ['name' => 'Test Agent', 'shop_name' => 'Test Shop', 'email' => 'agent@example.test', 'mobile' => '9876543210', 'shop_address' => 'Main Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411033', 'identity_proof' => UploadedFile::fake()->createWithContent('id.png', $png), 'address_proof' => UploadedFile::fake()->createWithContent('address.png', $png), 'shop_photograph' => UploadedFile::fake()->createWithContent('shop.png', $png), 'password' => 'LongPassword#123', 'password_confirmation' => 'LongPassword#123'];
        $this->post(route('register.store'), $data)->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee('Registration successful');
        $this->post(route('register.store'), $data)->assertSessionHasErrors('email');
        Notification::assertSentTo(User::where('email', $data['email'])->firstOrFail(), WelcomeMail::class, 1);
    }

    public function test_reset_link_is_single_use_and_confirmation_uses_staff_login(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'operations', 'status' => 'active']);
        $this->post(route('password.email'), ['email' => $staff->email])->assertSessionHas('status');
        Notification::assertSentTo($staff, ResetPasswordMail::class);
        $token = Password::createToken($staff);
        $data = ['email' => $staff->email, 'token' => $token, 'password' => 'NewPassword#123', 'password_confirmation' => 'NewPassword#123'];
        $this->post(route('password.update'), $data)->assertRedirect(route('admin.login'));
        Notification::assertSentTo($staff, PasswordChangedMail::class, 1);
        $this->post(route('password.update'), $data)->assertSessionHasErrors('email');
        Notification::assertSentTo($staff, PasswordChangedMail::class, 1);
    }

    public function test_only_super_admin_reset_mail_goes_to_the_configured_address(): void
    {
        config()->set('auth.super_admin_reset_email', 'admin-recovery@example.test');
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active', 'email' => 'admin@example.test']);
        $staff = User::factory()->create(['role' => 'operations', 'status' => 'active', 'email' => 'staff@example.test']);
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active', 'email' => 'agent@example.test']);
        $transport = Mail::mailer()->getSymfonyTransport();

        $this->post(route('password.email'), ['email' => $admin->email])->assertSessionHas('status');
        $message = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame(['admin-recovery@example.test'], array_map(fn ($recipient) => $recipient->getAddress(), $message->getTo()));
        $this->assertStringContainsString('admin%40example.test', $message->getHtmlBody());

        $this->post(route('password.email'), ['email' => $staff->email])->assertSessionHas('status');
        $this->assertSame(['staff@example.test'], array_map(fn ($recipient) => $recipient->getAddress(), $transport->messages()->last()->getOriginalMessage()->getTo()));
        $this->post(route('password.email'), ['email' => $agent->email])->assertSessionHas('status');
        $this->assertSame(['agent@example.test'], array_map(fn ($recipient) => $recipient->getAddress(), $transport->messages()->last()->getOriginalMessage()->getTo()));
        $this->assertSame('admin@example.test', $admin->routeNotificationFor('mail', new PasswordChangedMail));
    }

    public function test_queued_mail_restores_partially_loaded_admin_and_agent_accounts(): void
    {
        config()->set('auth.super_admin_reset_email', 'admin-recovery@example.test');
        $admin = User::factory()->create(['role' => 'super_admin', 'email' => 'admin@example.test']);
        $agent = User::factory()->create(['role' => 'agent', 'email' => 'agent@example.test']);
        $transport = Mail::mailer()->getSymfonyTransport();

        foreach ([$admin, $agent] as $user) {
            $partial = User::select('id')->findOrFail($user->id);
            $this->assertSame($user->role === 'super_admin' ? 'admin-recovery@example.test' : $user->email, $partial->routeNotificationForMail(new ResetPasswordMail('token')));
            $job = unserialize(serialize(new SendQueuedNotifications($partial, new ResetPasswordMail('token'), ['mail'])));
            $this->assertSame($user->email, $job->notifiables->first()->email);
            $job->handle(app(ChannelManager::class));
            $recipient = $transport->messages()->last()->getOriginalMessage()->getTo()[0]->getAddress();
            $this->assertSame($user->role === 'super_admin' ? 'admin-recovery@example.test' : $user->email, $recipient);
        }
    }

    public function test_missing_recipient_fails_explicitly_and_queued_job_is_recorded_as_failed(): void
    {
        config()->set('queue.default', 'database');
        $agent = User::factory()->create(['role' => 'agent', 'email' => 'agent@example.test']);
        $agent->update(['email' => '']);

        $agent->notify(new WelcomeMail);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->run();

        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertStringContainsString('no valid email address', DB::table('failed_jobs')->value('exception'));
    }

    public function test_missing_admin_reset_configuration_fails_the_queued_job(): void
    {
        config()->set('auth.super_admin_reset_email', null);
        config()->set('queue.default', 'database');
        $admin = User::factory()->create(['role' => 'super_admin', 'email' => 'admin@example.test']);

        $admin->notify(new ResetPasswordMail('token'));
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->run();

        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertStringContainsString('SUPER_ADMIN_RESET_EMAIL', DB::table('failed_jobs')->value('exception'));
    }
}
