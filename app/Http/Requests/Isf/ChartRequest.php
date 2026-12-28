<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use App\Models\Isf\Chart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChartRequest extends FormRequest
{
    use IsfRules;

    /** Access is gated by the `feature:data_grafik` route middleware. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $sourceType = strtolower(trim((string) $this->input('source_type', 'internal')));
        if (! in_array($sourceType, ['internal', 'eksternal'], true)) {
            $sourceType = 'internal';
        }

        $unit = strtolower(trim((string) $this->input('unit', '')));
        $isPercent = in_array($unit, ['%', 'persen', 'percent'], true);

        $merge = [
            'source_type' => $sourceType,
            'is_sample' => $this->has('is_sample') ? $this->boolean('is_sample') : false,
            'is_share_mode' => $this->has('is_share_mode') ? $this->boolean('is_share_mode') : $isPercent,
            'verdict_mode' => strtolower(trim((string) $this->input('verdict_mode', 'auto'))) === 'manual' ? 'manual' : 'auto',
        ];

        if ($merge['is_sample']) {
            $merge['is_beranda'] = false;
        }

        if ($sourceType === 'internal') {
            $merge['source_url'] = null;
        } else {
            $merge['article_id'] = null;
        }

        if ($this->filled('aspek_evaluasi')) {
            $merge['aspek_evaluasi'] = trim((string) $this->input('aspek_evaluasi'));
        } else {
            $merge['aspek_evaluasi'] = null;
        }

        if (! $this->filled('overall_verdict')) {
            $merge['overall_verdict'] = null;
        }

        if ($this->filled('read_more_url')) {
            $rawLink = trim((string) $this->input('read_more_url'));
            if (str_starts_with($rawLink, '/')) {
                $segments = array_map(function ($seg) {
                    $clean = preg_replace('/\s+/', '-', trim($seg));
                    $clean = preg_replace('/[^a-zA-Z0-9\-_.]/', '', (string) $clean);
                    return preg_replace('/-+/', '-', (string) $clean);
                }, explode('/', $rawLink));
                $merge['read_more_url'] = '/' . ltrim(implode('/', $segments), '/');
            }
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $sourceType = $this->input('source_type', 'internal');
        $unit = strtolower(trim((string) $this->input('unit', '')));
        $isPercent = in_array($unit, ['%', 'persen', 'percent'], true);
        $isShareMode = $this->boolean('is_share_mode');
        $enforcePercentCap = $isPercent && $isShareMode;
        $verdictKeys = array_keys(Chart::VERDICT_SCALES);

        $rules = [
            'title' => $this->textRules(),
            'aspek_evaluasi' => ['nullable', 'string', 'max:120'],
            'description' => $this->textRules(false, 1000),
            'source_type' => ['required', 'string', Rule::in(['internal', 'eksternal'])],
            'article_id' => [
                'nullable',
                'integer',
                'exists:isf_articles,id',
            ],
            'sosok_ids' => ['nullable', 'array', 'max:20'],
            'sosok_ids.*' => ['integer', 'exists:isf_tokohs,id'],
            'author_name' => $this->textRules(false, 100),
            'author_role' => $this->textRules(false, 100),
            'author_avatar' => ['nullable', 'string', 'max:1000'],
            'read_more_url' => $this->linkRules(),
            'unit' => $this->textRules(false, 30),
            'is_share_mode' => ['boolean'],
            'overall_verdict' => ['nullable', 'string', Rule::in($verdictKeys)],
            'verdict_mode' => ['required', 'string', Rule::in(['auto', 'manual'])],
            'verdict_basis' => ['nullable', 'string', 'max:1000'],
            'sector' => $this->textRules(false, 50),
            'data' => ['required', 'array', 'min:1', 'max:30'],
            'data.*.label' => $this->textRules(true, 100),
            'data.*.role_label' => ['nullable', 'string', 'max:120'],
            'data.*.sosok_id' => ['nullable', 'integer', 'exists:isf_tokohs,id'],
            'data.*.row_verdict' => ['nullable', 'string', Rule::in($verdictKeys)],
            'data.*.row_note' => ['nullable', 'string', 'max:500'],
            'data.*.value' => array_values(array_filter([
                'required',
                'numeric',
                'min:0',
                $enforcePercentCap ? 'max:100' : null,
            ])),
            'source_title' => $this->textRules(false),
            'source_url' => [
                $sourceType === 'eksternal' ? 'required' : 'nullable',
                'string',
                'max:500',
                'starts_with:https://,http://',
                'not_regex:/^\/\//',
            ],
            'is_beranda' => ['boolean'],
            'is_sample' => ['boolean'],
            'order' => ['nullable', 'integer', 'min:1'],
            'status' => $this->statusRules(),
        ];

        return $rules;
    }

    public function messages(): array
    {
        return [
            'source_url.required' => 'URL Sumber Data wajib diisi untuk sumber Eksternal.',
            'source_url.starts_with' => 'URL Sumber Data harus diawali https:// atau http://.',
            'data.*.value.max' => 'Nilai persen (%) pada mode komposisi/pangsa tidak boleh melebihi 100.',
        ];
    }
}
