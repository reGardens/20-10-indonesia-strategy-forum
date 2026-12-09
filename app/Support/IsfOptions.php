<?php

namespace App\Support;

/**
 * Fixed option lists shared by ISF content validation and the CMS forms
 * (mirrored in resources/js/Pages/Cms/Isf/options.js).
 */
final class IsfOptions
{
    /**
     * Content categories (CategoryLabel.vue) = section Beranda = menu navbar.
     * ruu → hukum & ekonomi → kebijakan digabung (migration 2026_11_14_000003).
     */
    public const CATEGORIES = ['politik', 'kebijakan', 'hukum', 'opini', 'survei'];

    /** Alert priorities: merah = Prioritas Tinggi, kuning = Perlu Dipantau. */
    public const PRIORITIES = ['merah', 'kuning'];

    /** Publish status: only "terbit" content is served by the public API. */
    public const STATUSES = ['draf', 'terbit', 'ditolak'];

    /** Legacy Politik subcategory slug aliases -> canonical slugs. */
    public const SUBCATEGORY_FILTER_ALIASES = [
        'eksekutif' => ['eksekutif', 'pemerintahan', 'presiden'],
        'legislatif' => ['legislatif', 'parlemen', 'dpr', 'dpd', 'mpr'],
        'dinamika-partai' => ['dinamika-partai', 'partai'],
        'pemilu-pilkada' => ['pemilu-pilkada', 'pemilu'],
        'kegiatan-istana' => ['kegiatan-istana', 'istana'],
    ];

    /**
     * Expand a canonical/prefixed subcategory slug into all matching DB variants for CMS filtering.
     *
     * @return string[]
     */
    public static function expandSubcategoryFilterCandidates(string $subcategory): array
    {
        $raw = trim($subcategory);
        if ($raw === '') {
            return [];
        }

        $stripped = (string) preg_replace('/^(politik|hukum|kebijakan|opini)-/', '', strtolower($raw));
        $baseVariants = self::SUBCATEGORY_FILTER_ALIASES[$stripped] ?? [$stripped];
        $candidates = [$raw];

        foreach ($baseVariants as $variant) {
            $candidates[] = $variant;
            foreach (['politik', 'hukum', 'kebijakan', 'opini'] as $prefix) {
                $candidates[] = "{$prefix}-{$variant}";
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }
}
