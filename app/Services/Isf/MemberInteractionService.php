<?php

namespace App\Services\Isf;

use App\Models\Isf\Article;
use App\Models\Isf\MemberInteraction;
use App\Models\Isf\Survey;
use App\Models\Isf\Tokoh;
use App\Models\User;
use Illuminate\Support\Collection;

class MemberInteractionService
{
    public function isPureMember(?User $user): bool
    {
        return $user !== null
            && $user->hasRole('member')
            && ! $user->hasAnyRole(['admin', 'super-admin', 'editor']);
    }

    /**
     * Baik role 'member' maupun role 'user' (non-staff) dapat memakai fitur Save & Like konten.
     */
    public function canInteract(?User $user): bool
    {
        return $user !== null
            && $user->hasAnyRole(['member', 'user'])
            && ! $user->hasAnyRole(['admin', 'super-admin', 'editor']);
    }

    /**
     * Resolve ID item (Artikel / Sosok / Survei) dari item_id atau item_slug/path.
     */
    public function resolveItemId(string $itemType, ?int $itemId, ?string $itemSlug = null): ?int
    {
        $slug = $this->extractSlug($itemSlug);

        return match ($itemType) {
            MemberInteraction::ITEM_ARTIKEL => $this->resolveModelId(Article::class, $itemId, $slug),
            MemberInteraction::ITEM_SOSOK => $this->resolveModelId(Tokoh::class, $itemId, $slug),
            MemberInteraction::ITEM_SURVEI => $this->resolveModelId(Survey::class, $itemId, $slug),
            default => null,
        };
    }

    private function resolveModelId(string $modelClass, ?int $itemId, ?string $slug): ?int
    {
        if ($itemId !== null && $itemId > 0) {
            $found = $modelClass::query()->whereKey($itemId)->value('id');
            if ($found) {
                return (int) $found;
            }
        }

        if ($slug !== null && $slug !== '') {
            $found = $modelClass::query()->where('slug', $slug)->value('id');
            if ($found) {
                return (int) $found;
            }
        }

        return null;
    }

    private function extractSlug(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '' || $trimmed === '#' || $trimmed === '/beranda') {
            return null;
        }
        $path = parse_url($trimmed, PHP_URL_PATH) ?: $trimmed;
        $segments = array_values(array_filter(explode('/', trim((string) $path, '/'))));
        if (empty($segments)) {
            return null;
        }
        $last = end($segments);

        return is_string($last) && $last !== '' ? $last : null;
    }

    /**
     * Batch-hydrate Artikel, Sosok, dan Survei agar bebas query N+1.
     *
     * @param  Collection<int, MemberInteraction>  $interactions
     * @return array<string, array<string, mixed>>
     */
    public function hydrateItemsMap(Collection $interactions): array
    {
        $idsByType = [
            MemberInteraction::ITEM_ARTIKEL => [],
            MemberInteraction::ITEM_SOSOK => [],
            MemberInteraction::ITEM_SURVEI => [],
        ];

        foreach ($interactions as $row) {
            if (isset($idsByType[$row->item_type])) {
                $idsByType[$row->item_type][] = (int) $row->item_id;
            }
        }

        $map = [];

        $articleIds = array_values(array_unique($idsByType[MemberInteraction::ITEM_ARTIKEL]));
        if (! empty($articleIds)) {
            $articles = Article::query()->visiblePublic()->whereIn('id', $articleIds)->get([
                'id', 'slug', 'title', 'category', 'subcategory', 'summary', 'author_name', 'image_url', 'published_at', 'link_url',
            ]);
            foreach ($articles as $a) {
                $map[MemberInteraction::ITEM_ARTIKEL.':'.$a->id] = [
                    'id' => $a->id,
                    'slug' => $a->slug,
                    'title' => $a->title,
                    'category' => $a->category,
                    'subtitle' => $a->categoryLabel(),
                    'summary' => (string) ($a->summary ?? ''),
                    'meta_info' => $a->author_name ?: 'Tim Riset ISF',
                    'image_url' => $a->image_url,
                    'to' => $a->publicUrl(),
                    'published_at' => $a->published_at?->format('d M Y'),
                ];
            }
        }

        $sosokIds = array_values(array_unique($idsByType[MemberInteraction::ITEM_SOSOK]));
        if (! empty($sosokIds)) {
            $tokohs = Tokoh::query()->whereIn('id', $sosokIds)->get([
                'id', 'slug', 'name', 'position', 'role_category', 'summary_analysis', 'teaser', 'photo_url',
            ]);
            foreach ($tokohs as $t) {
                $map[MemberInteraction::ITEM_SOSOK.':'.$t->id] = [
                    'id' => $t->id,
                    'slug' => $t->slug,
                    'title' => $t->name,
                    'subtitle' => $t->position ?: 'Profil Sosok',
                    'summary' => (string) ($t->summary_analysis ?: ($t->teaser ?? '')),
                    'meta_info' => $t->role_category ?: 'Sosok',
                    'image_url' => $t->photo_url,
                    'to' => '/sosok/'.$t->slug,
                    'published_at' => null,
                ];
            }
        }

        $surveiIds = array_values(array_unique($idsByType[MemberInteraction::ITEM_SURVEI]));
        if (! empty($surveiIds)) {
            $surveys = Survey::query()->whereIn('id', $surveiIds)->get([
                'id', 'slug', 'title', 'institution', 'topic', 'summary', 'thumbnail_url', 'release_date', 'estimated_minutes',
            ]);
            foreach ($surveys as $s) {
                $map[MemberInteraction::ITEM_SURVEI.':'.$s->id] = [
                    'id' => $s->id,
                    'slug' => $s->slug,
                    'title' => $s->title,
                    'subtitle' => $s->institution ?: 'Survei ISF',
                    'summary' => (string) ($s->summary ?? ''),
                    'meta_info' => $s->topic ? ucfirst($s->topic) : 'Survei',
                    'image_url' => $s->thumbnail_url,
                    'to' => '/survei/'.$s->slug,
                    'published_at' => $s->release_date ? $s->release_date->format('d M Y') : null,
                ];
            }
        }

        return $map;
    }
}
