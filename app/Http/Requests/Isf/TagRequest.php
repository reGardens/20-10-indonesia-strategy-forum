<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TagRequest extends FormRequest
{
    use IsfRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if ((! $this->has('slug') || trim((string) $this->input('slug')) === '') && trim((string) $this->input('name')) !== '') {
            $merge['slug'] = Str::slug((string) $this->input('name'));
        }
        if (! $this->has('status') || trim((string) $this->input('status')) === '') {
            $merge['status'] = 'terbit';
        }
        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $id = $this->route('tag')?->id ?? $this->route('tag');

        return [
            'name' => $this->textRules(true, 500),
            'slug' => [
                'required',
                'string',
                'max:500',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('isf_tags', 'slug')->ignore($id),
            ],
            'description' => $this->textRules(false, 500),
            'order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => $this->statusRules(),
        ];
    }
}
