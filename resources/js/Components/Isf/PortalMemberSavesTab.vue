<script setup>
/**
 * PortalMemberSavesTab — Tab Daftar Save / Like (Sosok, Artikel, Survei)
 * pada Portal Anggota khusus untuk role Member.
 */
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    IconBookmark,
    IconHeart,
    IconSearch,
    IconX,
    IconUser,
    IconArticle,
    IconChartBar,
    IconArrowUpRight,
} from "@tabler/icons-vue";
import http from "@/api/http";
import FilterSelect from "@/Components/UI/FilterSelect.vue";
import IsfLink from "@/Components/Isf/IsfLink.vue";
import ImagePlaceholder from "@/Components/Isf/ImagePlaceholder.vue";
import CardSaveLikeActions from "@/Components/Isf/CardSaveLikeActions.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import { useMemberInteractions } from "@/Composables/useMemberInteractions";
import { useUrlTab } from "@/Composables/useUrlTab";

const route = useRoute();
const router = useRouter();
const { ensureLoaded: ensureSummaryLoaded } = useMemberInteractions();

const loading = ref(true);
const loadError = ref(false);
const items = ref([]);
const counts = ref({
    all: 0,
    artikel: 0,
    sosok: 0,
    survei: 0,
    save: 0,
    like: 0,
});

const typeFilter = useUrlTab(
    "semua",
    ["semua", "sosok", "artikel", "survei"],
    { param: "jenis", route, router },
);
const actionFilter = ref("semua");
const searchQuery = ref("");

const ACTION_OPTIONS = [
    { value: "semua", label: "Semua (Save & Like)" },
    { value: "save", label: "Hanya Tersimpan (Save)" },
    { value: "like", label: "Hanya Disukai (Like)" },
];

const TYPE_PILLS = computed(() => [
    { id: "semua", label: "Semua", count: counts.value.all || 0, icon: IconBookmark },
    { id: "sosok", label: "Sosok", count: counts.value.sosok || 0, icon: IconUser },
    { id: "artikel", label: "Artikel", count: counts.value.artikel || 0, icon: IconArticle },
    { id: "survei", label: "Survei", count: counts.value.survei || 0, icon: IconChartBar },
]);

let debounceTimer = null;

async function fetchList() {
    loading.value = true;
    loadError.value = false;
    try {
        await ensureSummaryLoaded();
        const res = await http.get("/isf/member/interactions", {
            params: {
                type: typeFilter.value,
                action: actionFilter.value,
                q: searchQuery.value.trim() || undefined,
            },
        });
        items.value = res.data?.data || [];
        counts.value = res.data?.counts || counts.value;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

function getTypeLabel(type) {
    if (type === "sosok") return "Sosok";
    if (type === "artikel") return "Artikel";
    if (type === "survei") return "Survei";
    return type;
}

function getTypeBadgeClass(type) {
    if (type === "sosok") return "bg-amber-50 text-amber-800 border-amber-200";
    if (type === "survei") return "bg-indigo-50 text-indigo-800 border-indigo-200";
    return "bg-red-50 text-isf-red border-red-200";
}

function onSearchInput() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(fetchList, 300);
}

watch([typeFilter, actionFilter], () => {
    fetchList();
});

onMounted(fetchList);
</script>

<template>
    <section aria-labelledby="member-saves-heading" class="space-y-5">
        <div class="isf-hairline-bottom flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4">
            <div>
                <h2
                    id="member-saves-heading"
                    class="isf-headline font-headline text-2xl font-bold text-neutral-900 flex items-center gap-2"
                >
                    <IconBookmark class="h-6 w-6 text-isf-red" />
                    <span>Daftar Tersimpan &amp; Disukai</span>
                </h2>
                <p class="text-sm text-neutral-600 mt-1">
                    Koleksi Sosok, Artikel, dan Survei yang Anda simpan atau sukai di Indonesia Strategy Forum.
                </p>
            </div>
            <div class="flex items-center gap-2 text-xs font-ui tabular-nums">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-neutral-100 border border-neutral-200 font-semibold text-neutral-700">
                    <IconBookmark class="w-3.5 h-3.5 text-[#0B1220]" />
                    {{ counts.save || 0 }} Disimpan
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-red-50 border border-red-200 font-semibold text-isf-red">
                    <IconHeart class="w-3.5 h-3.5" />
                    {{ counts.like || 0 }} Disukai
                </span>
            </div>
        </div>

        <!-- Type Pills & Filters -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    v-for="pill in TYPE_PILLS"
                    :key="pill.id"
                    type="button"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded border text-xs font-semibold font-ui transition-all cursor-pointer"
                    :class="
                        typeFilter === pill.id
                            ? 'bg-isf-navy border-isf-navy text-white shadow-xs'
                            : 'bg-white border-neutral-300 text-neutral-700 hover:bg-neutral-50'
                    "
                    @click="typeFilter = pill.id"
                >
                    <component :is="pill.icon" class="w-3.5 h-3.5" />
                    <span>{{ pill.label }}</span>
                    <span
                        class="text-[10px] px-1.5 py-0.2 rounded-full"
                        :class="
                            typeFilter === pill.id
                                ? 'bg-white/20 text-white'
                                : 'bg-neutral-100 text-neutral-600'
                        "
                    >
                        {{ pill.count }}
                    </span>
                </button>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 sm:gap-2.5">
                <div class="relative flex-1 min-w-[160px] sm:flex-none sm:w-64">
                    <IconSearch class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari judul atau tokoh..."
                        aria-label="Cari judul atau tokoh"
                        class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-200 text-xs text-neutral-900 placeholder-neutral-400 outline-none focus:bg-white focus:border-isf-red focus:ring-1 focus:ring-isf-red transition-all"
                        @input="onSearchInput"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''; fetchList()"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-600 p-0.5 cursor-pointer"
                        aria-label="Hapus pencarian"
                    >
                        <IconX class="w-3.5 h-3.5" />
                    </button>
                </div>
                <FilterSelect
                    v-model="actionFilter"
                    :options="ACTION_OPTIONS"
                    placeholder="Semua Aksi"
                    size="sm"
                    class="w-full sm:w-48"
                />
                <button
                    v-if="searchQuery || actionFilter !== 'semua'"
                    type="button"
                    @click="searchQuery = ''; actionFilter = 'semua'"
                    class="text-xs text-isf-red hover:underline font-medium px-1.5 py-1 cursor-pointer shrink-0"
                >
                    Reset
                </button>
            </div>
        </div>

        <!-- Loading -->
        <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div v-for="i in 4" :key="i" class="h-32 bg-neutral-100 border border-neutral-200 animate-pulse" />
        </div>

        <!-- Error -->
        <ErrorMessage
            v-else-if="loadError"
            message="Gagal memuat daftar Simpan & Suka Anda."
            retryable
            @retry="fetchList"
        />

        <!-- Empty -->
        <div
            v-else-if="items.length === 0"
            class="border border-neutral-200 bg-neutral-50 p-10 text-center space-y-2"
        >
            <p class="font-headline text-lg font-bold text-neutral-900">
                Belum ada konten tersimpan atau disukai
            </p>
            <p class="text-sm text-neutral-600 max-w-md mx-auto">
                Klik ikon <strong>Simpan</strong> atau <strong>Sukai</strong> pada card Artikel, Sosok, atau Survei untuk menyimpannya di sini.
            </p>
            <div class="pt-3 flex flex-wrap justify-center gap-2">
                <IsfLink
                    to="/beranda"
                    class="inline-flex items-center gap-1 px-3.5 py-2 rounded border border-neutral-300 bg-white text-xs font-bold font-ui text-neutral-800 hover:border-isf-red hover:text-isf-red"
                >
                    Jelajahi Artikel
                </IsfLink>
                <IsfLink
                    to="/sosok"
                    class="inline-flex items-center gap-1 px-3.5 py-2 rounded border border-neutral-300 bg-white text-xs font-bold font-ui text-neutral-800 hover:border-isf-red hover:text-isf-red"
                >
                    Direktori Sosok
                </IsfLink>
                <IsfLink
                    to="/survei"
                    class="inline-flex items-center gap-1 px-3.5 py-2 rounded border border-neutral-300 bg-white text-xs font-bold font-ui text-neutral-800 hover:border-isf-red hover:text-isf-red"
                >
                    Katalog Survei
                </IsfLink>
            </div>
        </div>

        <!-- Card List -->
        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <article
                v-for="item in items"
                :key="item.key"
                class="group border border-neutral-300 bg-white p-4 hover:border-neutral-400 transition-all flex gap-3.5 items-start"
            >
                <IsfLink
                    :to="item.to"
                    class="block w-20 sm:w-24 aspect-square shrink-0 overflow-hidden bg-neutral-100 border border-neutral-200"
                >
                    <ImagePlaceholder
                        :label="item.title"
                        :src="item.image_url || ''"
                        aspect="square"
                        bare
                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    />
                </IsfLink>

                <div class="min-w-0 flex-1 flex flex-col justify-between gap-2">
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-1.5 mb-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    :class="[
                                        'inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider border font-ui',
                                        getTypeBadgeClass(item.item_type),
                                    ]"
                                >
                                    {{ getTypeLabel(item.item_type) }}
                                </span>
                                <span
                                    v-if="item.subtitle"
                                    class="text-[11px] font-semibold text-neutral-500 truncate max-w-[160px]"
                                >
                                    {{ item.subtitle }}
                                </span>
                            </div>

                            <CardSaveLikeActions
                                :item-type="item.item_type"
                                :item-id="item.item_id"
                                :item-to="item.to"
                                size="xs"
                                @toggled="fetchList"
                            />
                        </div>

                        <h3 class="font-headline text-base sm:text-[17px] font-bold text-neutral-950 leading-snug group-hover:text-isf-red transition-colors line-clamp-2">
                            <IsfLink :to="item.to">{{ item.title }}</IsfLink>
                        </h3>

                        <p
                            v-if="item.summary"
                            class="mt-1 text-xs text-neutral-600 line-clamp-2 leading-relaxed font-serif"
                        >
                            {{ item.summary }}
                        </p>
                    </div>

                    <div class="pt-2 border-t border-neutral-100 flex items-center justify-between gap-2 text-[11px] text-neutral-500 font-ui">
                        <span class="truncate">{{ item.last_date_label }}</span>
                        <IsfLink
                            :to="item.to"
                            class="inline-flex items-center gap-0.5 font-bold text-isf-red hover:underline shrink-0"
                        >
                            <span>Buka</span>
                            <IconArrowUpRight class="w-3.5 h-3.5" />
                        </IsfLink>
                    </div>
                </div>
            </article>
        </div>
    </section>
</template>
