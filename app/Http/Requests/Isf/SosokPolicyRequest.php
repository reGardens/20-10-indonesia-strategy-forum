<?php

namespace App\Http\Requests\Isf;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SosokPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if (trim((string) $this->input('slug')) === '' && trim((string) $this->input('nama')) !== '') {
            $merge['slug'] = Str::slug((string) $this->input('nama'));
        }
        if (! $this->has('status') || trim((string) $this->input('status')) === '') {
            $merge['status'] = 'terbit';
        }
        if (! $this->has('urutan') || $this->input('urutan') === null || $this->input('urutan') === '') {
            $merge['urutan'] = 0;
        }
        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $id = $this->route('kebijakanSosok')?->id;

        return [
            'nama' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique('isf_sosok_policies', 'slug')->ignore($id)],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['nullable', 'in:terbit,draf'],
        ];
    }
}
