import { ref } from "vue";
import http from "@/api/http";

/**
 * Option lists for ISF CMS forms and filters.
 * Initialized with default categories (Politik, Hukum, Kebijakan Publik = menu navbar;
 * RUU & Ekonomi sudah digabung dan dihapus)
 * and can be dynamically refreshed from the database.
 */

export const CATEGORIES = [
    { value: "politik", label: "Politik" },
    { value: "kebijakan", label: "Kebijakan Publik" },
    { value: "hukum", label: "Hukum" },
    { value: "opini", label: "Opini Publik" },
];

export const allCategories = ref([...CATEGORIES]);
export const activeCategories = ref([...CATEGORIES]);

/**
 * Fetch latest categories from database (/api/cms/options/categories)
 */
export async function loadCategories() {
    try {
        const res = await http.get("/cms/options/categories");
        const list = res?.data?.data || [];
        if (Array.isArray(list) && list.length > 0) {
            allCategories.value = list;
            // Only top-level / parent categories for the category select options (matches menu rubrik)
            const parents = list.filter((c) => !c.parent_id);
            activeCategories.value =
                parents.length > 0 ? parents : [...CATEGORIES];
            return activeCategories.value;
        }
    } catch (err) {
        // fallback to initial static categories if API fails
    }
    return activeCategories.value;
}

const POLITIK_SUBCATEGORIES = [
    { value: "sorotan", label: "Sorotan" },
    { value: "eksekutif", label: "Eksekutif" },
    { value: "legislatif", label: "Legislatif" },
    { value: "dinamika-partai", label: "Dinamika Partai" },
    { value: "pemilu-pilkada", label: "Pemilu Pilkada" },
    { value: "kegiatan-istana", label: "Kegiatan Istana" },
];

const HUKUM_SUBCATEGORIES = [
    { value: "regulasi", label: "Regulasi & Perundang-undangan" },
    { value: "putusan", label: "Putusan Peradilan" },
    { value: "kasus", label: "Kasus Hukum" },
    { value: "penegakkan-hukum", label: "Penegakkan Hukum" },
];

const KEBIJAKAN_OPINI_SUBCATEGORIES = [
    { value: "politik", label: "Politik" },
    { value: "hukum", label: "Hukum" },
    { value: "korupsi", label: "Korupsi" },
    { value: "ekonomi", label: "Ekonomi" },
    { value: "pemilu", label: "Pemilu" },
    { value: "pendidikan", label: "Pendidikan" },
];

const POLITIK_LEGACY_ALIAS = {
    pemerintahan: "eksekutif",
    presiden: "eksekutif",
    parlemen: "legislatif",
    dpr: "legislatif",
    partai: "dinamika-partai",
    pemilu: "pemilu-pilkada",
    istana: "kegiatan-istana",
};

const RETIRED_SUBCATEGORIES = {
    politik: ["pemilu", "parlemen", "pemerintahan", "partai"],
    opini: ["op-ed", "editorial", "surat-pembaca"],
    kebijakan: ["kesehatan", "pertahanan", "lingkungan"],
};

function normalizeSubcategorySlug(categoryValue, rawSlug) {
    let slug = String(rawSlug || "").toLowerCase().trim();
    const prefix = `${categoryValue}-`;
    if (
        ["politik", "hukum", "kebijakan", "opini"].includes(categoryValue) &&
        slug.startsWith(prefix)
    ) {
        slug = slug.slice(prefix.length);
    }
    return slug;
}

export function normalizeCanonicalSubcategory(categoryValue, rawSlug) {
    const clean = String(rawSlug || "")
        .replace(/^(politik|hukum|kebijakan|opini)-/, "")
        .toLowerCase()
        .trim();
    if (categoryValue === "politik") {
        return POLITIK_LEGACY_ALIAS[clean] || clean;
    }
    return clean;
}

/**
 * Returns available subcategories for a given category slug based on loaded database options or canonical fallbacks.
 */
export function getSubcategoriesFor(categoryValue) {
    const all = allCategories.value || [];
    const parent = all.find((c) => c.value === categoryValue);
    const retired = RETIRED_SUBCATEGORIES[categoryValue] || [];

    let dbSubs = [];
    if (parent?.id) {
        dbSubs = all
            .filter((c) => c.parent_id === parent.id)
            .map((s) => ({
                value: normalizeSubcategorySlug(
                    categoryValue,
                    s.value || s.slug,
                ),
                label: s.label || s.name,
            }))
            .filter((s) => s.value && !retired.includes(s.value));
    }

    const canonicalByCategory = {
        politik: POLITIK_SUBCATEGORIES,
        hukum: HUKUM_SUBCATEGORIES,
        kebijakan: KEBIJAKAN_OPINI_SUBCATEGORIES,
        opini: KEBIJAKAN_OPINI_SUBCATEGORIES,
    };

    const canonical = canonicalByCategory[categoryValue];
    if (canonical) {
        const merged = new Map(canonical.map((s) => [s.value, { ...s }]));
        for (const s of dbSubs) {
            merged.set(s.value, s);
        }
        return Array.from(merged.values());
    }

    return dbSubs;
}

/**
 * Returns deduplicated list of all subcategories across active categories (for CMS filters).
 */
export function getAllSubcategories() {
    const map = new Map();
    const categories = ["politik", "kebijakan", "hukum", "opini"];
    for (const cat of categories) {
        for (const sub of getSubcategoriesFor(cat)) {
            if (!map.has(sub.value)) {
                map.set(sub.value, { ...sub });
            }
        }
    }
    return Array.from(map.values());
}

export function getSubcategoryLabel(categoryValue, subcategorySlug) {
    if (!subcategorySlug) return "";
    const clean = normalizeCanonicalSubcategory(categoryValue, subcategorySlug);
    const list = categoryValue
        ? getSubcategoriesFor(categoryValue)
        : getAllSubcategories();
    const found =
        list.find((s) => s.value === clean) ||
        getAllSubcategories().find((s) => s.value === clean);
    return found?.label || clean.replace(/-/g, " ");
}

export const PRIORITIES = [
    { value: "merah", label: "Prioritas Tinggi (Merah)" },
    { value: "kuning", label: "Perlu Dipantau (Kuning)" },
];

export const STATUSES = [
    { value: "draf", label: "Draf" },
    { value: "terbit", label: "Terbit" },
];

export function categoryLabel(value) {
    const found =
        activeCategories.value.find((c) => c.value === value) ||
        CATEGORIES.find((c) => c.value === value);
    return found?.label || found?.name || value || "-";
}

export function priorityLabel(value) {
    return PRIORITIES.find((p) => p.value === value)?.label || value || "-";
}

export function statusLabel(value) {
    return STATUSES.find((s) => s.value === value)?.label || value || "-";
}
