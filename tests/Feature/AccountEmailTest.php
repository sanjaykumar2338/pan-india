<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordChangedMail;
use App\Notifications\ResetPasswordMail;
use App\Notifications\WelcomeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
}
