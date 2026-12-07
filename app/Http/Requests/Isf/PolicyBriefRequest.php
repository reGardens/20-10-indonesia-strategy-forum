<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PolicyBriefRequest extends FormRequest
{
    use IsfRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (empty($this->slug) && !empty($this->title)) {
            $this->merge(['slug' => Str::slug($this->title)]);
        }
    }

    public function rules(): array
    {
        $param = $this->route('policyBrief') ?? $this->route('policy_brief');
        $id = is_object($param) ? $param->id : (is_numeric($param) ? (int) $param : null);

        $allowedSectors = ['politik', 'hukum', 'korupsi', 'ekonomi', 'pemilu', 'pendidikan'];
        if (Schema::hasTable('isf_policy_sectors')) {
            $dbSectors = DB::table('isf_policy_sectors')->pluck('slug')->all();
            $allowedSectors = array_values(array_unique(array_merge($allowedSectors, $dbSectors)));
        }

        return [
            'title' => $this->textRules(),
            'slug' => $this->slugRules('isf_policy_briefs', $id),
            'sector' => ['required', 'string', Rule::in($allowedSectors)],
            'author' => $this->textRules(true, 150),
            'institution' => ['nullable', 'string', 'max:255'],
            'executive_summary' => $this->textRules(true, 10000),
            'key_recommendations' => ['nullable', 'array', 'max:20'],
            'key_recommendations.*' => ['string', 'max:500'],
            'pdf_path' => ['required', 'string', 'max:500'],
            'pdf_size' => ['nullable', 'string', 'max:50'],
            'published_at' => $this->dateRules(false),
            'order' => $this->orderRules(),
            'status' => $this->statusRules(),
        ];
    }
}
