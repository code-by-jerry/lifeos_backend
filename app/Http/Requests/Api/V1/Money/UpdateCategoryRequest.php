<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Money;

use App\Domain\Money\Enums\CategoryType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:80'],
            'type' => ['sometimes', 'string', Rule::enum(CategoryType::class)],
            'parent_id' => ['nullable', 'string', 'ulid'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:20'],
        ];
    }
}
