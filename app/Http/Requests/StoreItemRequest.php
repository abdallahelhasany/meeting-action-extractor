<?php

namespace App\Http\Requests;

use App\Enums\ItemKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('meeting')) ?? false;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(ItemKind::class)],
            'text' => ['required', 'string', 'max:1000'],
            'owner' => ['nullable', 'string', 'max:120'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'source_line' => [
                'nullable', 'integer',
                Rule::exists('meeting_lines', 'number')->where('meeting_id', $this->route('meeting')->id),
            ],
        ];
    }
}
