<?php

namespace App\Rules;

use App\Models\Category;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ParentNotCycle implements ValidationRule
{
    public function __construct(private readonly ?int $currentId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->currentId === null) {
            return;
        }

        $node = (int) $value;
        $seen = [];

        while ($node && $node !== $this->currentId) {
            if (isset($seen[$node])) {
                return;
            }

            $seen[$node] = true;
            $node = (int) Category::whereKey($node)->value('parent_id');
        }

        if ($node === $this->currentId) {
            $fail('Категория не может стать потомком самой себя.');
        }
    }
}
