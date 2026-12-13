<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use App\Support\SmmTargetLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmmTargetLinkTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $brand, string $name): Product
    {
        $category = Category::firstOrCreate(['slug' => $brand], ['name' => ucfirst($brand), 'type' => 'smm_service', 'is_active' => true]);

        return Product::create([
            'name' => $name,
            'type' => 'smm_service',
            'category_id' => $category->id,
            'price' => 100,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);
    }

    public function test_profile_services_accept_usernames_and_matching_links(): void
    {
        $product = $this->product('tiktok', 'TikTok Followers HQ');

        $this->assertSame(['https://www.tiktok.com/@lastborn_mary', null], SmmTargetLink::check($product, '@lastborn_mary'));
        $this->assertSame(['https://www.tiktok.com/@lastborn_mary', null], SmmTargetLink::check($product, 'lastborn_mary'));
        $this->assertSame(['https://www.tiktok.com/@lastborn_mary', null], SmmTargetLink::check($product, 'https://www.tiktok.com/@lastborn_mary'));
        $this->assertSame(['https://tiktok.com/@lastborn_mary', null], SmmTargetLink::check($product, 'tiktok.com/@lastborn_mary'));
        $this->assertSame(['https://www.instagram.com/mary.k', null], SmmTargetLink::check($this->product('instagram', 'Instagram Followers'), 'mary.k'));
    }

    public function test_invalid_or_wrong_platform_links_are_rejected(): void
    {
        $followers = $this->product('tiktok', 'TikTok Followers HQ');

        $this->assertNotNull(SmmTargetLink::check($followers, '')[1]);
        $this->assertNotNull(SmmTargetLink::check($followers, 'hello world')[1]);
        $this->assertNotNull(SmmTargetLink::check($followers, 'https://www.instagram.com/mary')[1]);
        $this->assertNotNull(SmmTargetLink::check($followers, 'https://www.tiktok.com/')[1]);
        $this->assertNotNull(SmmTargetLink::check($followers, 'ftp://tiktok.com/@mary')[1]);
        $this->assertNotNull(SmmTargetLink::check($followers, 'https://faketiktok.com/@mary')[1]);
    }

    public function test_post_services_require_a_post_link(): void
    {
        $likes = $this->product('tiktok', 'TikTok Likes HQ');

        $this->assertNotNull(SmmTargetLink::check($likes, '@lastborn_mary')[1]);
        $this->assertNotNull(SmmTargetLink::check($likes, 'https://www.tiktok.com/@lastborn_mary')[1]);
        $this->assertNull(SmmTargetLink::check($likes, 'https://www.tiktok.com/@lastborn_mary/video/7312345678901234567')[1]);
        $this->assertNull(SmmTargetLink::check($likes, 'https://vm.tiktok.com/ZMabc123/')[1]);

        $instagramLikes = $this->product('instagram', 'Instagram Likes');
        $this->assertNull(SmmTargetLink::check($instagramLikes, 'https://www.instagram.com/p/Cabc123/')[1]);
        $this->assertNotNull(SmmTargetLink::check($instagramLikes, 'https://www.instagram.com/mary')[1]);

        $channel = $this->product('whatsapp', 'Whatsapp Channel Members');
        $this->assertNull(SmmTargetLink::check($channel, 'https://whatsapp.com/channel/0029VaABC')[1]);
        $this->assertNotNull(SmmTargetLink::check($channel, 'https://wa.me/237600000000')[1]);
    }

    public function test_order_is_blocked_without_valid_link_and_wallet_is_not_charged(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'link-seed']);
        $product = $this->product('tiktok', 'TikTok Followers HQ');

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), ['quantity' => 1])
            ->assertSessionHasErrors('link');
        $this->actingAs($user)->post(route('dashboard.orders.store', $product), ['quantity' => 1, 'link' => 'https://www.instagram.com/mary'])
            ->assertSessionHasErrors('link');

        $this->assertSame(0, Order::count());

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), ['quantity' => 1, 'link' => '@lastborn_mary'])
            ->assertRedirect();

        $this->assertSame('https://www.tiktok.com/@lastborn_mary', Order::sole()->payload['link']);
    }

    public function test_check_link_endpoint_reports_validity(): void
    {
        $user = User::factory()->create();
        $product = $this->product('tiktok', 'TikTok Followers HQ');

        $this->actingAs($user)->postJson(route('dashboard.orders.check-link', $product), ['link' => '@lastborn_mary'])
            ->assertOk()
            ->assertJson(['valid' => true, 'link' => 'https://www.tiktok.com/@lastborn_mary']);

        $this->actingAs($user)->postJson(route('dashboard.orders.check-link', $product), ['link' => 'https://youtube.com/@mary'])
            ->assertOk()
            ->assertJsonPath('valid', false);
    }
}
