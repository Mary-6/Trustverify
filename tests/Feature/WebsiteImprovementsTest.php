<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Models\Wallet;
use App\Services\SettingsService;
use App\Support\BusinessInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebsiteImprovementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_has_service_dropdown_and_no_smm_wording(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('id="home-service-picker"', false)
            ->assertSee('SMS Verification Numbers')
            ->assertSee('Social Media Services')
            ->assertSee('Get virtual phone numbers to receive SMS verification codes for supported applications.')
            ->assertSee('Snapchat')
            ->assertDontSee(' SMM ')
            ->assertDontSee('SMM services');
    }

    public function test_customer_can_review_completed_order_and_it_shows_only_after_approval(): void
    {
        $user = User::factory()->create(['name' => 'Nkeng Brenda Ayuk', 'role' => User::ROLE_CUSTOMER]);
        $order = $this->order($user, Order::STATUS_COMPLETED);
        $pending = $this->order($user, Order::STATUS_PROCESSING);

        $this->actingAs($user)->get(route('dashboard.reviews.index'))->assertOk()->assertSee($order->order_number)->assertDontSee($pending->order_number);
        $this->actingAs($user)->post(route('dashboard.reviews.store'), ['order_id' => $pending->id, 'rating' => 5, 'body' => 'Not delivered yet but great'])->assertSessionHasErrors('order_id');
        $this->actingAs($user)->post(route('dashboard.reviews.store'), ['order_id' => $order->id, 'rating' => 4, 'body' => 'Followers arrived quickly, thank you.'])->assertRedirect();
        $this->actingAs($user)->post(route('dashboard.reviews.store'), ['order_id' => $order->id, 'rating' => 5, 'body' => 'Second review for same order'])->assertSessionHasErrors('order_id');

        $review = Review::sole();
        $this->assertSame('Nkeng A.', $review->display_name);
        $this->assertSame(Review::STATUS_PENDING, $review->status);
        $this->get(route('home'))->assertDontSee('Followers arrived quickly');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('admin.reviews.index'))->assertOk()->assertSee('Followers arrived quickly');
        $this->actingAs($admin)->patch(route('admin.reviews.update', $review), ['status' => 'approved'])->assertRedirect();
        $this->get(route('home'))->assertSee('Followers arrived quickly')->assertSee('Nkeng A.');

        $this->actingAs($admin)->patch(route('admin.reviews.update', $review), ['status' => 'hidden']);
        $this->get(route('home'))->assertDontSee('Followers arrived quickly');

        $this->actingAs($user)->patch(route('admin.reviews.update', $review), ['status' => 'approved'])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.reviews.destroy', $review))->assertRedirect();
        $this->assertSame(0, Review::count());
    }

    public function test_business_info_is_editable_and_never_invents_an_address(): void
    {
        $this->get(route('contact'))->assertOk()->assertSee('Bamenda, North-West Region, Cameroon')->assertSee('+237 682 557 588')->assertSee('https://wa.me/237682557588', false)->assertDontSee('tel:', false)
            ->assertSee(BusinessInfo::DESCRIPTION)->assertSee('support@trustverifysms.com');
        $this->get(route('home'))->assertSee('Bamenda, North-West Region, Cameroon')->assertSee('+237 682 557 588');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->patch(route('admin.settings.update'), [
            'support_email' => 'help@trustverifysms.com', 'contact_whatsapp' => '+237 650 000 000', 'business_hours' => 'Mon–Sat, 8:00–20:00',
            'contact_address' => '', 'min_deposit' => 1000, 'max_deposit' => 500000,
        ])->assertSessionHasNoErrors();

        $this->get(route('contact'))->assertSee('help@trustverifysms.com')->assertSee('https://wa.me/237650000000', false)->assertSee('Mon–Sat, 8:00–20:00');
        $this->get(route('home'))->assertSee('Mon–Sat, 8:00–20:00')->assertSee(BusinessInfo::ONLINE_ADDRESS);
    }

    public function test_service_list_shows_refill_requirements_and_estimate(): void
    {
        $category = \App\Models\Category::create(['name' => 'TikTok', 'slug' => 'tiktok', 'type' => 'smm_service', 'is_active' => true]);
        Product::create([
            'category_id' => $category->id, 'name' => 'TikTok Followers [Refill: 30D] [Start Time: 0 - 1 Hrs]', 'type' => 'smm_service',
            'price' => 3000, 'supplier_cost' => 2000, 'currency' => 'XAF', 'supplier' => 'boostify237', 'supplier_adapter' => 'boostify237',
            'supplier_product_id' => '9', 'status' => 'active', 'is_active' => true, 'min_order' => 10, 'max_order' => 5000,
            'meta' => ['pricing_unit' => 'per_1000', 'smm_platform' => 'tiktok'],
        ]);

        $product = $this->getJson(route('services.smm-products', ['brand' => 'tiktok', 'group' => 'followers']))->assertOk()->json('products.0');

        $this->assertSame('30-day refill guarantee', $product['refill']);
        $this->assertContains('Your account, page or channel must be public.', $product['requirements']);
        $this->assertSame(10, $product['min_order']);
        $this->assertSame(5000, $product['max_order']);
        $this->assertNotEmpty($product['delivery']);
    }

    public function test_partial_order_page_explains_delivered_and_refunded_amounts(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $order = $this->order($user, Order::STATUS_PARTIAL, ['quantity' => 1000, 'delivery_data' => ['remains' => 400, 'partial_refund' => '400.00', 'refund_amount' => '400.00']]);

        $this->actingAs($user)->get(route('dashboard.orders.show', $order))
            ->assertOk()
            ->assertSee('600 of 1,000 units were delivered successfully. The remaining 400 units have been refunded to your wallet.')
            ->assertSee('400.00 XAF');
    }

    public function test_admin_can_retry_a_submission_that_got_no_supplier_id_only_once(): void
    {
        config()->set('boostify237.base_url', 'https://panel.test');
        config()->set('boostify237.endpoint', '/api/v2');
        config()->set('boostify237.api_key', 'boostify-key');
        Http::fake(['*' => Http::response(['order' => 777])]);

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $order = $this->order($user, Order::STATUS_PROCESSING, ['supplier_reference' => null, 'submitted_at' => now(), 'sync_error' => 'Submission rejected: timeout']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get(route('admin.smm-orders.index', ['view' => 'retry']))->assertOk()->assertSee($order->order_number)->assertSee('Retry submission');
        $this->actingAs($admin)->post(route('admin.smm-orders.retry', $order))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.smm-orders.retry', $order), ['confirmed' => 1])->assertSessionHas('status');

        $order->refresh();
        $this->assertSame('777', (string) $order->supplier_reference);
        $this->assertSame(Order::STATUS_SUBMITTED, $order->status);

        $this->actingAs($admin)->post(route('admin.smm-orders.retry', $order), ['confirmed' => 1])->assertSessionHas('error');
        Http::assertSentCount(1);
    }

    private function order(User $user, string $status, array $overrides = []): Order
    {
        Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0, 'currency' => 'XAF']);
        $product = Product::create([
            'name' => 'TikTok Followers', 'type' => 'smm_service', 'price' => 1000, 'supplier_cost' => 600, 'currency' => 'XAF',
            'supplier' => 'boostify237', 'supplier_adapter' => 'boostify237', 'supplier_product_id' => '123', 'status' => 'active', 'is_active' => true,
            'meta' => ['smm_platform' => 'tiktok'],
        ]);

        return Order::create(array_merge([
            'order_number' => 'TVS-'.Str::upper(Str::random(8)), 'user_id' => $user->id, 'product_id' => $product->id, 'type' => 'smm_service',
            'product_name' => $product->name, 'quantity' => 100, 'unit_price' => 10, 'total_price' => 1000, 'supplier_cost' => 600, 'currency' => 'XAF',
            'status' => $status, 'supplier_reference' => '555', 'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://www.tiktok.com/@example'], 'delivery_data' => [], 'paid_at' => now(), 'submitted_at' => now(),
        ], $overrides));
    }
}
