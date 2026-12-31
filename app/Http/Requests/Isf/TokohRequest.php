<?php

namespace App\Http\Requests\Isf;

use App\Http\Requests\Isf\Concerns\IsfRules;
use App\Models\Isf\Tokoh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TokohRequest extends FormRequest
{
    use IsfRules;

    /** Access is gated by the `feature:tokoh` route middleware. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Gambar diisi tetapi Alt Text kosong → pakai name sebagai Alt Text
     * (sebelumnya ditolak validasi sehingga gambar tidak tersimpan).
     */
    protected function prepareForValidation(): void
    {
        $merge = [];
        $isQuickCreate = $this->boolean('quick_create');

        if ($isQuickCreate) {
            $merge['is_quick_created'] = true;
            if (trim((string) $this->input('slug')) === '' && trim((string) $this->input('name')) !== '') {
                $baseSlug = Str::slug((string) $this->input('name')) ?: 'sosok';
                if (in_array($baseSlug, Tokoh::RESERVED_CATEGORIES, true)) {
                    $baseSlug .= '-tokoh';
                }
                $candidate = $baseSlug;
                $suffix = 2;
                while (Tokoh::query()->where('slug', $candidate)->exists()) {
                    $candidate = "{$baseSlug}-{$suffix}";
                    $suffix++;
                }
                $merge['slug'] = $candidate;
            }
            if (trim((string) $this->input('position')) === '') {
                $merge['position'] = '-';
            }
            if (! $this->has('matrix_columns') || ! is_array($this->input('matrix_columns'))) {
                $merge['matrix_columns'] = $isQuickCreate
                    ? ['Inisiasi', 'Pembahasan', 'Implementasi']
                    : [];
            }
            if (! $this->has('matrix_rows') || ! is_array($this->input('matrix_rows'))) {
                $merge['matrix_rows'] = [];
            }
            if (! $this->has('related_articles') || ! is_array($this->input('related_articles'))) {
                $merge['related_articles'] = [];
            }
            if (! $this->has('status') || trim((string) $this->input('status')) === '') {
                $merge['status'] = 'terbit';
            }
        }

        if (! $this->has('matrix_columns') || ! is_array($this->input('matrix_columns'))) {
            $merge['matrix_columns'] = $merge['matrix_columns'] ?? [];
        }
        if (! $this->has('matrix_rows') || ! is_array($this->input('matrix_rows'))) {
            $merge['matrix_rows'] = $merge['matrix_rows'] ?? [];
        }
        if (! $this->has('related_articles') || ! is_array($this->input('related_articles'))) {
            $merge['related_articles'] = $merge['related_articles'] ?? [];
        }
        if ($this->has('issues') && is_array($this->input('issues'))) {
            $merge['issues'] = array_values(array_unique(array_filter(array_map(
                fn ($s) => strtolower(trim((string) $s)),
                $this->input('issues')
            ))));
        }

        if (trim((string) $this->input('photo_url')) !== '' && trim((string) $this->input('photo_alt')) === '') {
            $merge['photo_alt'] = mb_substr((string) $this->input('name'), 0, 255);
        }
        if (!$this->has('calendar_year') || empty($this->input('calendar_year'))) {
            $merge['calendar_year'] = (int) date('Y');
        }
        if (!$this->has('calendar_month') || empty($this->input('calendar_month'))) {
            $merge['calendar_month'] = (int) date('n');
        }
        if (!$this->has('stats') || !is_array($this->input('stats'))) {
            $merge['stats'] = [];
        }
        if (!$this->has('calendar_events') || !is_array($this->input('calendar_events'))) {
            $merge['calendar_events'] = [];
        }
        if (!$this->has('skor_value') || $this->input('skor_value') === null || $this->input('skor_value') === '') {
            $merge['skor_value'] = 75;
        }
        if (!$this->has('skor_period') || $this->input('skor_period') === null || $this->input('skor_period') === '') {
            $merge['skor_period'] = 'Pekan Ini';
        }
        if (!$this->has('skor_explanation') || $this->input('skor_explanation') === null || $this->input('skor_explanation') === '') {
            $merge['skor_explanation'] = '-';
        }

        // Sinkronisasi Kategori Utama (wajib 1) + Kategori Tambahan (opsional, maks. 1 -> total maks. 2)
        $rawList = $this->input('role_categories');
        $rawPrimary = strtolower(trim((string) $this->input('role_category', '')));
        $rawSecondary = strtolower(trim((string) $this->input('secondary_role_category', '')));

        if ($this->has('secondary_role_category') && $rawPrimary !== '') {
            $cleaned = [$rawPrimary];
            if ($rawSecondary !== '' && $rawSecondary !== $rawPrimary) {
                $cleaned[] = $rawSecondary;
            }
            $merge['role_category'] = $rawPrimary;
            $merge['role_categories'] = $cleaned;
        } elseif ($this->has('role_categories') && is_array($rawList)) {
            $cleaned = array_values(array_unique(array_filter(array_map(
                fn ($item) => strtolower(trim((string) $item)),
                $rawList
            ), fn ($item) => $item !== '')));
            if ($rawPrimary !== '' && in_array($rawPrimary, $cleaned, true)) {
                $cleaned = array_values(array_unique(array_merge([$rawPrimary], $cleaned)));
            }
            $merge['role_categories'] = $cleaned;
            $merge['role_category'] = $cleaned[0] ?? ($rawPrimary !== '' ? $rawPrimary : null);
        } elseif ($rawPrimary !== '') {
            $cleaned = [$rawPrimary];
            if ($rawSecondary !== '' && $rawSecondary !== $rawPrimary) {
                $cleaned[] = $rawSecondary;
            }
            $merge['role_category'] = $rawPrimary;
            $merge['role_categories'] = $cleaned;
        } else {
            $merge['role_category'] = 'legislatif-politisi';
            $merge['role_categories'] = ['legislatif-politisi'];
        }

        if (!empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * Daftar slug kategori sosok yang sah (gabungan default taksonomi + CMS Kategori Sosok).
     *
     * @return string[]
     */
    private function allowedRoleCategories(): array
    {
        $allowed = Tokoh::RESERVED_CATEGORIES;
        if (Schema::hasTable('isf_kategori_lembagas')) {
            $dbSlugs = DB::table('isf_kategori_lembagas')
                ->whereNotNull('slug')
                ->pluck('slug')
                ->map(fn ($s) => strtolower(trim((string) $s)))
                ->filter(fn ($s) => $s !== '')
                ->all();
            $allowed = array_values(array_unique(array_merge($allowed, $dbSlugs)));
        }

        return $allowed;
    }

    public function rules(): array
    {
        // Every matrix row has one involvement flag per column.
        $columnCount = count((array) $this->input('matrix_columns', []));
        $tokohId = $this->route('tokoh')?->id ?? $this->route('id');
        $allowedCategories = $this->allowedRoleCategories();

        return [
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash:ascii',
                Rule::unique('isf_tokohs', 'slug')->ignore($tokohId),
                Rule::notIn(Tokoh::RESERVED_CATEGORIES),
            ],
            'name' => $this->textRules(),
            'position' => $this->textRules(),
            'role_category' => ['required', 'string', Rule::in($allowedCategories)],
            'secondary_role_category' => ['nullable', 'string', Rule::in($allowedCategories), 'different:role_category'],
            'role_categories' => ['required', 'array', 'min:1', 'max:2'],
            'role_categories.*' => ['required', 'string', Rule::in($allowedCategories)],
            'issues' => ['nullable', 'array', 'max:3'],
            'issues.*' => ['required', 'string', 'max:150'],
            'policy_ids' => ['nullable', 'array'],
            'policy_ids.*' => ['integer', 'exists:isf_sosok_policies,id'],
            'summary_analysis' => ['nullable', 'string', 'max:500'],
            'bio' => ['nullable', 'string'],
            'career_timeline' => ['nullable', 'array'],
            'education' => ['nullable', 'array'],
            'positions_history' => ['nullable', 'array'],
            'influence_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'affiliations' => ['nullable', 'array'],
            'allies' => ['nullable', 'array'],
            'critics' => ['nullable', 'array'],
            'quotes' => ['nullable', 'array'],
            'controversies' => ['nullable', 'array'],
            'aliases' => ['nullable', 'array'],
            'photo_alt' => [...$this->textRules(false), 'required_with:photo_url'],
            'photo_url' => $this->urlRules(),
            'photo_focal' => ['nullable', 'array'],
            'photo_focal.x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'photo_focal.y' => ['nullable', 'numeric', 'min:0', 'max:100'],

            'stats' => ['nullable', 'array'],
            'stats.*.label' => ['nullable', 'string', 'max:100'],
            'stats.*.value' => ['nullable'],

            'skor_value' => ['nullable', 'integer', 'min:0', 'max:100'],
            'skor_period' => ['nullable', 'string', 'max:100'],
            'skor_explanation' => ['nullable', 'string', 'max:1000'],

            'matrix_columns' => ['nullable', 'array', 'max:6'],
            'matrix_columns.*' => $this->textRules(true, 100),
            'matrix_rows' => ['nullable', 'array', 'max:50'],
            'matrix_rows.*.kebijakan' => $this->textRules(),
            'matrix_rows.*.tahap' => $this->textRules(),
            'matrix_rows.*.involvement' => ['required', 'array', "size:{$columnCount}"],
            'matrix_rows.*.involvement.*' => ['boolean'],

            'related_articles' => $this->listRules(),
            'related_articles.*.title' => $this->textRules(),
            'related_articles.*.to' => $this->linkRules(),
            'related_articles.*.publishedAt' => $this->dateRules(),
            'related_articles.*.relativeLabel' => $this->textRules(false, 50),

            'calendar_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'calendar_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'calendar_events' => ['nullable', 'array'],
            'calendar_events.*.date' => $this->dateRules(false),
            'calendar_events.*.title' => $this->textRules(false),

            'teaser' => $this->textRules(false, 1000),
            'is_featured' => ['boolean'],
            'is_influential_weekly' => ['boolean'],
            'show_in_politik' => ['boolean'],
            'politik_order' => ['nullable', 'integer', 'min:1', 'max:4'],
            'status' => $this->statusRules(),
            'catatan_validasi' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
