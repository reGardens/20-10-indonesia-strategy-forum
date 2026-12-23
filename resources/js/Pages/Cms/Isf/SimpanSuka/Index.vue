<script setup>
import { ref, onMounted } from "vue";
import { Head } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { cmsResources, errorMessage } from "@/api/services/isfCmsService";
import { formatCmsDate } from "@/Utils/formatters";
import { useCmsPagination } from "@/Composables/useCmsPagination";
import { useUrlTab } from "@/Composables/useUrlTab";
import LoadingIndicator from "@/Pages/Cms/components/shared/LoadingIndicator.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import {
    Badge,
    Input,
    FilterSelect,
    Tabs,
    Table,
    TableHeader,
    TableBody,
    TableRow,
    TableHead,
    TableCell,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

defineOptions({ layout: CmsLayout });

const VIEW_TABS = [
    { key: "content", label: "Konten" },
    { key: "activity", label: "Member" },
];

const activeView = useUrlTab("content", ["content", "activity"], {
    aliases: { member: "activity", konten: "content" },
});
const actionFilter = ref(""); // '' | 'like' | 'save'
const items = ref([]);
const loading = ref(true);
const errorMsg = ref("");

const search = ref("");
const currentPage = useCmsPagination();
const perPage = ref(20);
const meta = ref({
    current_page: 1,
    last_page: 1,
    total: 0,
    per_page: 20,
});

let searchTimeout = null;
let requestSeq = 0;

const actionFilterOptions = [
    { value: "like", label: "Like" },
    { value: "save", label: "Simpan" },
];

async function loadData() {
    const seq = ++requestSeq;
    loading.value = true;
    errorMsg.value = "";
    try {
        const isContent = activeView.value === "content";
        const contentSort =
            actionFilter.value === "like"
                ? "most_liked"
                : actionFilter.value === "save"
                  ? "most_saved"
                  : "most_total";
        const memberMode =
            actionFilter.value === "like"
                ? "top_likes"
                : actionFilter.value === "save"
                  ? "top_saves"
                  : "top_all";

        const res = await cmsResources.simpanSuka.list({
            view: activeView.value,
            member_mode: !isContent ? memberMode : undefined,
            action_type:
                isContent && actionFilter.value ? actionFilter.value : undefined,
            page: currentPage.value,
            per_page: perPage.value,
            q: search.value || undefined,
            sort: isContent ? contentSort : undefined,
        });
        if (seq !== requestSeq) return;
        items.value = res?.data || [];
        meta.value = {
            current_page: Number(res?.current_page) || 1,
            last_page: Number(res?.last_page) || 1,
            total: Number(res?.total) || 0,
            per_page: Number(res?.per_page) || perPage.value,
        };
    } catch (err) {
        if (seq !== requestSeq) return;
        errorMsg.value = errorMessage(err, "Gagal memuat data Save & Like member.");
    } finally {
        if (seq === requestSeq) {
            loading.value = false;
        }
    }
}

function onViewChange(viewKey) {
    activeView.value = viewKey;
    currentPage.value = 1;
    loadData();
}

function onSearchInput() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        currentPage.value = 1;
        loadData();
    }, 350);
}

function onActionFilterChange(val) {
    actionFilter.value = val || "";
    currentPage.value = 1;
    loadData();
}

function onPageChange(newPage) {
    if (newPage === currentPage.value && loading.value) return;
    currentPage.value = newPage;
    loadData();
}

function onPerPageChange(newPerPage) {
    perPage.value = Number(newPerPage) || 10;
    currentPage.value = 1;
    loadData();
}

onMounted(loadData);
</script>

<template>
    <Head title="Save & Like Member — Indonesia Strategy Forum" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
                    <IconComponent name="Bookmark" :size="22" class="text-red-500 shrink-0" />
                    <span>Save &amp; Like Member</span>
                </h1>
                <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                    Pantau peringkat konten (Artikel, Kebijakan Publik, Sosok, Survei) serta member paling aktif memberi Like &amp; Simpan.
                </p>
            </div>
        </div>

        <!-- Tabs: komponen standar CMS (underline) -->
        <Tabs
            :model-value="activeView"
            :tabs="VIEW_TABS"
            @update:model-value="onViewChange"
        />

        <!-- Search & Filter Bar -->
        <div class="cms-sticky-filter flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between">
            <div class="relative w-full lg:w-72">
                <IconComponent
                    name="Search"
                    :size="16"
                    class="text-muted-foreground absolute left-3 top-2.5 pointer-events-none"
                />
                <Input
                    v-model="search"
                    :placeholder="
                        activeView === 'content'
                            ? 'Cari judul atau kategori konten...'
                            : 'Cari nama atau email member...'
                    "
                    class="pl-9 h-9 text-xs bg-card/60"
                    @input="onSearchInput"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:gap-3 justify-start lg:justify-end">
                <FilterSelect
                    :model-value="actionFilter"
                    :options="actionFilterOptions"
                    placeholder="Filter Aksi"
                    aria-label="Filter Aksi"
                    size="sm"
                    class="w-full sm:w-48"
                    @update:model-value="onActionFilterChange"
                />
            </div>
        </div>

        <LoadingIndicator v-if="loading && items.length === 0" text="Memuat data Save & Like member..." />
        <ErrorMessage
            v-else-if="errorMsg"
            :message="errorMsg"
            retryable
            @retry="loadData"
        />

        <!-- TAB 1: KONTEN -->
        <div
            v-else-if="activeView === 'content'"
            class="rounded-xl border border-border bg-card overflow-hidden shadow-xs"
            :class="{ 'opacity-60 transition-opacity': loading }"
        >
            <Table
                :current-page="meta.current_page"
                :per-page="meta.per_page"
                :total="meta.total"
                :total-pages="meta.last_page"
                :sticky-actions="false"
                @update:current-page="onPageChange"
                @update:per-page="onPerPageChange"
            >
                <TableHeader>
                    <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
                        <TableHead class="w-12 text-center text-xs">#</TableHead>
                        <TableHead class="w-56 min-w-[200px] text-xs">Kategori</TableHead>
                        <TableHead class="text-xs">Konten</TableHead>
                        <TableHead class="w-28 text-center text-xs">Like</TableHead>
                        <TableHead class="w-28 text-center text-xs">Simpan</TableHead>
                        <TableHead class="w-40 text-right text-xs whitespace-nowrap">Terakhir Diinteraksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="items.length === 0">
                        <TableCell colspan="6" class="py-10 text-center text-xs text-muted-foreground">
                            Belum ada data konten yang disimpan atau disukai member.
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(row, idx) in items"
                        :key="row.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell class="text-center font-mono text-xs text-muted-foreground">
                            {{ (meta.current_page - 1) * meta.per_page + idx + 1 }}
                        </TableCell>
                        <TableCell class="min-w-[200px]">
                            <Badge variant="outline" class="text-[11px] font-semibold">
                                {{ row.type_label }}
                            </Badge>
                            <p class="text-[11px] text-muted-foreground mt-1">{{ row.item_subtitle }}</p>
                        </TableCell>
                        <TableCell>
                            <a
                                v-if="row.item_to"
                                :href="row.item_to"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-semibold text-xs sm:text-sm text-foreground hover:text-red-500 hover:underline line-clamp-2"
                            >
                                {{ row.item_title }}
                            </a>
                            <span v-else class="font-semibold text-xs sm:text-sm text-foreground line-clamp-2">
                                {{ row.item_title }}
                            </span>
                        </TableCell>
                        <TableCell class="text-center tabular-nums">
                            <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-red-500/15 text-red-500 border border-red-500/30">
                                <IconComponent name="Heart" :size="12" />
                                {{ row.like_count }}
                            </span>
                        </TableCell>
                        <TableCell class="text-center tabular-nums">
                            <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-500/15 text-amber-500 border border-amber-500/30">
                                <IconComponent name="Bookmark" :size="12" />
                                {{ row.save_count }}
                            </span>
                        </TableCell>
                        <TableCell class="text-right text-xs text-muted-foreground whitespace-nowrap">
                            {{ formatCmsDate(row.last_interacted_at) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <!-- TAB 2: MEMBER -->
        <div
            v-else
            class="rounded-xl border border-border bg-card overflow-hidden shadow-xs"
            :class="{ 'opacity-60 transition-opacity': loading }"
        >
            <Table
                :current-page="meta.current_page"
                :per-page="meta.per_page"
                :total="meta.total"
                :total-pages="meta.last_page"
                :sticky-actions="false"
                @update:current-page="onPageChange"
                @update:per-page="onPerPageChange"
            >
                <TableHeader>
                    <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
                        <TableHead class="w-12 text-center text-xs">#</TableHead>
                        <TableHead class="text-xs">Member</TableHead>
                        <TableHead class="w-28 text-center text-xs">Like</TableHead>
                        <TableHead class="w-28 text-center text-xs">Simpan</TableHead>
                        <TableHead class="w-40 text-right text-xs whitespace-nowrap">Aktifitas Terakhir</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="items.length === 0">
                        <TableCell colspan="5" class="py-10 text-center text-xs text-muted-foreground">
                            Belum ada data member untuk filter ini.
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(row, idx) in items"
                        :key="row.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell class="text-center font-mono text-xs text-muted-foreground">
                            {{ (meta.current_page - 1) * meta.per_page + idx + 1 }}
                        </TableCell>
                        <TableCell>
                            <p class="font-semibold text-xs sm:text-sm text-foreground">{{ row.user_name }}</p>
                            <p class="text-[11px] text-muted-foreground">{{ row.user_email }}</p>
                        </TableCell>
                        <TableCell class="text-center tabular-nums">
                            <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-red-500/15 text-red-500 border border-red-500/30">
                                <IconComponent name="Heart" :size="12" />
                                {{ row.like_count }}
                            </span>
                        </TableCell>
                        <TableCell class="text-center tabular-nums">
                            <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-500/15 text-amber-500 border border-amber-500/30">
                                <IconComponent name="Bookmark" :size="12" />
                                {{ row.save_count }}
                            </span>
                        </TableCell>
                        <TableCell class="text-right text-xs text-muted-foreground whitespace-nowrap">
                            {{ formatCmsDate(row.last_interacted_at) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
