<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_has_one_canonical_and_one_safe_business_schema(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<title>Prepaid Courier and Parcel Tracking in India | ZUPOMNI</title>', $html);
        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
        $this->assertStringContainsString('rel="canonical" href="'.route('home').'"', $html);
        $this->assertStringContainsString('name="robots" content="index, follow', $html);
        $this->assertStringContainsString('alt="ZUPOMNI courier and parcel delivery logo"', $html);
        $this->assertSame(1, preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches));
        $schema = json_decode($matches[1][0], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('LocalBusiness', $schema['@type']);
        $this->assertSame('ZUPOMNI', $schema['name']);
        $this->assertSame(route('home'), $schema['url']);
        $this->assertSame(asset('logo.webp'), $schema['logo']);
        $this->assertSame('+919511731524', $schema['telephone']);
        $this->assertSame('support@zupomni.com', $schema['email']);
        $this->assertSame('IN', $schema['address']['addressCountry']);
        $this->assertStringContainsString('Tathawade Chowk', $schema['address']['streetAddress']);
        $this->assertStringNotContainsString('content="Book online', $html);
        $this->assertStringNotContainsString('content="Zero investment', $html);
    }

    public function test_registration_and_final_policy_have_distinct_canonicals_while_private_pages_stay_noindex(): void
    {
        $register = $this->get('/register')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Become a ZUPOMNI Courier Agent | ZUPOMNI</title>', $register);
        $this->assertStringContainsString('rel="canonical" href="'.route('register').'"', $register);
        $this->assertSame(1, substr_count($register, 'rel="canonical"'));
        $this->assertStringContainsString('name="robots" content="index, follow', $register);
        $this->assertStringNotContainsString('zero franchise fee', strtolower($register));

        SystemSetting::updateOrCreate(['key' => 'privacy-policy'], ['value' => 'Approved privacy information.']);
        SystemSetting::updateOrCreate(['key' => 'privacy-policy_status'], ['value' => 'final']);
        SystemSetting::updateOrCreate(['key' => 'terms-and-conditions_status'], ['value' => 'draft']);
        $policy = $this->get('/privacy-policy')->assertOk()->getContent();
        $this->assertStringContainsString('rel="canonical" href="'.route('public.policy', ['policy' => 'privacy-policy']).'"', $policy);
        $this->assertSame(1, substr_count($policy, 'rel="canonical"'));
        $this->assertStringNotContainsString('application/ld+json', $policy);

        foreach (['/track', '/login', '/admin-access', '/terms-and-conditions'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('name="robots" content="noindex, nofollow"', $html);
            $this->assertStringNotContainsString('rel="canonical"', $html);
        }
        $this->post('/track', ['awb' => 'UNKNOWN123'])->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('name="robots" content="noindex, nofollow"', false);

        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $workspace = $this->actingAs($agent)->get('/agent/status')->assertOk()->getContent();
        $this->assertStringContainsString('name="robots" content="noindex, nofollow"', $workspace);
    }

    public function test_sitemap_only_lists_indexable_public_get_routes_and_robots_points_to_it(): void
    {
        SystemSetting::updateOrCreate(['key' => 'privacy-policy'], ['value' => 'Approved privacy information.']);
        SystemSetting::updateOrCreate(['key' => 'privacy-policy_status'], ['value' => 'final']);
        SystemSetting::updateOrCreate(['key' => 'terms-and-conditions_status'], ['value' => 'final']);
        SystemSetting::updateOrCreate(['key' => 'terms-and-conditions'], ['value' => '']);
        SystemSetting::updateOrCreate(['key' => 'refund-cancellation-policy_status'], ['value' => 'draft']);
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        preg_match_all('/<loc>([^<]+)<\/loc>/', $response->getContent(), $matches);
        $this->assertSame([route('home'), route('register'), route('public.policy', ['policy' => 'privacy-policy'])], $matches[1]);
        $this->assertStringNotContainsString('.php', $response->getContent());

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Disallow: /admin/', $robots);
        $this->assertStringContainsString('Disallow: /agent/', $robots);
        $this->assertStringContainsString('Sitemap: https://zupomni.com/sitemap.xml', $robots);
    }
}
