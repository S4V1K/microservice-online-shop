<?php

namespace Tests\Unit;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CategorySlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_slug(): void
    {
        $category = Category::factory()->create(['name' => 'Электроника']);

        $this->assertSame($category->slug, 'elektronika');
    }

    public function test_update_slug(): void
    {
        $category = Category::factory()->create(['name' => 'Электроника']);
        $category->name = 'Магазин';
        $category->update();

        $this->assertSame($category->slug, 'magazin');
    }

    public function test_update_description(): void
    {
        $category = Category::factory()->create(['name' => 'Электроника']);
        $category->description = 'Магазин';
        $category->save();

        $this->assertSame($category->slug, 'elektronika');
    }

    public function test_collision(): void
    {
        Category::factory()->create(['name' => 'Электроника']);

        $this->expectException(ValidationException::class);

        Category::factory()->create(['name' => 'электроника']);
    }
}
