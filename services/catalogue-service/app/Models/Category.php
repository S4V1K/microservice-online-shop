<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Category extends Model
{
    use HasFactory;

    protected $attributes = ['is_active' => true];

    protected $fillable = [
        'name',
        'slug',
        'parent_id',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            if (! $category->isDirty('name') && filled($category->slug)) {
                return;
            }

            $slug = Str::slug($category->name);

            $taken = static::query()
                ->where('slug', $slug)
                ->when($category->exists, fn ($q) => $q->whereKeyNot($category->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'name' => 'Категория с таким названием уже существует.',
                ]);
            }

            $category->slug = $slug;
        });
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id');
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
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'parent_id' => $this->parent_id,
        ];
    }
}
