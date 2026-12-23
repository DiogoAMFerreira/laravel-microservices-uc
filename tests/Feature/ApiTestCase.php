<?php

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(bool $admin = false, array $attributes = []): User
    {
        return User::factory()->create($attributes + ['is_admin' => $admin ? 1 : 0]);
    }

    protected function actingWithToken(User $user, string $scope): self
    {
        $token = $user->createToken('token', [$scope])->plainTextToken;

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    protected function makeOrder(Link $link, array $attributes = []): Order
    {
        $order = Order::create($attributes + [
            'code' => $link->code,
            'user_id' => $link->user_id,
            'ambassador_email' => $link->user->email,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
            'complete' => 1,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_title' => 'Lamp',
            'price' => 50,
            'quantity' => 2,
            'admin_revenue' => 90,
            'ambassador_revenue' => 10,
        ]);

        return $order;
    }

    protected function makeProduct(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'title' => 'Lamp',
            'description' => 'Bright',
            'image' => 'https://example.com/lamp.png',
            'price' => 50,
        ]);
    }
}
