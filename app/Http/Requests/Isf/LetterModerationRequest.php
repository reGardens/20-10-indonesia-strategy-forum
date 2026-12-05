<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class LetterModerationRequest extends FormRequest
{
    use IsfRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'moderation_status' => ['required', 'string', 'in:pending,disetujui,ditolak'],
            'moderation_notes' => ['nullable', 'string', 'max:2000'],
            'title' => ['sometimes', 'string', 'max:300'],
            'body' => ['sometimes', 'string', 'max:10000'],
            'order' => $this->orderRules(),
            'status' => $this->statusRules(),
        ];
    }

    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated($key, $default);

        if ($key === 'body') {
            return HtmlSanitizer::clean(is_string($validated) ? $validated : null);
        }

        if ($key === null && is_array($validated) && array_key_exists('body', $validated)) {
            $validated['body'] = HtmlSanitizer::clean(is_string($validated['body']) ? $validated['body'] : null);
        }

        return $validated;
    }
}

