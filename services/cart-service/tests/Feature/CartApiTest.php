<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class CartApiTest extends TestCase
{
    private int $userId = 900000;

    public function test_empty_cart(): void
    {
        $response = $this->get("/api/v1/cart/{$this->userId}");

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [],
            ],
        ]);
    }

    public function test_add_cart(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 1,
        ]);

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [
                    [
                        'product_id' => 1,
                        'qty' => 1,
                    ],
                ],
            ],
        ]);
    }

    public function test_subtract_cart(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 15,
        ]);

        $response->assertStatus(200);

        $response = $this->patch("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 14,
        ]);

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [
                    [
                        'product_id' => 1,
                        'qty' => 14,
                    ],
                ],
            ],
        ]);
    }

    public function test_idempotency_subtract(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 15,
        ]);

        $response->assertStatus(200);

        $response = $this->patch("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 14,
        ]);

        $response->assertStatus(200);

        $response = $this->patch("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 14,
        ]);

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [
                    [
                        'product_id' => 1,
                        'qty' => 14,
                    ],
                ],
            ],
        ]);
    }

    public function test_subtract_when_more_than_hundred(): void
    {
        $response = $this->patch("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 100,
        ]);

        $response->assertStatus(422);

        $response = $this->get("/api/v1/cart/{$this->userId}");

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [],
            ],
        ]);

    }

    public function test_more_shopping(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 1,
        ]);

        $response->assertStatus(200);

        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 12,
        ]);

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [
                    [
                        'product_id' => 1,
                        'qty' => 13,
                    ],
                ],
            ],
        ]);
    }

    public function test_add_two_different_products(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 12,
        ]);

        $response->assertStatus(200);

        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 2,
            'qty' => 12,
        ]);

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [
                    [
                        'product_id' => 1,
                        'qty' => 12,
                    ],
                    [
                        'product_id' => 2,
                        'qty' => 12,
                    ],
                ],
            ],
        ]);
    }

    public function test_going_over_the_top(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 99,
        ]);

        $response->assertStatus(200);

        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 12,
        ]);

        $response->assertStatus(422);

        $response = $this->get("/api/v1/cart/{$this->userId}");

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [
                    [
                        'product_id' => 1,
                        'qty' => 99,
                    ],
                ],
            ],
        ]);
    }

    public function test_sending_more_than_hundred(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 100,
        ]);

        $response->assertStatus(422);
        $response = $this->get("/api/v1/cart/{$this->userId}");

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [],
            ],
        ]);
    }

    public function test_deleting_items_from_cart(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 99,
        ]);

        $response->assertStatus(200);

        $response = $this->delete("/api/v1/cart/{$this->userId}/items/1");

        $response->assertStatus(204);

        $response = $this->get("/api/v1/cart/{$this->userId}");

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [],
            ],
        ]);
    }

    public function test_clearing_cart(): void
    {
        $response = $this->post("/api/v1/cart/{$this->userId}/items", [
            'product_id' => 1,
            'qty' => 99,
        ]);

        $response->assertStatus(200);

        $response = $this->delete("/api/v1/cart/{$this->userId}");

        $response->assertStatus(204);

        $response = $this->get("/api/v1/cart/{$this->userId}");

        $response->assertStatus(200);

        $response->assertExactJson([
            'data' => [
                'user_id' => $this->userId,
                'items' => [],
            ],
        ]);
    }

    public function test_rubbish_values(): void
    {
        $response = $this->get('/api/v1/cart/abc');
        $response->assertStatus(404);

        $response = $this->delete("/api/v1/cart/{$this->userId}/items/abc");
        $response->assertStatus(404);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Redis::del("user:{$this->userId}:cart");
    }
}
