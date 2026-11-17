<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_default_is_active(): void
    {
        Product::factory()->create();
        Product::factory()->create(['is_active' => false]);

        $response = $this->get('/api/v1/catalogue/products');
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);
    }

    public function test_assert_active_all(): void
    {
        Product::factory()->create(['is_active' => true]);
        Product::factory()->create(['is_active' => false]);

        $response = $this->get('/api/v1/catalogue/products?is_active=all');
        $response->assertJsonCount(2, 'data');
        $response->assertStatus(200);

        $response = $this->get('/api/v1/catalogue/products?is_active=0');
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);

        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'name',
                    'category_id',
                    'description',
                    'attributes',
                    'is_active',
                    'category',
                ],
            ],
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
            'meta' => [
                'current_page',
                'from',
                'last_page',
                'path',
                'per_page',
                'to',
                'total',
            ],
        ]);
    }

    public function test_show_one_product(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Электроника',
            'category_id' => $category->id,
            'attributes' => ['colour' => 'red'],
        ]);

        $response = $this->get("/api/v1/catalogue/products/{$product->id}");
        $response->assertJsonFragment(['name' => $product->name]);
        $response->assertStatus(200);
        $response->assertJsonStructure(['data' => [
            'id',
            'name',
            'category_id',
            'description',
            'attributes',
            'is_active',
            'category',
        ]]);
        $response->assertJsonPath('data.category.id', $category->id);
        $response->assertJsonPath('data.attributes.colour', 'red');
    }

    public function test_category_id(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $categoryTwo = Category::factory()->create();
        Product::factory()->create(['category_id' => $categoryTwo->id]);

        $response = $this->get('/api/v1/catalogue/products?category_id='.$category->id);
        $response->assertJsonFragment(['name' => $product->name]);
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);
    }

    public function test_filter_by_name(): void
    {
        $product = Product::factory()->create(['name' => 'Электрич']);
        Product::factory()->create(['name' => 'name']);

        $response = $this->get('/api/v1/catalogue/products?name=Элек');
        $response->assertJsonFragment(['name' => $product->name]);
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);
    }

    public function test_store_product(): void
    {
        $category = Category::factory()->create();

        $data = [
            'name' => 'Электроника',
            'category_id' => $category->id,
            'attributes' => [
                'colour' => 'bga14',
            ],
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/products', $data);
        $response->assertStatus(201);
        $response->assertJsonFragment(['name' => 'Электроника']);
        $response->assertJsonPath('data.attributes.colour', 'bga14');
        $response->assertJsonPath('data.category_id', $category->id);

        $this->assertDatabaseHas('outbox_events', ['routing_key' => 'catalogue.product.created']);
    }

    public function test_store_no_name(): void
    {
        $category = Category::factory()->create();

        $data = [
            'category_id' => $category->id,
            'attributes' => [
                'colour' => 'bga14',
            ],
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/products', $data);
        $response->assertStatus(422);
        $response->assertJsonValidationErrorFor('name');
    }

    public function test_patch_wrong_attributes(): void
    {
        $product = Product::factory()->create();

        $data = [
            'attributes' => 'attr',
        ];

        $response = $this->patch('/api/v1/catalogue/products/'.$product->id, $data);
        $response->assertStatus(422);
        $response->assertJsonValidationErrorFor('attributes');
    }

    public function test_store_no_category(): void
    {
        $data = [
            'name' => 'name',
            'category_id' => 14,
            'attributes' => [
                'colour' => 'bga14',
            ],
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/products', $data);
        $response->assertStatus(422);
        $response->assertJsonValidationErrorFor('category_id');
    }

    public function test_update(): void
    {
        $product = Product::factory()->create();

        $data = [
            'name' => 'name',
            'description' => 'Description',
        ];

        $response = $this->patch('/api/v1/catalogue/products/'.$product->id, $data);
        $response->assertStatus(200);

        $this->assertDatabaseHas('products', array_merge($data, ['category_id' => $product->category_id]));
        $this->assertDatabaseHas('outbox_events', ['routing_key' => 'catalogue.product.updated']);
    }

    public function test_update_non_existing(): void
    {
        $data = [
            'name' => 'name',
            'attributes' => [
                'colour' => 'bga14',
            ],
            'description' => 'Description',
        ];

        $response = $this->patch('/api/v1/catalogue/products/1', $data);
        $response->assertStatus(404);
    }

    public function test_delete(): void
    {
        $product = Product::factory()->create();

        $response = $this->delete('/api/v1/catalogue/products/'.$product->id);
        $response->assertStatus(204);

        $this->assertDatabaseHas('outbox_events', ['routing_key' => 'catalogue.product.deleted']);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_delete_non_existant(): void
    {
        $response = $this->delete('/api/v1/catalogue/products/1');
        $response->assertStatus(404);
    }

    public function test_delete_non_numeric(): void
    {
        $response = $this->delete('/api/v1/catalogue/products/not-a-number');
        $response->assertStatus(404);
    }

    public function test_patch_non_numeric(): void
    {
        $response = $this->patch('/api/v1/catalogue/products/not-a-number');
        $response->assertStatus(404);
    }

    public function test_post_non_numeric(): void
    {
        $response = $this->post('/api/v1/catalogue/products/not-a-number', []);
        $response->assertStatus(404);
    }

    public function test_get_non_numeric(): void
    {
        $response = $this->get('/api/v1/catalogue/products/not-a-number');
        $response->assertStatus(404);
    }
}
