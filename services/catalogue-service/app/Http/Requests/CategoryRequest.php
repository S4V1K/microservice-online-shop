<?php

namespace App\Http\Requests;

use App\Rules\ParentNotCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('patch') ? 'sometimes' : 'required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($this->route('id'))],
            'parent_id' => [
                'nullable',
                'exists:categories,id',
                new ParentNotCycle($this->route('id') ? (int) $this->route('id') : null),
            ],
            'description' => ['string', 'nullable'],
            'is_active' => ['boolean'],
        ];
    }
}
