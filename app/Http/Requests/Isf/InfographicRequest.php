<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InfographicRequest extends FormRequest
{
    use IsfRules;

    /** Access is gated by the `feature:infografik` route middleware. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Gambar diisi tetapi Alt Text kosong → pakai title sebagai Alt Text.
     * Sekaligus standarisasi nilai kategori lama ('ekonomi' → 'kebijakan', 'ruu' → 'hukum').
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if (trim((string) $this->input('image_url')) !== '' && trim((string) $this->input('image_alt')) === '') {
            $merge['image_alt'] = mb_substr((string) $this->input('title'), 0, 255);
        }

        if ($this->has('credit_team') && trim((string) $this->input('credit_team')) === '') {
            $merge['credit_team'] = 'Tim Editorial ISF';
        }

        $rawCat = strtolower(trim((string) $this->input('category', '')));
        $catAliases = [
            'ekonomi' => 'kebijakan',
            'kebijakan-publik' => 'kebijakan',
            'ruu' => 'hukum',
            'opini-publik' => 'opini',
        ];
        if (isset($catAliases[$rawCat])) {
            $merge['category'] = $catAliases[$rawCat];
        }

        if ($this->has('issues') && is_array($this->input('issues'))) {
            $merge['issues'] = array_values(array_unique(array_filter(array_map(
                fn ($s) => strtolower(trim((string) $s)),
                $this->input('issues')
            ))));
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'slug' => $this->slugRules('isf_infographics', $this->route('infographic')?->id),
            'title' => $this->textRules(true, 140),
            'category' => $this->categoryRules(),
            'published_at' => $this->dateRules(),
            'image_alt' => $this->textRules(),
            'image_url' => $this->urlRules(),
            'thumbnail_url' => $this->urlRules(),
            'caption' => $this->textRules(false, 500),
            'summary_body' => ['nullable', 'string', 'max:20000'],
            'source_name' => $this->textRules(true, 500),
            'data_period' => $this->textRules(false, 150),
            'methodology_note' => ['nullable', 'string', 'max:5000'],
            'credit_team' => $this->textRules(false, 255),
            'curator_name' => $this->textRules(false, 255),
            'visual_type' => ['nullable', 'string', Rule::in(['peta-regulasi', 'data-angka', 'linimasa', 'perbandingan-kebijakan'])],
            'issues' => ['nullable', 'array', 'max:3'],
            'issues.*' => ['required', 'string', 'max:150'],
            'related_article_ids' => ['nullable', 'array', 'max:20'],
            'related_article_ids.*' => ['integer', 'exists:isf_articles,id'],
            'related_tokoh_ids' => ['nullable', 'array', 'max:20'],
            'related_tokoh_ids.*' => ['integer', 'exists:isf_tokohs,id'],
            'meta_title' => $this->textRules(false, 255),
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'mockup_data' => ['nullable', 'array'],
            'status' => $this->statusRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'title.max' => 'Judul infografik maksimal 140 karakter.',
            'source_name.required' => 'Sumber Data / Rujukan wajib diisi.',
        ];
    }
}
