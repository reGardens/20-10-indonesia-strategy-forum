<?php

namespace App\Http\Resources\Isf;

use App\Models\Isf\Chart;
use App\Models\Isf\Tokoh;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data Grafik → ISF Insight card/slider payload (3-Lapis, Multi-Sosok, Hierarchical Rating).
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
        $readMoreUrl = $sourceType === 'internal'
            ? $articleUrl
            : ($articleUrl ?: ($this->read_more_url ?: ''));

        $authorName = trim((string) ($this->author_name ?: ($linkedArticle?->author_name ?: '')));
        $authorRole = trim((string) ($this->author_role ?: ($linkedArticle?->author_role ?: '')));
        $authorAvatar = trim((string) ($this->author_avatar ?: ($linkedArticle?->author_avatar ?: '')));

        $sourceHost = '';
        if ($this->source_url) {
            $parsedHost = parse_url((string) $this->source_url, PHP_URL_HOST);
            $sourceHost = $parsedHost ? preg_replace('/^www\./i', '', (string) $parsedHost) : '';
        }

        $rawRows = is_array($this->data) ? $this->data : [];
        $cardSosoks = $this->publicSosoksPayload();
        $sosokMap = collect($cardSosoks)->keyBy('id');

        $missingRowSosokIds = collect($rawRows)
            ->pluck('sosok_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0 && ! $sosokMap->has($id))
            ->unique()
            ->values();

        if ($missingRowSosokIds->isNotEmpty()) {
            $extraSosoks = Tokoh::query()
                ->terbit()
                ->whereIn('id', $missingRowSosokIds->all())
                ->get(['id', 'slug', 'name', 'position', 'photo_url', 'photo_focal', 'status']);
            foreach ($extraSosoks as $extra) {
                $formatted = Chart::formatPublicSosok($extra);
                $sosokMap->put($formatted['id'], $formatted);
            }
        }

        $enrichedData = array_map(function ($row) use ($sosokMap) {
            if (! is_array($row)) {
                return $row;
            }
            $rowSosokId = isset($row['sosok_id']) ? (int) $row['sosok_id'] : 0;
            if ($rowSosokId > 0 && $sosokMap->has($rowSosokId)) {
                $row['sosok'] = $sosokMap->get($rowSosokId);
            }
            return $row;
        }, $rawRows);

        return [
            'id' => (string) $this->id,
            'title' => $this->title,
            'aspekEvaluasi' => $this->aspek_evaluasi ?? '',
            'description' => $this->description ?? '',
            'sourceType' => $sourceType,
            'articleId' => $this->article_id ? (int) $this->article_id : null,
            'article' => $linkedArticle ? [
                'id' => (int) $linkedArticle->id,
                'title' => $linkedArticle->title,
                'slug' => $linkedArticle->slug,
                'to' => $articleUrl,
            ] : null,
            'sosoks' => $cardSosoks,
            'author' => $authorName !== '' ? [
                'name' => $authorName,
                'role' => $authorRole ?: 'Analis ISF',
                'avatar' => $authorAvatar,
            ] : null,
            'readMoreUrl' => $readMoreUrl,
            'unit' => $this->unit ?? '',
            'isShareMode' => (bool) ($this->is_share_mode ?? true),
            'verdict' => $this->resolveHierarchicalVerdict($rawRows),
            'sector' => $this->sector ?? '',
            'data' => $enrichedData,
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
