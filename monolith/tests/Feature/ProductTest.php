<?php

namespace Tests\Feature;

use App\Models\Product;

class ProductTest extends ApiTestCase
{
    public function test_admin_crud()
    {
        $this->actingWithToken($this->makeUser(true), 'admin');
        $payload = ['title' => 'Mug', 'description' => 'Blue', 'image' => 'https://example.com/m.png', 'price' => 12];

        $id = $this->postJson('api/admin/products', $payload)->assertStatus(201)->assertJson($payload)->json('id');

        $this->getJson('api/admin/products')->assertStatus(200)->assertJsonCount(1);
        $this->getJson("api/admin/products/$id")->assertStatus(200)->assertJson(['title' => 'Mug']);
        $this->putJson("api/admin/products/$id", ['title' => 'Cup'])->assertStatus(202)->assertJson(['title' => 'Cup']);
        $this->deleteJson("api/admin/products/$id")->assertStatus(204);
        $this->getJson("api/admin/products/$id")->assertStatus(404);
    }

    public function test_product_changes_invalidate_cached_lists()
    {
        $product = $this->makeProduct();

        $this->getJson('api/ambassador/products/frontend')->assertJsonCount(1);
        $this->getJson('api/ambassador/products/backend')->assertJsonPath('meta.total', 1);

        Product::create(['title' => 'Uncached', 'image' => 'x', 'price' => 1]);
        $this->getJson('api/ambassador/products/frontend')->assertJsonCount(1);

        $this->actingWithToken($this->makeUser(true), 'admin')
            ->putJson("api/admin/products/{$product->id}", ['price' => 60]);

        $this->getJson('api/ambassador/products/frontend')->assertJsonCount(2);
        $this->getJson('api/ambassador/products/backend')->assertJsonPath('meta.total', 2);
    }

    public function test_backend_list_searches_sorts_and_paginates()
    {
        foreach (range(1, 11) as $i) {
            $this->makeProduct(['title' => "Lamp $i", 'price' => $i]);
        }
        $this->makeProduct(['title' => 'Mug', 'price' => 99]);

        $desc = $this->getJson('api/ambassador/products/backend?s=Lamp&sort=desc')->assertStatus(200);
        $this->assertEquals(range(11, 3), array_map('intval', array_column($desc->json('data'), 'price')));
        $this->assertEquals(['total' => 11, 'page' => 1, 'last_page' => 2], $desc->json('meta'));

        $asc = $this->getJson('api/ambassador/products/backend?s=Lamp&sort=asc&page=2');
        $this->assertEquals([10, 11], array_map('intval', array_column($asc->json('data'), 'price')));
    }
}
