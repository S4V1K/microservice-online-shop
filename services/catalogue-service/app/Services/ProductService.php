<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(private readonly OutboxService $outbox) {}

    public function getAll(array $filters): LengthAwarePaginator
    {
        return Product::with('category')
            ->when($filters['name'] ?? null, fn ($q, $v) => $q->where('name', 'like', "%{$v}%"))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->filterActive($filters['is_active'] ?? '1')
            ->paginate();
    }

    public function getOne(int $id): Product
    {
        return Product::with('category')->findOrFail($id);
    }

    public function create(array $array): Product
    {
        return DB::transaction(function () use ($array) {
            $product = Product::create($array);
            $this->outbox->record('catalogue.product.created', $product->toEventPayload());

            return $product;
        });
    }

    public function update(int $id, array $array): Product
    {
        return DB::transaction(function () use ($id, $array) {
            $product = $this->getOne($id);
            $product->update($array);
            $this->outbox->record('catalogue.product.updated', $product->toEventPayload());

            return $product;
        });
    }

    public function destroy(int $id): void
    {
        DB::transaction(function () use ($id) {
            $product = $this->getOne($id);
            $this->outbox->record('catalogue.product.deleted', $product->toEventPayload());

            Product::destroy($id);
        });
    }
}
