<?php

namespace Tests\Feature;

use App\Models\Link;

class LinkAndStatsTest extends ApiTestCase
{
    public function test_ambassador_creates_link_that_checkout_can_read()
    {
        $user = $this->makeUser();
        $product = $this->makeProduct();

        $code = $this->actingWithToken($user, 'ambassador')
            ->postJson('api/ambassador/links', ['products' => [$product->id]])
            ->assertStatus(201)
            ->json('code');

        $this->assertSame(6, strlen($code));

        $this->getJson("api/checkout/links/$code")
            ->assertStatus(200)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('products.0.id', $product->id);
    }

    public function test_admin_sees_ambassadors_links_and_orders()
    {
        $ambassador = $this->makeUser();
        $link = Link::create(['user_id' => $ambassador->id, 'code' => 'abc123']);
        $order = $this->makeOrder($link);
        $this->makeOrder($link, ['complete' => 0]);

        $this->actingWithToken($this->makeUser(true), 'admin');

        $this->getJson('api/admin/ambassadors')->assertJsonCount(1)->assertJsonPath('0.id', $ambassador->id);
        $this->getJson("api/admin/users/{$ambassador->id}/links")
            ->assertJsonCount(1, '0.orders')
            ->assertJsonPath('0.orders.0.id', $order->id)
            ->assertJsonPath('0.orders.0.total', 90);
        $this->getJson('api/admin/orders')
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Jane Doe')
            ->assertJsonPath('0.order_items.0.product_title', 'Lamp');
    }

    public function test_stats_and_revenue_count_completed_orders_only()
    {
        $ambassador = $this->makeUser();
        $link = Link::create(['user_id' => $ambassador->id, 'code' => 'abc123']);
        $this->makeOrder($link);
        $this->makeOrder($link, ['complete' => 0]);

        $this->actingWithToken($ambassador, 'ambassador');

        $this->getJson('api/ambassador/stats')
            ->assertExactJson([['code' => 'abc123', 'count' => 1, 'revenue' => 10]]);
        $this->getJson('api/ambassador/user')->assertJsonPath('revenue', 10);
    }
}
