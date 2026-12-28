<script setup>
/**
 * SearchView.vue
 *
 * Halaman Pencarian Konten Strategis ISF:
 * - Mengagregasi: Artikel, Profil Tokoh, Survei, Infografik, Briefing, dan Video.
 * - Rekomendasi Kata Kunci Populer dinamis dari konten aktif di database.
 * - Tampilan kartu hasil dengan cuplikan (snippet), kicker, byline, dan gambar.
 */
import { ref, computed, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { searchContent } from "@/api/services/isfPublicService";
import { formatDate } from "@/Utils/formatters";
import { IsfLink, SosokTerkaitLinks, CardSaveLikeActions } from "@/Components/Isf";

const route = useRoute();
const router = useRouter();

const inputQuery = ref((route.query.q || "").toString());
const executedQuery = ref((route.query.q || "").toString());
const activeType = ref((route.query.type || "semua").toString().toLowerCase());
const loading = ref(false);
const searchPerformed = ref(false);

const results = ref([]);
const visibleCount = ref(15);
const displayedResults = computed(() => results.value.slice(0, visibleCount.value));

function loadMore() {
    visibleCount.value += 10;
}

const suggestions = ref({});
const popularKeywords = ref([]);
const visibleSuggestions = computed(() => {
    const out = {};
    for (const [category, tags] of Object.entries(suggestions.value || {})) {
        if (Array.isArray(tags) && tags.length > 0) {
            out[category] = tags;
        }
    }
    return out;
});
const hasSuggestions = computed(() => Object.keys(visibleSuggestions.value).length > 0);

// Hanya respons dari permintaan terakhir yang dipakai (ganti kata kunci cepat tidak menampilkan hasil lama).
let latestRequest = 0;
const loadError = ref(false);

async function fetchResults(q, type) {
    const requestId = ++latestRequest;
    loading.value = true;
    loadError.value = false;
    try {
        const res = await searchContent({
            q: q || "",
            type: type && type !== "semua" ? type : undefined,
            tag: (route.query.tag || "").toString().trim() || undefined,
        });
        if (requestId !== latestRequest) return;

        results.value = res?.data || [];
        executedQuery.value = q || "";
        visibleCount.value = 15;
        if (res?.suggestions && typeof res.suggestions === "object") {
            suggestions.value = res.suggestions;
        }
        if (Array.isArray(res?.popularKeywords)) {
            popularKeywords.value = res.popularKeywords;
        }
        searchPerformed.value = true;
    } catch {
        if (requestId !== latestRequest) return;
        results.value = [];
        loadError.value = true;
    } finally {
        if (requestId === latestRequest) loading.value = false;
    }
}

function handleSearchSubmit() {
    const q = inputQuery.value.trim();
    const sameQuery = q === (route.query.q || "").toString();
    if (sameQuery) {
        fetchResults(q, activeType.value);
        return;
    }
    router.push({
        path: "/pencarian",
        query: {
            ...(q ? { q } : {}),
            ...(activeType.value !== "semua" ? { type: activeType.value } : {}),
        },
    });
}

function applyKeyword(keyword) {
    inputQuery.value = keyword;
    const sameQuery = keyword === (route.query.q || "").toString();
    if (sameQuery) {
        fetchResults(keyword, activeType.value);
        return;
    }
    router.push({
        path: "/pencarian",
        query: {
            q: keyword,
            ...(activeType.value !== "semua" ? { type: activeType.value } : {}),
        },
    });
}

function clearQuery() {
    inputQuery.value = "";
    if (!route.query.q) {
        fetchResults("", activeType.value);
        return;
    }
    router.push({
        path: "/pencarian",
        query: activeType.value !== "semua" ? { type: activeType.value } : {},
    });
}

function getTypeBadgeClass(type) {
    switch (type) {
        case "artikel":
            return "bg-red-50 text-red-700 border-red-200";
        case "tokoh":
            return "bg-blue-50 text-blue-700 border-blue-200";
        case "survei":
            return "bg-purple-50 text-purple-700 border-purple-200";
        case "infografik":
            return "bg-emerald-50 text-emerald-700 border-emerald-200";
        case "briefing":
            return "bg-amber-50 text-amber-800 border-amber-200";
        case "video":
            return "bg-slate-900 text-white border-slate-700";
        default:
            return "bg-neutral-100 text-neutral-800 border-neutral-200";
    }
}

watch(
    () => [route.query.q, route.query.type, route.query.tag],
    ([newQ, newType, newTag]) => {
        const qStr = (newQ || newTag || "").toString();
        const typeStr = (newType || "semua").toString().toLowerCase();
        inputQuery.value = qStr;
        activeType.value = typeStr;
        fetchResults(qStr, typeStr);
    },
    // immediate: memuat hasil awal saat halaman dibuka (tidak perlu onMounted terpisah → tidak ada request ganda).
    { immediate: true },
);
</script>

<template>
    <div class="isf-content-layer font-ui isf-search-page w-full bg-neutral-50/40 min-h-screen">
        <!-- Top Heading & Search Bar -->
        <div class="border-b border-neutral-300 bg-white">
            <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 py-6 sm:py-8">
                <div class="w-full">
                    <h1
                        class="isf-headline font-headline text-2xl sm:text-3xl lg:text-4xl leading-tight text-neutral-950 font-bold"
                    >
                        Pencarian Konten
                    </h1>
                    <p
                        class="mt-2 font-serif text-sm sm:text-base text-neutral-600 leading-relaxed max-w-3xl"
                    >
                        Akses menyeluruh ke seluruh arsip artikel analisis,
                        profil tokoh, survei, infografik data, briefing regulasi, dan
                        video investigatif Indonesia Strategy Forum.
                    </p>
                </div>

                <!-- Main Search Input Bar -->
                <div class="mt-6 w-full">
                    <form
                        role="search"
                        class="flex flex-col sm:flex-row gap-2.5"
                        @submit.prevent="handleSearchSubmit"
                    >
                        <div class="relative flex-1">
                            <div
                                class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-neutral-400"
                            >
                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <circle
                                        cx="11"
                                        cy="11"
                                        r="7"
                                        stroke-width="2"
                                    />
                                    <path
                                        d="m16.5 16.5 4.5 4.5"
                                        stroke-width="2"
                                        stroke-linecap="round"
                                    />
                                </svg>
                            </div>
                            <input
                                id="search-page-input"
                                v-model="inputQuery"
                                type="text"
                                inputmode="search"
                                placeholder="Cari isu, undang-undang, nama tokoh, kebijakan, atau topik..."
                                class="w-full border border-neutral-300 bg-white py-3 pl-11 pr-10 text-sm font-ui text-neutral-900 placeholder:text-neutral-400 shadow-xs focus:border-isf-red focus:outline-none focus:ring-2 focus:ring-isf-red/20 transition-all"
                            />
                            <button
                                v-if="inputQuery"
                                type="button"
                                @click="clearQuery"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-neutral-400 hover:text-neutral-700 cursor-pointer"
                                aria-label="Hapus kata kunci"
                            >
                                <svg
                                    class="h-4 w-4"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center gap-2 rounded-md bg-isf-red px-6 py-3 font-ui text-xs sm:text-sm font-bold uppercase tracking-[0.1em] text-white shadow-xs transition-colors hover:bg-isf-red-dark focus:outline-none focus:ring-2 focus:ring-isf-red focus:ring-offset-2 shrink-0 cursor-pointer"
                        >
                            <svg
                                class="h-4 w-4"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <circle
                                    cx="11"
                                    cy="11"
                                    r="7"
                                    stroke-width="2"
                                />
                                <path
                                    d="m16.5 16.5 4.5 4.5"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                />
                            </svg>
                            Cari Konten
                        </button>
                    </form>

                    <!-- Status Jumlah Hasil di Bawah Input Pencarian -->
                    <div
                        v-if="searchPerformed"
                        class="mt-3.5 text-sm sm:text-[15px] text-neutral-600 font-ui leading-relaxed"
                    >
                        Menampilkan
                        <strong class="text-neutral-950 font-bold">{{
                            displayedResults.length
                        }}</strong>
                        dari
                        <strong class="text-neutral-950 font-bold">{{
                            results.length
                        }}</strong>
                        hasil
                        <span v-if="executedQuery">
                            untuk "<strong class="text-neutral-950 font-bold">{{
                                executedQuery
                            }}</strong
                            >"</span
                        >
                    </div>
                </div>
            </div>
        </div>

        <!-- Content Section -->
        <main class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12 py-6 sm:py-8 space-y-6 sm:space-y-8">
            <!-- Rekomendasi Kata Kunci Populer -->
            <section
                v-if="hasSuggestions"
                aria-labelledby="popular-keywords-heading"
                class="border border-neutral-200 bg-white p-4 sm:p-5 shadow-xs"
            >
                <div
                    class="flex items-center justify-between border-b border-neutral-200 pb-3 mb-4"
                >
                    <div class="flex items-center gap-2">
                        <span class="isf-dot-outline" aria-hidden="true"></span>
                        <h2
                            id="popular-keywords-heading"
                            class="font-ui text-xs sm:text-[13px] font-bold uppercase tracking-[0.12em] text-neutral-900"
                        >
                            Rekomendasi Kata Kunci Populer
                        </h2>
                    </div>
                    <span
                        class="text-[11px] text-neutral-500 font-ui hidden sm:inline"
                    >
                        Klik kata kunci untuk pencarian instan
                    </span>
                </div>

                <!-- Grid Kolom Rekomendasi berdasarkan Konten Aktif -->
                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4"
                >
                    <div
                        v-for="(tags, category) in visibleSuggestions"
                        :key="category"
                        class="border border-neutral-200/80 bg-neutral-50/50 p-3 flex flex-col justify-between"
                    >
                        <div>
                            <div
                                class="font-ui text-[10px] font-bold uppercase tracking-wider text-isf-red pb-2 border-b border-neutral-200 mb-2.5"
                            >
                                {{ category }}
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="tag in tags"
                                    :key="tag"
                                    type="button"
                                    @click="applyKeyword(tag)"
                                    :class="[
                                        'px-2 py-1 text-[11px] font-ui transition-all text-left cursor-pointer border',
                                        inputQuery.toLowerCase() ===
                                        tag.toLowerCase()
                                            ? 'bg-isf-red text-white border-isf-red font-bold shadow-xs'
                                            : 'bg-white text-neutral-700 border-neutral-200 hover:border-isf-red/50 hover:bg-neutral-100 hover:text-neutral-900',
                                    ]"
                                    :title="`Cari topik '${tag}'`"
                                >
                                    {{ tag }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Loading Skeleton -->
            <div v-if="loading" class="space-y-4 animate-pulse" aria-busy="true">
                <div
                    v-for="n in 4"
                    :key="n"
                    class="border border-neutral-200 bg-white p-4 sm:p-5 shadow-xs flex flex-row gap-3 sm:gap-5 items-start"
                >
                    <div
                        class="w-20 sm:w-32 md:w-36 aspect-square bg-neutral-200 shrink-0"
                    ></div>
                    <div class="flex-1 space-y-2.5 min-w-0">
                        <div class="flex items-center gap-2">
                            <div class="h-4 w-16 bg-neutral-200"></div>
                            <div class="h-3 w-20 bg-neutral-200"></div>
                        </div>
                        <div class="h-5 sm:h-6 w-11/12 bg-neutral-300"></div>
                        <div class="h-5 sm:h-6 w-2/3 bg-neutral-300"></div>
                        <div class="h-3.5 w-full bg-neutral-100"></div>
                        <div class="pt-2 border-t border-neutral-100 flex items-center justify-between">
                            <div class="h-3 w-28 bg-neutral-200"></div>
                            <div class="h-3 w-20 bg-neutral-200"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Error State: API gagal (bukan "tidak ditemukan") -->
            <div
                v-else-if="loadError"
                role="alert"
                class="border border-dashed border-neutral-300 bg-white p-10 text-center shadow-xs"
            >
                <h3
                    class="isf-headline font-headline text-lg sm:text-xl font-bold text-neutral-900"
                >
                    Pencarian gagal dimuat
                </h3>
                <p
                    class="mt-1.5 font-serif text-sm text-neutral-600 max-w-md mx-auto"
                >
                    Terjadi kendala saat menghubungi server. Silakan coba lagi.
                </p>
                <button
                    type="button"
                    @click="fetchResults(inputQuery.trim(), activeType)"
                    class="mt-5 rounded-md bg-isf-red px-5 py-2 font-ui text-xs font-bold uppercase tracking-[0.1em] text-white hover:bg-isf-red-dark cursor-pointer"
                >
                    Coba lagi
                </button>
            </div>

            <!-- Empty Results State -->
            <div
                v-else-if="searchPerformed && results.length === 0"
                class="border border-dashed border-neutral-300 bg-white p-8 sm:p-10 text-center shadow-xs"
            >
                <div
                    class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-neutral-100 text-neutral-400 mb-4"
                >
                    <svg
                        class="h-7 w-7"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <circle cx="11" cy="11" r="7" stroke-width="2" />
                        <path
                            d="m16.5 16.5 4.5 4.5"
                            stroke-width="2"
                            stroke-linecap="round"
                        />
                    </svg>
                </div>
                <h3
                    class="isf-headline font-headline text-lg sm:text-xl font-bold text-neutral-900"
                >
                    Tidak Ditemukan Konten
                </h3>
                <p
                    class="mt-1.5 font-serif text-sm text-neutral-600 max-w-md mx-auto"
                >
                    Tidak ada arsip ISF yang sesuai dengan kata kunci "<strong
                        class="font-bold text-neutral-900"
                        >{{ executedQuery }}</strong
                    >".
                </p>
                <div
                    v-if="popularKeywords.length > 0"
                    class="mt-6 flex flex-wrap items-center justify-center gap-2"
                >
                    <span class="text-xs text-neutral-500 font-ui font-medium"
                        >Coba topik populer:</span
                    >
                    <button
                        v-for="kw in popularKeywords.slice(0, 5)"
                        :key="kw"
                        type="button"
                        @click="applyKeyword(kw)"
                        class="rounded-full bg-neutral-100 hover:bg-isf-red hover:text-white px-3 py-1 text-xs font-ui text-neutral-700 transition-colors border border-neutral-200 cursor-pointer"
                    >
                        {{ kw }}
                    </button>
                </div>
            </div>

            <!-- Results List -->
            <div v-else class="space-y-4">
                <article
                    v-for="item in displayedResults"
                    :key="item.id + item.type"
                    class="isf-card-hover group border border-neutral-200 bg-white p-5 shadow-xs"
                >
                    <div class="flex flex-row gap-3 sm:gap-5 items-start">
                        <!-- Thumbnail Image (kotak di kiri pada layout list) -->
                        <div
                            v-if="item.imageUrl"
                            class="w-20 sm:w-32 md:w-36 aspect-square shrink-0 overflow-hidden bg-neutral-100 border border-neutral-200"
                        >
                            <img
                                :src="item.imageUrl"
                                :alt="item.title"
                                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                loading="lazy"
                            />
                        </div>

                        <!-- Card Content -->
                        <div
                            class="min-w-0 flex-1 flex flex-col justify-between"
                        >
                            <div>
                                <!-- Top Badges -->
                                <div
                                    class="flex flex-wrap items-center gap-2 mb-1.5 font-ui"
                                >
                                    <span
                                        :class="[
'inline-flex items-center px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border',
                                            getTypeBadgeClass(item.type),
                                        ]"
                                    >
                                        {{ item.typeLabel }}
                                    </span>
                                    <span
                                        v-if="item.kicker"
                                        class="text-[10px] font-bold uppercase tracking-wider text-isf-red"
                                    >
                                        {{ item.kicker }}
                                    </span>
                                </div>

                                <!-- Title Linked -->
                                <h3
                                    class="isf-headline isf-headline--bold text-[17px] sm:text-[20px] leading-snug text-neutral-900 group-hover:text-isf-red transition-colors line-clamp-3"
                                >
                                    <IsfLink :to="item.to || '/beranda'">
                                        {{ item.title }}
                                    </IsfLink>
                                </h3>

                                <!-- Snippet / Excerpt (maks 2 baris) -->
                                <p
                                    v-if="item.snippet || item.summary"
                                    class="mt-1.5 font-serif text-xs sm:text-sm text-neutral-600 leading-relaxed line-clamp-2"
                                >
                                    {{ item.snippet || item.summary }}
                                </p>
                                <SosokTerkaitLinks
                                    v-if="item.type === 'artikel'"
                                    :items="item.relatedTokoh"
                                    variant="compact"
                                    :max-items="3"
                                    class="hidden lg:flex mt-2"
                                />
                                <div
                                    v-if="item.type === 'artikel' && item.tags && item.tags.length > 0"
                                    class="mt-2 flex flex-wrap items-center gap-1.5"
                                    data-testid="search-item-tags"
                                >
                                    <button
                                        v-for="tag in item.tags"
                                        :key="tag.id || tag.slug"
                                        type="button"
                                        @click="applyKeyword(tag.name)"
                                        class="inline-flex items-center px-2 py-0.5 text-[10px] font-ui font-semibold border border-neutral-200 bg-neutral-100 text-neutral-700 hover:bg-isf-red hover:text-white hover:border-isf-red transition-colors cursor-pointer"
                                    >
                                        #{{ tag.name }}
                                    </button>
                                </div>
                            </div>

                            <!-- Byline, Date (di bawah deskripsi) & Action Footer -->
                            <div
                                class="mt-3 pt-2.5 border-t border-neutral-100 flex flex-wrap items-center justify-between text-[8px] text-neutral-500 font-ui gap-2"
                            >
                                <div class="flex flex-1 min-w-0 items-center justify-between gap-2">
                                    <span
                                        v-if="item.author"
                                        class="truncate font-semibold text-neutral-800"
                                    >
                                        {{ item.author }}
                                    </span>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <time
                                            v-if="item.publishedAt"
                                            :datetime="item.publishedAt"
                                            class="isf-date font-semibold text-[8px] text-neutral-600"
                                        >
                                            {{ formatDate(item.publishedAt) }}
                                        </time>
                                        <span
                                            v-if="item.duration"
                                            class="inline-flex items-center gap-1 text-neutral-700 font-medium"
                                        >
                                            <svg
                                                class="w-3.5 h-3.5 text-isf-red"
                                                fill="currentColor"
                                                viewBox="0 0 24 24"
                                            >
                                                <path d="M8 5v14l11-7z" />
                                            </svg>
                                            {{ item.duration }}
                                        </span>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <SosokTerkaitLinks
                                        v-if="item.type === 'artikel'"
                                        :items="item.relatedTokoh"
                                        mode="icon"
                                        class="lg:hidden"
                                    />
                                    <CardSaveLikeActions
                                        v-if="item.type === 'artikel' || item.type === 'tokoh' || item.type === 'survei'"
                                        :item-type="item.type === 'tokoh' ? 'sosok' : item.type"
                                        :item-id="item.id"
                                        :item-to="item.to"
                                        size="xs"
                                    />
                                    <IsfLink
                                        :to="item.to || '/beranda'"
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-isf-red hover:text-isf-red-dark transition-colors shrink-0"
                                    >
                                        <span>Buka Konten</span>
                                        <span class="text-sm">›</span>
                                    </IsfLink>
                                </div>
                            </div>
                        </div>
                    </div>
                </article>

                <!-- Tombol Muat Lebih Banyak (Load More) -->
                <div
                    v-if="results.length > visibleCount"
                    class="text-center pt-6 pb-2"
                >
                    <button
                        type="button"
                        @click="loadMore"
 class="inline-flex items-center justify-center gap-2 border border-neutral-300 bg-white px-6 py-2.5 text-xs sm:text-sm font-bold font-ui text-neutral-800 shadow-xs hover:bg-neutral-50 hover:border-neutral-400 active:bg-neutral-100 transition-all cursor-pointer"
                    >
                        <span>Muat Lebih Banyak</span>
                        <span class="text-xs text-neutral-400">({{ results.length - visibleCount }} tersisa)</span>
                        <svg class="w-4 h-4 text-neutral-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </div>
            </div>
        </main>
    </div>
</template>
