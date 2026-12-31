<?php

namespace App\Http\Resources\Isf;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tokoh → "Profil & Tokoh Pekan Ini" page shape.
 *
 * @mixin \App\Models\Isf\Tokoh
 */
class TokohResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'position' => $this->position,
            'photoAlt' => $this->photo_alt ?? "Foto profil {$this->name}",
            'photoUrl' => $this->photo_url,
            'photoFocal' => $this->photo_focal,
            'stats' => $this->stats ?? [],
            'skorSorotan' => [
                'value' => $this->skor_value,
                'period' => $this->skor_period,
                'explanation' => $this->skor_explanation,
            ],
            'policyMatrix' => [
                'columns' => $this->matrix_columns ?? [],
                'rows' => $this->matrix_rows ?? [],
            ],
            'relatedArticles' => $this->related_articles ?? [],
            'calendar' => [
                'year' => $this->calendar_year,
                'month' => $this->calendar_month,
                'events' => $this->calendar_events ?? [],
            ],
        ];
    }

    /**
     * Beranda "Direktori Sosok" card (1:1 carousel, kategori sosok + nama + jabatan).
     */
    public function pekanIniItem(array $roleCategoryMap = []): array
    {
        $categoryLabels = $this->roleCategoryLabels($roleCategoryMap);
        $primaryCategory = $this->role_category ?: 'tokoh';
        $categoryLabel = $categoryLabels[0]
            ?? (Tokoh::ROLE_CATEGORIES[$primaryCategory] ?? ucwords(str_replace('-', ' ', $primaryCategory)));

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'type' => 'tokoh',
            'role_category' => $primaryCategory,
            'categoryLabel' => $categoryLabel,
            'title' => $this->name,
            'name' => $this->name,
            'position' => $this->position ?: '',
            'photo_url' => $this->photo_url,
            'imageUrl' => $this->photo_url,
            'photo_alt' => $this->photo_alt ?: $this->name,
            'photo_focal_x' => $this->photo_focal_x,
            'photo_focal_y' => $this->photo_focal_y,
            'to' => "/sosok/{$this->slug}",
        ];
    }
}
