<?php

namespace App\Services;

use App\Exceptions\HasChildrenException;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CategoryService
{
    public function __construct(private readonly OutboxService $outbox) {}

    public function getAll(array $filters): LengthAwarePaginator
    {
        return Category::with('children')
            ->when($filters['name'] ?? null, fn ($q, $v) => $q->where('name', 'like', "%{$v}%"))
            ->when(($filters['parent_id'] ?? null) === 'none', fn ($q) => $q->whereNull('parent_id'))
            ->when(! empty($filters['parent_id']) && $filters['parent_id'] !== 'none',
                fn ($q) => $q->where('parent_id', (int) $filters['parent_id']))
            ->filterActive($filters['is_active'] ?? '1')
            ->paginate();
    }

    public function getOne(int $id): Category
    {
        return Category::with('children')->findOrFail($id);
    }

    public function create($array): Category
    {
        return DB::transaction(function () use ($array) {
            $category = Category::create($array);

            $this->outbox->record('catalogue.category.created', $category->toEventPayload());

            return $category;
        });
    }

    public function update(int $id, array $array): Category
    {
        return DB::transaction(function () use ($id, $array) {
            $category = $this->getOne($id);

            $category->update($array);

            $this->outbox->record('catalogue.category.updated', $category->toEventPayload());

            return $category;
        });
    }

    public function destroy($id): void
    {
        DB::transaction(function () use ($id) {
            if (
                ! Category::where(['parent_id' => $id])->exists() &&
                ! Product::where(['category_id' => $id])->exists()
            ) {
                $category = $this->getOne($id);
                $this->outbox->record('catalogue.category.deleted', $category->toEventPayload());

                Category::destroy($id);

                return;
            }

            throw new HasChildrenException;
        });
    }
}
