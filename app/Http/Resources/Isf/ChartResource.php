<?php

namespace App\Http\Resources\Isf;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data Grafik → ISF Insight card/slider payload.
 *
 * @mixin \App\Models\Isf\Chart
 */
class ChartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $linkedArticle = $this->relationLoaded('article') ? $this->article : null;
        $sourceType = $this->source_type ?: ($this->source_url ? 'eksternal' : 'internal');
        $articleUrl = $linkedArticle ? $linkedArticle->publicUrl() : '';
        $readMoreUrl = $articleUrl ?: ($this->read_more_url ?: '');

        $authorName = trim((string) ($this->author_name ?: ($linkedArticle?->author_name ?: '')));
        $authorRole = trim((string) ($this->author_role ?: ($linkedArticle?->author_role ?: '')));
        $authorAvatar = trim((string) ($this->author_avatar ?: ($linkedArticle?->author_avatar ?: '')));

        $sourceHost = '';
        if ($this->source_url) {
            $parsedHost = parse_url((string) $this->source_url, PHP_URL_HOST);
            $sourceHost = $parsedHost ? preg_replace('/^www\./i', '', (string) $parsedHost) : '';
        }

        return [
            'id' => (string) $this->id,
            'title' => $this->title,
            'description' => $this->description ?? '',
            'sourceType' => $sourceType,
            'articleId' => $this->article_id ? (int) $this->article_id : null,
            'article' => $linkedArticle ? [
                'id' => (int) $linkedArticle->id,
                'title' => $linkedArticle->title,
                'slug' => $linkedArticle->slug,
                'to' => $articleUrl,
            ] : null,
            'author' => $authorName !== '' ? [
                'name' => $authorName,
                'role' => $authorRole ?: 'Analis ISF',
                'avatar' => $authorAvatar,
            ] : null,
            'readMoreUrl' => $readMoreUrl,
            'unit' => $this->unit ?? '',
            'sector' => $this->sector ?? '',
            'data' => $this->data ?? [],
            'sourceTitle' => $sourceType === 'internal'
                ? ($linkedArticle?->title ?: 'Sintesis Riset Internal ISF')
                : ($sourceHost ?: 'Rujukan Data Eksternal'),
            'sourceUrl' => $sourceType === 'eksternal' ? ($this->source_url ?? '') : '',
            'is_beranda' => (bool) $this->is_beranda,
            'is_sample' => (bool) $this->is_sample,
            'order' => max(1, (int) ($this->order ?? 1)),
            'status' => $this->status,
            'publishedAt' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
