<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.smartsupp.key', 'test-chat-key');
    }

    public function test_guests_do_not_get_live_chat(): void
    {
        foreach (['/', '/login', '/register'] as $uri) {
            $this->get($uri)->assertOk()->assertDontSee('smartsuppchat.com', false)->assertDontSee('test-chat-key', false);
        }
    }

    public function test_logged_in_customers_get_live_chat(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard.overview'))
            ->assertOk()
            ->assertSee('smartsuppchat.com', false)
            ->assertSee('test-chat-key', false);
    }
}
