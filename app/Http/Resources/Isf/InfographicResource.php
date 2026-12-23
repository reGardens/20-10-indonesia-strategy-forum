<?php

namespace App\Http\Resources\Isf;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Infografik → Beranda "Infografik Terbaru", arsip /infografik, dan detail /infografik/{slug}.
 *
 * @mixin \App\Models\Isf\Infographic
 */
class InfographicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $cardImage = $this->thumbnail_url ?: $this->image_url;

        return [
            'id' => (int) $this->id,
            'slug' => $this->slug,
            'to' => $this->publicUrl(),
            'title' => $this->title,
            'category' => $this->category,
            'categoryLabel' => $this->categoryLabel(),
            'publishedAt' => $this->published_at?->format('Y-m-d'),
            'alt' => $this->image_alt,
            'imageUrl' => $this->image_url,
            'thumbnailUrl' => $cardImage,
            'caption' => $this->caption,
            'summaryBody' => $this->summary_body,
            'sourceName' => $this->source_name,
            'dataPeriod' => $this->data_period,
            'methodologyNote' => $this->methodology_note,
            'creditTeam' => $this->credit_team ?: 'Tim Editorial ISF',
            'curatorName' => $this->curator_name ?? '',
            'visualType' => $this->visual_type,
            'issues' => $this->issues ?? [],
            'metaTitle' => $this->meta_title,
            'metaDescription' => $this->meta_description,
            'mockupData' => $this->mockup_data,
            'showInBeranda' => (bool) $this->show_in_beranda,
            'berandaOrder' => $this->beranda_order ? (int) $this->beranda_order : null,
        ];
    }
}
