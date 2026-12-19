<?php

namespace App\Support;

use App\Models\Isf\Category;

/**
 * Kategori artikel publik ISF = menu navbar (1 banding 1), SATU nama per kategori:
 * nama yang sama dipakai di navbar, breadcrumb, judul halaman, kicker kartu, dan CMS.
 *
 *   /artikel/{kategori}         = daftar artikel kategori (mis. /artikel/hukum)
 *   /artikel/{kategori}/{slug}  = detail artikel; breadcrumb kategori → /artikel/{kategori}
 *
 * Kategori lama "ruu" & "ekonomi" sudah digabung (migration 2026_11_14_000003);
 * LEGACY dipakai untuk mengalihkan URL lama /artikel/ruu/... & /artikel/ekonomi/...
 */
final class IsfRubrik
{
    /** Kategori (= IsfOptions::CATEGORIES) → nama (title = label = menu navbar) & deskripsi. */
    public const CATEGORIES = [
        'politik' => [
            'title' => 'Politik',
            'label' => 'Politik',
            'description' => 'Dinamika parlemen, partai, koalisi, dan arah legislasi nasional.',
        ],
        'hukum' => [
            'title' => 'Hukum',
            'label' => 'Hukum',
            'description' => 'Analisis yuridis, RUU, putusan pengadilan, dan kepatuhan regulasi.',
        ],
        'kebijakan' => [
            'title' => 'Kebijakan Publik',
            'label' => 'Kebijakan Publik',
            'description' => 'Kebijakan pemerintah, ekonomi, fiskal, dan dampaknya bagi dunia usaha.',
        ],
        'opini' => [
            'title' => 'Opini Publik',
            'label' => 'Opini Publik',
            'description' => 'Wadah pemikiran kritis, pandangan resmi redaksi, dan suara kontribusi publik.',
        ],
        'survei' => [
            'title' => 'Survei',
            'label' => 'Survei',
            'description' => 'Dashboard temuan survei opini publik nasional dan regional dari ISF dan lembaga terpercaya.',
        ],
    ];

    /** Kategori lama → kategori gabungan. */
    public const LEGACY = [
        'ruu' => 'hukum',
        'ekonomi' => 'kebijakan',
        'opini-publik' => 'opini',
    ];

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::CATEGORIES);
    }

    public static function exists(?string $category): bool
    {
        return $category !== null && isset(self::CATEGORIES[$category]);
    }

    /** Kategori aktif untuk sebuah nilai (termasuk kategori lama & rubrik_key CMS), null bila tidak dikenal. */
    public static function resolve(?string $category): ?string
    {
        $key = strtolower(trim((string) $category));
        $key = self::LEGACY[$key] ?? $key;

        if (self::exists($key)) {
            return $key;
        }

        if ($key !== '') {
            try {
                $rubrikKey = Category::query()
                    ->whereNull('parent_id')
                    ->where('slug', $key)
                    ->whereNotNull('rubrik_key')
                    ->value('rubrik_key');
                if (is_string($rubrikKey) && self::exists($rubrikKey)) {
                    return $rubrikKey;
                }
            } catch (\Throwable) {
                // ignore when table unavailable
            }
        }

        return null;
    }

    /** Slug dasar tanpa memanggil query CMS agar tidak terjadi rekursi. @return string[] */
    private static function baseSlugs(string $category): array
    {
        return array_values(array_unique([
            $category,
            ...array_keys(array_filter(self::LEGACY, fn ($to) => $to === $category)),
        ]));
    }

    /** Nilai kolom category yang termasuk kategori ini (kategori + nilai lama + slug CMS terkini). @return string[] */
    public static function categories(string $category): array
    {
        $list = self::baseSlugs($category);
        if ($cmsCat = self::cmsCategory($category)) {
            if (is_string($cmsCat->slug) && trim($cmsCat->slug) !== '') {
                $list[] = strtolower(trim($cmsCat->slug));
            }
        }

        return array_values(array_unique($list));
    }

    public static function path(string $category): string
    {
        $cmsCat = self::cmsCategory($category);
        if ($cmsCat && trim((string) $cmsCat->slug) !== '') {
            return '/artikel/' . ltrim(trim((string) $cmsCat->slug), '/');
        }

        return '/artikel/' . $category;
    }

    /** URL halaman rubrik publik (mengikuti slug kategori CMS bila ada). */
    public static function rubrikPath(string $category): string
    {
        $cmsCat = self::cmsCategory($category);
        if ($cmsCat && trim((string) $cmsCat->slug) !== '') {
            return '/' . ltrim(trim((string) $cmsCat->slug), '/');
        }

        return match ($category) {
            'kebijakan' => '/kebijakan-publik',
            'opini' => '/opini-publik',
            default => '/' . ltrim($category, '/'),
        };
    }

    /** Ambil data kategori induk live dari CMS (`isf_categories`) bila tersedia. */
    public static function cmsCategory(string $category): ?Category
    {
        $slugs = self::baseSlugs($category);
        if ($category === 'kebijakan') {
            $slugs[] = 'kebijakan-publik';
        } elseif ($category === 'opini') {
            $slugs[] = 'opini-publik';
        } elseif ($category === 'kebijakan-publik') {
            $slugs[] = 'kebijakan';
        } elseif ($category === 'opini-publik') {
            $slugs[] = 'opini';
        }

        try {
            $rows = Category::query()
                ->whereNull('parent_id')
                ->where(function ($q) use ($category, $slugs) {
                    $q->where('rubrik_key', $category)
                        ->orWhereIn('slug', array_values(array_unique($slugs)));
                })
                ->get(['id', 'slug', 'rubrik_key', 'name', 'description']);

            return $rows->firstWhere('rubrik_key', $category)
                ?? $rows->firstWhere('slug', $category)
                ?? $rows->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Label pendek untuk kicker kartu & judul section (mengikuti nama CMS bila ada). */
    public static function label(string $category): string
    {
        $cmsName = self::cmsCategory($category)?->name;
        if (is_string($cmsName) && trim($cmsName) !== '') {
            return trim($cmsName);
        }

        return self::CATEGORIES[$category]['label'] ?? ucfirst($category);
    }

    /** Bentuk publik {key, title, label, description, to}. */
    public static function summary(string $category): ?array
    {
        if (!self::exists($category)) {
            return null;
        }

        $cmsCat = self::cmsCategory($category);
        $name = ($cmsCat && trim((string) $cmsCat->name) !== '')
            ? trim((string) $cmsCat->name)
            : self::CATEGORIES[$category]['title'];
        $desc = ($cmsCat && trim((string) $cmsCat->description) !== '')
            ? trim((string) $cmsCat->description)
            : self::CATEGORIES[$category]['description'];

        return [
            'key' => $category,
            'title' => $name,
            'label' => $name,
            'description' => $desc,
            'to' => self::path($category),
        ];
    }
}
