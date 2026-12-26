<script setup>
import { onMounted, ref, computed } from "vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import {
    IconChartBar,
    IconClock,
    IconArrowRight,
    IconCheck,
    IconCircleCheck,
} from "@tabler/icons-vue";
import { Tabs } from "@/Components/UI";
import { getSurveiWidget } from "@/api/services/isfMemberSurveyService";
import { useUrlTab } from "@/Composables/useUrlTab";

const props = defineProps({
    historyOnly: {
        type: Boolean,
        default: false,
    },
});

const route = useRoute();
const router = useRouter();
const data = ref(null);
const loading = ref(true);
const activeTab = useUrlTab(
    props.historyOnly ? "draft" : "belum_diisi",
    props.historyOnly ? ["draft", "selesai"] : ["belum_diisi", "draft", "selesai"],
    {
        param: "survei_tab",
        route,
        router,
    },
);

async function load() {
    loading.value = true;
    try {
        data.value = await getSurveiWidget();
    } catch (e) {
        console.error("Failed to load member survey widget:", e);
    } finally {
        loading.value = false;
    }
}

onMounted(load);

const summary = computed(
    () =>
        data.value?.summary || {
            waiting_count: 0,
            draft_count: 0,
            completed_count: 0,
        },
);

const waitingList = computed(() => {
    if (Array.isArray(data.value?.survei_belum_diisi)) {
        return data.value.survei_belum_diisi;
    }
    return (data.value?.survei_menunggu || []).filter((i) => !i.progress);
});

const draftList = computed(() => {
    if (Array.isArray(data.value?.survei_draft)) {
        return data.value.survei_draft;
    }
    return (data.value?.survei_menunggu || []).filter((i) => Boolean(i.progress));
});

const completedList = computed(() => data.value?.survei_selesai || []);

const statusTabs = computed(() => {
    const draftTab = { key: "draft", label: `Draft (${summary.value.draft_count ?? draftList.value.length})` };
    const completedTab = { key: "selesai", label: `Selesai (${summary.value.completed_count ?? completedList.value.length})` };
    if (props.historyOnly) {
        return [draftTab, completedTab];
    }
    return [
        { key: "belum_diisi", label: `Belum Diisi (${summary.value.waiting_count ?? waitingList.value.length})` },
        draftTab,
        completedTab,
    ];
});
</script>

<template>
    <div
        v-if="!loading && data"
        class="border border-neutral-300 bg-white shadow-xs overflow-hidden"
    >
        <!-- Header Ringkas -->
        <div
            class="p-4 sm:p-5 border-b border-neutral-200 flex items-center justify-between gap-3"
        >
            <div class="flex items-center gap-2.5">
                <span
                    class="flex h-8 w-8 items-center justify-center bg-isf-red/10 text-isf-red shrink-0"
                >
                    <IconChartBar class="h-4 w-4" />
                </span>
                <div>
                    <h2
                        class="font-headline text-lg font-bold text-neutral-900"
                    >
                        {{ historyOnly ? "Riwayat & Draf Pengisian Anda" : "Survei Menunggu Jawaban Anda" }}
                    </h2>
                    <p class="text-xs text-neutral-500">
                        {{
                            historyOnly
                                ? `Tersedia ${summary.waiting_count ?? waitingList.length} survei baru pada daftar di atas. Pantau draf atau riwayat jawaban Anda di sini.`
                                : "Pilih tab status di bawah ini untuk mengisi, melanjutkan draft, atau melihat hasil survei."
                        }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Tabs Status Menggunakan Komponen Existing Tabs -->
        <div class="px-4 sm:px-5 bg-neutral-50 border-b border-neutral-200">
            <Tabs v-model="activeTab" :tabs="statusTabs" variant="underline" />
        </div>

        <!-- Konten Tab Sesuai Tab Aktif -->
        <div class="p-4 sm:p-5">
            <!-- Tab 1: Belum Diisi -->
            <template v-if="activeTab === 'belum_diisi'">
                <div v-if="waitingList.length === 0" class="py-6 text-center">
                    <IconCircleCheck class="h-8 w-8 text-emerald-600 mx-auto mb-2" />
                    <p class="font-headline font-bold text-neutral-800 text-sm">
                        Tidak ada survei yang belum diisi.
                    </p>
                </div>
                <div v-else class="space-y-3">
                    <div
                        v-for="item in waitingList"
                        :key="item.id"
                        class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border border-neutral-200 p-3.5 hover:border-neutral-300 transition-colors"
                    >
                        <div class="min-w-0">
                            <h3 class="font-headline text-sm sm:text-base font-bold text-neutral-900 line-clamp-1">
                                {{ item.title }}
                            </h3>
                            <div class="flex items-center gap-3 mt-1 text-xs text-neutral-500">
                                <span class="inline-flex items-center gap-1">
                                    <IconClock class="h-3.5 w-3.5" />
                                    {{ item.estimated_minutes }} Menit
                                </span>
                            </div>
                        </div>

                        <RouterLink
                            :to="`/survei/${item.slug || item.id}/isi`"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md px-4 py-2 text-xs font-bold bg-isf-red text-white hover:bg-red-700 transition-colors shrink-0"
                        >
                            <span>Isi Survei</span>
                            <IconArrowRight class="h-3.5 w-3.5" />
                        </RouterLink>
                    </div>
                </div>
            </template>

            <!-- Tab 2: Draft -->
            <template v-else-if="activeTab === 'draft'">
                <div v-if="draftList.length === 0" class="py-6 text-center">
                    <IconClock class="h-8 w-8 text-amber-500 mx-auto mb-2" />
                    <p class="font-headline font-bold text-neutral-800 text-sm">
                        Belum ada survei berstatus draft.
                    </p>
                </div>
                <div v-else class="space-y-3">
                    <div
                        v-for="item in draftList"
                        :key="item.id"
                        class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border border-neutral-200 p-3.5 hover:border-neutral-300 transition-colors"
                    >
                        <div class="min-w-0">
                            <h3 class="font-headline text-sm sm:text-base font-bold text-neutral-900 line-clamp-1">
                                {{ item.title }}
                            </h3>
                            <div class="flex items-center gap-3 mt-1 text-xs text-neutral-500">
                                <span class="inline-flex items-center gap-1">
                                    <IconClock class="h-3.5 w-3.5" />
                                    {{ item.estimated_minutes }} Menit
                                </span>
                                <span class="font-semibold text-amber-600">
                                    Draft ({{ item.progress || 0 }}%)
                                </span>
                            </div>
                        </div>

                        <RouterLink
                            :to="`/survei/${item.slug || item.id}/isi`"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md px-4 py-2 text-xs font-bold bg-amber-500 text-white hover:bg-amber-600 transition-colors shrink-0"
                        >
                            <span>Lanjutkan</span>
                            <IconArrowRight class="h-3.5 w-3.5" />
                        </RouterLink>
                    </div>
                </div>
            </template>

            <!-- Tab 3: Selesai -->
            <template v-else>
                <div v-if="completedList.length === 0" class="py-6 text-center">
                    <IconChartBar class="h-8 w-8 text-neutral-400 mx-auto mb-2" />
                    <p class="font-headline font-bold text-neutral-800 text-sm">
                        Belum ada survei yang selesai Anda isi.
                    </p>
                </div>
                <div v-else class="space-y-2.5">
                    <div
                        v-for="item in completedList"
                        :key="item.id"
                        class="flex items-center justify-between gap-3 border border-emerald-200 bg-emerald-50/50 p-3.5 text-xs"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <IconCheck class="h-4 w-4 text-emerald-600 shrink-0" />
                            <span class="font-semibold text-neutral-800 truncate">{{ item.title }}</span>
                        </div>
                        <RouterLink
                            :to="`/survei/${item.slug || item.id}/selesai`"
                            class="shrink-0 font-bold text-emerald-700 hover:underline"
                        >
                            {{ item.can_view_results === false ? "Status Pengisian →" : "Lihat Hasil →" }}
                        </RouterLink>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
