<?php

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Order;
use Mockery;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

class OrderTest extends ApiTestCase
{
    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    private function payload(array $products): array
    {
        return [
            'code' => 'abc123',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
            'products' => $products,
        ];
    }

    public function test_invalid_code_is_rejected()
    {
        $this->postJson('api/checkout/orders', $this->payload([]))->assertStatus(400);
    }

    public function test_checkout_creates_stripe_session_and_order()
    {
        config(['services.stripe' => ['secret' => 'sk_test_fake', 'checkout_url' => 'http://shop.test']]);

        $sent = null;
        $http = Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')->once()->andReturnUsing(function (...$args) use (&$sent) {
            $sent = $args;

            return ['{"id":"cs_test_1","object":"checkout.session"}', 200, []];
        });
        ApiRequestor::setHttpClient($http);

        $ambassador = $this->makeUser();
        Link::create(['user_id' => $ambassador->id, 'code' => 'abc123']);
        $lamp = $this->makeProduct(['price' => 19.99]);
        $mug = $this->makeProduct(['title' => 'Mug', 'description' => null, 'price' => 5]);

        $this->postJson('api/checkout/orders', $this->payload([
            ['product_id' => $lamp->id, 'quantity' => 2],
            ['product_id' => $mug->id, 'quantity' => 1],
        ]))->assertStatus(200)->assertJson(['id' => 'cs_test_1']);

        $this->assertSame('post', $sent[0]);
        $this->assertStringEndsWith('/v1/checkout/sessions', $sent[1]);
        $this->assertSame([
            'mode' => 'payment',
            'allowed_payment_method_types' => ['card'],
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => 1999,
                        'product_data' => [
                            'name' => 'Lamp',
                            'description' => 'Bright',
                            'images' => ['https://example.com/lamp.png'],
                        ],
                    ],
                    'quantity' => 2,
                ],
                [
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => 500,
                        'product_data' => [
                            'name' => 'Mug',
                            'images' => ['https://example.com/lamp.png'],
                        ],
                    ],
                    'quantity' => 1,
                ],
            ],
            'success_url' => 'http://shop.test/success?source={CHECKOUT_SESSION_ID}',
            'cancel_url' => 'http://shop.test/error',
        ], $sent[3]);

        $order = Order::firstOrFail();
        $this->assertSame('cs_test_1', $order->transaction_id);
        $this->assertEquals(0, $order->complete);
        $this->assertEqualsWithDelta(4.5, $order->ambassador_revenue, 0.01);
    }

    public function test_stripe_failure_rolls_the_order_back()
    {
        Link::create(['user_id' => $this->makeUser()->id, 'code' => 'abc123']);

        // No Stripe key is configured, so creating the session fails.
        $this->postJson('api/checkout/orders', $this->payload([
            ['product_id' => $this->makeProduct()->id, 'quantity' => 2],
        ]))->assertStatus(400)->assertJsonStructure(['error']);

        $this->assertSame(0, Order::count());
    }

    public function test_confirm_completes_order_and_sends_both_mails()
    {
        $ambassador = $this->makeUser();
        $link = Link::create(['user_id' => $ambassador->id, 'code' => 'abc123']);
        $order = $this->makeOrder($link, ['complete' => 0, 'transaction_id' => 'cs_test_1']);

        $this->postJson('api/checkout/orders/confirm', ['source' => 'cs_test_1'])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'success']);

        $this->assertEquals(1, $order->fresh()->complete);
        $this->assertCount(2, app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_confirm_unknown_order_returns_404()
    {
        $this->postJson('api/checkout/orders/confirm', ['source' => 'missing'])->assertStatus(404);
    }
}
