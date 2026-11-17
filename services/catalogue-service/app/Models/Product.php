<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory;

    protected $attributes = ['is_active' => true];

    protected $fillable = [
        'name',
        'category_id',
        'attributes',
        'description',
        'is_active',
    ];

    protected $casts = [
        'attributes' => 'array',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeFilterActive(Builder $builder, string $is_active): Builder
    {
        return match ($is_active) {
            '1' => $builder->where('is_active', true),
            '0' => $builder->where('is_active', false),
            default => $builder,
        };
    }

    public function toEventPayload(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category_id' => $this->category_id,
            'attributes' => $this->getAttribute('attributes'),
            'description' => $this->description,
            'is_active' => $this->is_active,
        ];
    }
}
