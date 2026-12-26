<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionExpiryRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function enforceCsrfInTests(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    public function test_expired_admin_requests_return_to_admin_login(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee(route('admin.logout'));

        $this->enforceCsrfInTests();
        $this->put(route('admin.settings.update'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.store'))->assertRedirect(route('admin.login'));

        auth()->logout();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.login'))->assertOk()->assertSee('Super Admin &amp; Staff sign in', false);
    }

    public function test_home_and_agent_routes_keep_their_own_destinations(): void
    {
        $this->get(route('home'))->assertOk()->assertSee(route('admin.login'));
        $this->get(route('agent.dashboard'))->assertRedirect(route('login'));

        $this->enforceCsrfInTests();
        $this->post(route('agent.book-parcel.store'))->assertRedirect(route('login'));
        $this->putJson(route('admin.settings.update'))->assertStatus(419);
    }
}
