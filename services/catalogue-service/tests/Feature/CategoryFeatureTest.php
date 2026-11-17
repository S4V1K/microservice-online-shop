<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_default_is_active(): void
    {
        $category = Category::factory()->create();
        Category::factory()->create(['is_active' => false]);

        $response = $this->get('/api/v1/catalogue/categories');
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $category->id);
        $response->assertStatus(200);
    }

    public function test_assert_active_all(): void
    {
        Category::factory()->create(['is_active' => true]);
        Category::factory()->create(['is_active' => false]);

        $response = $this->get('/api/v1/catalogue/categories?is_active=all');
        $response->assertJsonCount(2, 'data');
        $response->assertStatus(200);

        $response = $this->get('/api/v1/catalogue/categories?is_active=0');
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);
    }

    public function test_filter_by_name(): void
    {
        $category = Category::factory()->create(['name' => 'Электрич']);
        Category::factory()->create(['name' => 'name']);

        $response = $this->get('/api/v1/catalogue/categories?name=Элек');
        $response->assertJsonFragment(['name' => $category->name]);
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);
    }

    public function test_parent_id(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        $response = $this->get('/api/v1/catalogue/categories?parent_id=none');
        $response->assertJsonFragment(['name' => $parent->name]);
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);

        $response = $this->get('/api/v1/catalogue/categories?parent_id='.$parent->id);
        $response->assertJsonFragment(['name' => $child->name]);
        $response->assertJsonCount(1, 'data');
        $response->assertStatus(200);
    }

    public function test_show_one_category(): void
    {
        $category = Category::factory()->create(['name' => 'Электроника']);

        $response = $this->get("/api/v1/catalogue/categories/{$category->id}");
        $response->assertJsonFragment(['slug' => 'elektronika']);
        $response->assertStatus(200);
    }

    public function test_store_category(): void
    {
        $data = [
            'name' => 'Электроника',
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/categories', $data);
        $response->assertStatus(201);
        $response->assertJsonFragment(['slug' => 'elektronika']);

        $this->assertDatabaseHas('outbox_events', ['routing_key' => 'catalogue.category.created']);
    }

    public function test_store_no_name_category(): void
    {
        $data = [
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/categories', $data);
        $response->assertJsonValidationErrors('name');
        $response->assertStatus(422);
    }

    public function test_duplicate_name(): void
    {
        $data = [
            'name' => 'Электроинка',
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/categories', $data);
        $response->assertStatus(201);

        $response = $this->post('/api/v1/catalogue/categories', $data);
        $response->assertStatus(422);
    }

    public function test_duplicate_different_register(): void
    {
        $data = [
            'name' => 'Электроинка',
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/categories', $data);
        $response->assertStatus(201);

        $data = [
            'name' => 'электроинка',
            'description' => 'Description',
        ];

        $response = $this->post('/api/v1/catalogue/categories', $data);
        $response->assertStatus(422);
    }

    public function test_patch_description(): void
    {
        $category = Category::factory()->create();

        $data = ['description' => 'desc'];
        $response = $this->patch("/api/v1/catalogue/categories/{$category->id}", $data);
        $response->assertStatus(200);
        $response->assertJsonFragment(['slug' => $category->slug]);

        $this->assertDatabaseHas('outbox_events', ['routing_key' => 'catalogue.category.updated']);
    }

    public function test_patch_name(): void
    {
        $category = Category::factory()->create();

        $data = ['name' => 'desc'];
        $response = $this->patch("/api/v1/catalogue/categories/{$category->id}", $data);
        $response->assertStatus(200);
        $response->assertJsonFragment(['slug' => 'desc']);
    }

    public function test_patch_non_existant_category(): void
    {
        $data = ['name' => 'desc'];
        $response = $this->patch('/api/v1/catalogue/categories/1', $data);
        $response->assertStatus(404);
    }

    public function test_show_non_existant_category(): void
    {
        $response = $this->get('/api/v1/catalogue/categories/1');
        $response->assertStatus(404);
    }

    public function test_destory_category(): void
    {
        $category = Category::factory()->create();

        $response = $this->delete("/api/v1/catalogue/categories/{$category->id}");
        $response->assertStatus(204);

        $this->assertDatabaseHas('outbox_events', ['routing_key' => 'catalogue.category.deleted']);
    }

    public function test_destory_category_with_children(): void
    {
        $category = Category::factory()->create();
        Category::factory()->create(['parent_id' => $category->id]);

        $response = $this->delete("/api/v1/catalogue/categories/{$category->id}");
        $response->assertStatus(409);
    }

    public function test_destory_non_existant_category(): void
    {
        $response = $this->delete('/api/v1/catalogue/categories/1');
        $response->assertStatus(404);
    }

    public function test_destory_category_with_goods(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);

        $response = $this->delete("/api/v1/catalogue/categories/{$category->id}");
        $response->assertStatus(409);
    }
}
