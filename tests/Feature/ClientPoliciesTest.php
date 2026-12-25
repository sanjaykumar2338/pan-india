<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicController;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\PolicyHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientPoliciesTest extends TestCase
{
    use RefreshDatabase;

    private function text(string $html): string
    {
        return preg_replace('/\s+/u', ' ', trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public function test_client_wording_and_structure_are_preserved(): void
    {
        foreach (PublicController::POLICIES as $slug => $title) {
            $source = file_get_contents(database_path('migrations/policies/'.$slug.'.html'));
            $stored = SystemSetting::where('key', $slug)->value('value');
            $this->assertSame($source, $stored);
            $this->assertSame($this->text($source), $this->text(PolicyHtml::sanitize($stored)));
            $response = $this->get('/'.$slug)->assertOk()->assertSee('Last Updated: December 2026')
                ->assertSee('Subhash Kumar')->assertDontSee('pending client approval');
            $this->assertSame(1, substr_count($response->getContent(), '<h1>'));
            $this->assertSame(1, substr_count($response->getContent(), '<footer>'));
            $this->assertSame(1, substr_count($response->getContent(), 'class="contact-box"'));
            $this->assertSame(substr_count($source, '<li>'), substr_count($response->getContent(), '<li>'));
        }
    }

    public function test_migration_updates_only_original_drafts_and_preserves_subsequent_edits(): void
    {
        $migration = require database_path('migrations/2026_12_19_000002_import_client_policies.php');
        SystemSetting::where('key', 'privacy-policy')->update(['value' => PublicController::draft('privacy-policy')]);
        SystemSetting::where('key', 'terms-and-conditions')->update(['value' => 'Custom admin policy']);
        SystemSetting::where('key', 'terms-and-conditions_status')->update(['value' => 'draft']);
        SystemSetting::where('key', 'refund-cancellation-policy')->delete();
        $migration->up();
        $this->assertStringContainsString('<h1>Privacy Policy', SystemSetting::where('key', 'privacy-policy')->value('value'));
        $this->assertStringContainsString('<h1>Refund', SystemSetting::where('key', 'refund-cancellation-policy')->value('value'));
        $this->assertSame('Custom admin policy', SystemSetting::where('key', 'terms-and-conditions')->value('value'));
        $this->assertSame('draft', SystemSetting::where('key', 'terms-and-conditions_status')->value('value'));
        SystemSetting::where('key', 'privacy-policy')->update(['value' => '<h1>Subsequent edit</h1>']);
        $migration->up();
        $migration->down();
        $this->assertSame('<h1>Subsequent edit</h1>', SystemSetting::where('key', 'privacy-policy')->value('value'));
    }

    public function test_admin_can_edit_html_and_approval_without_executing_html_scripts(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin)->put('/admin/settings', [
            'app_name' => 'ZUPOMNI', 'minimum_recharge_rupees' => '500', 'security_hold_rupees' => '300',
            'privacy-policy' => '<h1 onclick="alert(1)">Revised policy</h1><ul><li>Retained list</li></ul><script>alert(1)</script><a href="javascript:alert(1)">Unsafe link</a><img src=x onerror=alert(1)>',
            'privacy-policy_format' => 'html', 'privacy-policy_status' => 'draft',
        ])->assertSessionHasNoErrors();
        $this->get('/privacy-policy')->assertSee('<h1>Revised policy</h1>', false)
            ->assertSee('<li>Retained list</li>', false)->assertSee('pending client approval')
            ->assertDontSee('<script>', false)->assertDontSee('onclick=', false)
            ->assertDontSee('javascript:', false)->assertDontSee('onerror=', false);
    }
}
