<script setup>
import { ref, computed, onMounted } from "vue";
import { IconDownload } from "@tabler/icons-vue";
import { getInfografik } from "@/api/services/isfPublicService";
import { useIsfContent } from "@/Composables/useIsfContent";
import { formatDate } from "@/Utils/formatters";
import {
    CategoryLabel,
    ImagePlaceholder,
    InfografikSkeleton,
    IsfLink,
} from "@/Components/Isf";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";

const { data, status, load } = useIsfContent(() => getInfografik());
onMounted(load);

const selectedCategory = ref("semua");
const selectedImage = ref(null);

const CATEGORY_MAP = {
    politik: { key: "politik", label: "Politik" },
    hukum: { key: "hukum", label: "Hukum" },
    ruu: { key: "hukum", label: "Hukum" },
    kebijakan: { key: "kebijakan", label: "Kebijakan Publik" },
    ekonomi: { key: "kebijakan", label: "Kebijakan Publik" },
    "kebijakan-publik": { key: "kebijakan", label: "Kebijakan Publik" },
    opini: { key: "opini", label: "Opini Publik" },
    "opini-publik": { key: "opini", label: "Opini Publik" },
    survei: { key: "survei", label: "Survei" },
};

const VISUAL_TYPE_LABELS = {
    "peta-regulasi": "Peta Regulasi",
    "data-angka": "Data & Angka",
    linimasa: "Linimasa",
    "perbandingan-kebijakan": "Perbandingan Kebijakan",
};

function normalizeCategoryKey(raw) {
    const k = String(raw || "").toLowerCase().trim();
    return CATEGORY_MAP[k]?.key || k;
}

function getCategoryLabel(raw) {
    const k = String(raw || "").toLowerCase().trim();
    return CATEGORY_MAP[k]?.label || raw || "Infografik";
}

const categories = computed(() => {
    const items = data.value?.data || [];
    const seen = new Map();
    for (const i of items) {
        if (!i.category) continue;
        const normKey = normalizeCategoryKey(i.category);
        if (!seen.has(normKey)) {
            seen.set(normKey, { value: normKey, label: getCategoryLabel(i.category) });
        }
    }
    return [{ value: "semua", label: "Semua" }, ...Array.from(seen.values())];
});

const filteredList = computed(() => {
    const items = data.value?.data || [];
    if (selectedCategory.value === "semua") return items;
    return items.filter(
        (i) => normalizeCategoryKey(i.category) === selectedCategory.value,
    );
});

function openImage(item) {
    selectedImage.value = item;
}

function closeImage() {
    selectedImage.value = null;
}
</script>

<template>
    <InfografikSkeleton v-if="status === 'loading'" />
    <div
        v-else
        class="isf-mobile-gutter mx-auto w-full max-w-[1400px] px-4 py-3 lg:px-6 sm:py-8 lg:py-10"
    >
        <!-- Breadcrumb & Back -->
        <div
            class="mb-3 sm:mb-6 flex items-center justify-between border-b border-neutral-300 pb-2 sm:pb-3"
        >
            <nav
                aria-label="Breadcrumb"
                class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-neutral-500 leading-none"
            >
                <router-link
                    to="/beranda"
                    class="hover:text-isf-red transition-colors"
                    >Beranda</router-link
                >
                <span>/</span>
                <span class="text-neutral-900 font-bold">Infografik</span>
            </nav>
            <router-link
                to="/beranda"
                class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-isf-red hover:text-isf-red-dark transition-colors"
            >
                ← Kembali ke Beranda
            </router-link>
        </div>

        <!-- Page Header -->
        <header class="mb-8 max-w-3xl">
            <p
                class="isf-label text-isf-red uppercase tracking-widest font-bold"
            >
                Pusat Visualisasi Data
            </p>
            <h1
                class="isf-headline font-headline text-[32px] sm:text-[42px] leading-tight text-neutral-900 mt-1"
            >
                Infografik Regulasi &amp; Kebijakan
            </h1>
            <p
                class="mt-2 text-sm sm:text-base font-serif text-neutral-600 leading-relaxed line-clamp-3"
            >
                Visualisasi data komprehensif, peta regulasi nasional, dan
                intisari kebijakan strategis yang disajikan secara terstruktur
                dan berbasis fakta.
            </p>

            <!-- Category Filter Pills (standar label Kebijakan Publik, dll.) -->
            <div v-if="categories.length > 2" class="mt-6 flex flex-wrap gap-2">
                <button
                    v-for="cat in categories"
                    :key="cat.value"
                    type="button"
                    @click="selectedCategory = cat.value"
                    class="px-3.5 py-1.5 rounded-full text-xs font-bold uppercase tracking-wider transition-all cursor-pointer"
                    :class="
                        selectedCategory === cat.value
                            ? 'bg-isf-red text-white shadow-xs'
                            : 'bg-neutral-100 text-neutral-600 hover:bg-neutral-200'
                    "
                >
                    {{ cat.label }}
                </button>
            </div>
        </header>

        <!-- Error state -->
        <div v-if="status === 'error'" class="py-16 max-w-xl mx-auto">
            <ErrorMessage
                message="Gagal memuat infografik. Periksa koneksi internet Anda dan coba lagi."
                retryable
                @retry="load"
            />
        </div>

        <!-- Empty State -->
        <div
            v-else-if="!filteredList.length"
            class="py-16 text-center border border-dashed border-neutral-300"
        >
            <p class="text-neutral-500 font-medium text-sm">
                Belum ada infografik yang dipublikasikan dalam kategori ini.
            </p>
        </div>

        <!-- Infographics Grid -->
        <div
            v-else
            class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 lg:gap-8"
        >
            <article
                v-for="item in filteredList"
                :key="item.id || item.slug || item.title"
                class="group flex flex-col justify-between border border-neutral-300 bg-white overflow-hidden shadow-2xs hover:shadow-md hover:border-neutral-400 transition-all"
            >
                <!-- Gambar dengan ImagePlaceholder + @error safe fallback -->
                <button
                    type="button"
                    class="relative block w-full aspect-[4/3] bg-neutral-100 overflow-hidden cursor-zoom-in focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-isf-red"
                    :aria-label="`Perbesar visual: ${item.title}`"
                    @click="openImage(item)"
                >
                    <ImagePlaceholder
                        :src="item.thumbnailUrl || item.imageUrl || ''"
                        :label="item.alt || item.title"
                        aspect="card"
                        bare
                        class="w-full h-full transition-transform duration-300 group-hover:scale-105"
                    />
                    <span
                        v-if="item.visualType && VISUAL_TYPE_LABELS[item.visualType]"
                        class="absolute top-2.5 left-2.5 px-2 py-0.5 rounded bg-black/75 text-white font-ui text-[9px] font-bold uppercase tracking-wider"
                    >
                        {{ VISUAL_TYPE_LABELS[item.visualType] }}
                    </span>
                    <div
                        class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition-colors flex items-center justify-center opacity-0 group-hover:opacity-100"
                    >
                        <span
                            class="px-3 py-1.5 rounded-full bg-white/95 text-neutral-900 font-ui text-xs font-bold shadow-sm"
                        >
                            🔍 Perbesar Visual
                        </span>
                    </div>
                </button>

                <div
                    class="p-4 sm:p-5 flex-1 flex flex-col justify-between space-y-3"
                >
                    <div>
                        <CategoryLabel :category="item.categoryLabel || item.category" />
                        <h2
                            class="isf-headline mt-1.5 text-[21px] sm:text-[20px] lg:text-[19px] xl:text-[18px] leading-snug font-bold text-neutral-900"
                        >
                            <IsfLink
                                :to="item.to || '/infografik'"
                                class="hover:text-isf-red transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2"
                            >
                                {{ item.title }}
                            </IsfLink>
                        </h2>
                        <p v-if="item.caption" class="mt-1.5 text-xs font-serif text-neutral-600 line-clamp-2">
                            {{ item.caption }}
                        </p>
                    </div>
                    <div
                        class="flex items-center justify-between gap-3 border-t border-neutral-200 pt-2.5"
                    >
                        <time
                            v-if="item.publishedAt"
                            :datetime="item.publishedAt"
                            class="isf-byline isf-date block text-neutral-500"
                        >
                            {{ formatDate(item.publishedAt) }}
                        </time>
                        <IsfLink
                            :to="item.to || '/infografik'"
                            class="ml-auto shrink-0 font-ui text-[10px] font-bold uppercase tracking-[0.12em] text-isf-red hover:text-isf-red-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2"
                            :aria-label="`Lihat detail infografik: ${item.title}`"
                        >
                            Lihat detail →
                        </IsfLink>
                    </div>
                </div>
            </article>
        </div>

        <!-- Lightbox Modal for Full View -->
        <div
            v-if="selectedImage"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 backdrop-blur-xs p-4 sm:p-8"
            @click.self="closeImage"
        >
            <div
                class="relative max-w-5xl w-full max-h-[90vh] flex flex-col bg-neutral-950 overflow-hidden shadow-2xl border border-neutral-800 animate-in fade-in zoom-in-95 duration-150"
            >
                <div
                    class="flex items-center justify-between px-6 py-4 border-b border-neutral-800 bg-neutral-900/90 text-white"
                >
                    <div class="min-w-0 pr-4">
                        <span
                            class="text-[10px] font-bold text-isf-red uppercase tracking-wider"
                        >
                            {{ getCategoryLabel(selectedImage.category) }}
                        </span>
                        <h3
                            class="text-base sm:text-lg font-bold truncate text-neutral-100"
                        >
                            {{ selectedImage.title }}
                        </h3>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a
                            v-if="selectedImage.imageUrl"
                            :href="selectedImage.imageUrl"
                            download
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-isf-red hover:bg-isf-red-dark text-white text-xs font-bold transition-colors"
                        >
                            <IconDownload class="h-3.5 w-3.5" aria-hidden="true" />
                            Unduh
                        </a>
                        <button
                            type="button"
                            @click="closeImage"
                            class="h-9 w-9 rounded-full bg-neutral-800 hover:bg-neutral-700 text-neutral-300 hover:text-white flex items-center justify-center transition-colors text-lg font-bold cursor-pointer"
                            aria-label="Tutup"
                        >
                            ✕
                        </button>
                    </div>
                </div>
                <div
                    class="flex-1 overflow-auto p-4 flex items-center justify-center bg-black/60"
                >
                    <img
                        v-if="selectedImage.imageUrl"
                        :src="selectedImage.imageUrl"
                        :alt="selectedImage.alt || selectedImage.title"
                        class="max-w-full max-h-[75vh] object-contain shadow-lg"
                    />
                    <ImagePlaceholder
                        v-else
                        :label="selectedImage.alt || selectedImage.title"
                        aspect="news"
                        class="max-w-lg"
                    />
                </div>
                <div
                    class="px-6 py-3 bg-neutral-900/90 border-t border-neutral-800 text-xs text-neutral-400 flex items-center justify-between gap-4"
                >
                    <span class="truncate">{{ selectedImage.caption || selectedImage.alt || selectedImage.title }}</span>
                    <span class="shrink-0">{{ formatDate(selectedImage.publishedAt) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
