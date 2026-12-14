<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use Illuminate\Foundation\Http\FormRequest;

class QrisRequest extends FormRequest
{
    use IsfRules;

    /** Access is gated by the `feature:qris` route middleware. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => $this->textRules(true, 255),
            'description' => $this->textRules(false, 2000),
            'image_url' => $this->urlRules(true),
            'status' => $this->statusRules(),
        ];
    }
}
