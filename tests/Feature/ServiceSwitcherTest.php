<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceSwitcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_order_shows_both_verification_and_smm_services(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('services.index'))
            ->assertOk()
            ->assertSee('SMS Verification Numbers')
            ->assertSee('Social Media Services')
            ->assertSee(route('services.index', ['service' => 'smm_service']), false);
    }

    public function test_smm_tab_is_hidden_when_admin_turns_smm_off(): void
    {
        app(SettingsService::class)->set('features.smm_enabled', false, 'boolean', 'features');

        $this->get(route('services.index'))->assertOk()->assertDontSee('Grow your social media presence');
    }

    public function test_smm_explorer_has_elements_its_script_uses(): void
    {
        $this->get(route('services.index', ['service' => 'smm_service']))
            ->assertOk()
            ->assertSee('data-smm-services', false)
            ->assertSee('data-smm-service-empty', false)
            ->assertSee('id="smm-service-count" data-smm-service-count', false);
    }
}
