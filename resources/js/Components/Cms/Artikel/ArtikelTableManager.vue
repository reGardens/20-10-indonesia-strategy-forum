<script setup>
import { ref, computed, onMounted, watch } from "vue";
import { cmsResources } from "@/api/services/isfCmsService";
import { formatCmsDate } from "@/Utils/formatters";
import {
    activeCategories as CATEGORIES,
    loadCategories,
    getSubcategoriesFor,
    getAllSubcategories,
    getSubcategoryLabel,
} from "@/Pages/Cms/Isf/options";
import {
    confirmDelete,
    alertSuccess,
    alertError,
    confirmAction,
} from "@/Composables/useAlert";
import Swal from "sweetalert2";
import { useCmsBatchSelection } from "@/Composables/useCmsBatchSelection";
import CmsBatchToolbar from "@/Pages/Cms/components/shared/CmsBatchToolbar.vue";
import StatusBadge from "@/Pages/Cms/components/shared/StatusBadge.vue";
import LiveBadge from "@/Pages/Cms/components/shared/LiveBadge.vue";
import LoadingIndicator from "@/Pages/Cms/components/shared/LoadingIndicator.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import CmsActionButton from "@/Components/Cms/CmsActionButton.vue";
import {
    Button,
    Input,
    Badge,
    Table,
    TableHeader,
    TableBody,
    TableRow,
    TableHead,
    TableCell,
    FilterSelect,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

const props = defineProps({
    page: { type: Number, default: 1 },
    isMember: { type: Boolean, default: false },
    isAdminOrSuperAdmin: { type: Boolean, default: true },
    canCreate: { type: Boolean, default: true },
    canEdit: { type: Boolean, default: true },
    canDelete: { type: Boolean, default: true },
    compactContainer: { type: Boolean, default: false },
});

const emit = defineEmits(["update:page", "create", "edit", "detail"]);

const items = ref([]);
const perPage = ref(20);
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 20 });
const liveId = ref(null);
const topNewsCount = ref(0);
const runningTextCount = ref(0);
const topRankCount = ref(0);
const togglingRunningTextId = ref(null);
const togglingTopRankId = ref(null);
const loading = ref(true);
const errorMsg = ref("");

const search = ref("");
const statusFilter = ref("");
const byMemberFilter = ref(false);
const categoryFilter = ref("");
const subcategoryFilter = ref("");
const localPage = ref(props.page || 1);

watch(
    () => props.page,
    (next) => {
        if (next && next !== localPage.value) {
            localPage.value = next;
        }
    },
);

function setPage(next) {
    localPage.value = next;
    emit("update:page", next);
}

const {
    selectionMode,
    selectedIds,
    selectedCount,
    batchBusy,
    toggleSelectionMode,
    exitSelectionMode,
    isSelected,
    toggleRow,
    isAllSelected,
    toggleSelectAll,
} = useCmsBatchSelection();

const batchSelectedItems = computed(() =>
    selectedIds.value.map((id) => {
        const row = items.value.find((r) => r.id === id);
        return row
            ? {
                  id,
                  title: row.title,
                  meta: [
                      row.category,
                      row.subcategory
                          ? getSubcategoryLabel(row.category, row.subcategory)
                          : "",
                  ]
                      .filter(Boolean)
                      .join(" / "),
              }
            : { id, title: "", meta: "" };
    }),
);

const batchCategory = ref("");
const batchSubcategory = ref("");
const visibleItemIds = computed(() => items.value.map((it) => it.id));
const batchSubcategoryOptions = computed(() =>
    batchCategory.value ? getSubcategoriesFor(batchCategory.value) : [],
);

function onBatchCategoryChange() {
    if (
        !batchSubcategoryOptions.value.some(
            (s) => s.value === batchSubcategory.value,
        )
    ) {
        batchSubcategory.value = "";
    }
}

const subcategoryFilterOptions = computed(() => {
    return categoryFilter.value
        ? getSubcategoriesFor(categoryFilter.value)
        : getAllSubcategories();
});

const statusDropdownValue = computed(() =>
    byMemberFilter.value ? "by_member" : statusFilter.value,
);

function canFeatureOnHomepage(item) {
    return !item?.is_hidden && item?.status === "terbit";
}
const statusDropdownOptions = computed(() => [
    { value: "terbit", label: "Terbit" },
    { value: "draf", label: "Draf" },
    { value: "ditolak", label: "Ditolak" },
    { value: "hide", label: "Hide" },
    ...(!props.isMember ? [{ value: "by_member", label: "By Member" }] : []),
]);

let searchTimeout = null;

async function loadData() {
    loading.value = true;
    errorMsg.value = "";
    try {
        const res = await cmsResources.artikel.list({
            page: localPage.value,
            per_page: perPage.value,
            q: search.value || undefined,
            status: statusFilter.value || undefined,
            is_by_member: byMemberFilter.value ? 1 : undefined,
            category: categoryFilter.value || undefined,
            subcategory: subcategoryFilter.value || undefined,
        });
        if (res.last_page && localPage.value > res.last_page && res.last_page > 0) {
            setPage(res.last_page);
            return loadData();
        }
        items.value = res.data || [];
        meta.value = {
            current_page: res.current_page || 1,
            last_page: res.last_page || 1,
            total: res.total || 0,
            per_page: res.per_page || perPage.value,
        };
        liveId.value = res.live_id || null;
        topNewsCount.value = res.top_news_count ?? items.value.filter((it) => it.is_hero).length;
        runningTextCount.value = res.running_text_count ?? 0;
        topRankCount.value = res.top_rank_count ?? 0;
    } catch (err) {
        errorMsg.value =
            err?.response?.data?.message || "Gagal memuat daftar artikel.";
    } finally {
        loading.value = false;
    }
}

function onSearchInput() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        setPage(1);
        loadData();
    }, 350);
}

function onStatusChange(val) {
    if (val === "by_member") {
        byMemberFilter.value = true;
        statusFilter.value = "";
    } else {
        byMemberFilter.value = false;
        statusFilter.value = val;
    }
    setPage(1);
    loadData();
}

function onCategoryChange() {
    if (
        subcategoryFilter.value &&
        !subcategoryFilterOptions.value.some(
            (s) => s.value === subcategoryFilter.value,
        )
    ) {
        subcategoryFilter.value = "";
    }
    setPage(1);
    loadData();
}

function onSubcategoryChange() {
    setPage(1);
    loadData();
}

function onPageChange(newPage) {
    setPage(newPage);
    loadData();
}

function onPerPageChange(newPerPage) {
    perPage.value = newPerPage;
    setPage(1);
    loadData();
}

const settingHeroId = ref(null);

async function handleSetHero(item) {
    if (item.is_hero) {
        const labels = {
            1: "Top News 1 (Utama Besar)",
            2: "Top News 2 (Kolom Kiri Bawah)",
            3: "Top News 3 (Kolom Kanan Bawah)",
        };
        const inputOptions = {};
        const count = Math.max(topNewsCount.value, item.hero_order || 1);
        for (let i = 1; i <= Math.min(3, Math.max(count, 1)); i++) {
            inputOptions[String(i)] = labels[String(i)];
        }
        inputOptions["off"] = "Nonaktifkan / Lepas dari Top News";

        const { value: choice } = await Swal.fire({
            title: "Atur Urutan Top News",
            text: item.title,
            input: "select",
            inputOptions,
            inputValue: String(item.hero_order || 1),
            showCancelButton: true,
            confirmButtonText: "Simpan",
            cancelButtonText: "Batal",
            confirmButtonColor: "#059669",
        });

        if (!choice) return;

        settingHeroId.value = item.id;
        try {
            const payload =
                choice === "off"
                    ? { action: "off" }
                    : { order: parseInt(choice, 10) };
            const res = await cmsResources.artikel.setHero(item.id, payload);
            await loadData();
            alertSuccess(
                res.message || "Status Top News berhasil diperbarui.",
            );
        } catch (err) {
            alertError(
                err?.response?.data?.message ||
                    "Gagal mengubah status Top News.",
            );
        } finally {
            settingHeroId.value = null;
        }
    } else {
        if (topNewsCount.value >= 3) {
            alertError(
                "Maksimal 3 Top News. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.",
            );
            return;
        }

        settingHeroId.value = item.id;
        try {
            const res = await cmsResources.artikel.setHero(item.id, {});
            await loadData();
            alertSuccess(
                res.message ||
                    `"${item.title}" berhasil ditambahkan ke Top News Beranda.`,
            );
        } catch (err) {
            alertError(
                err?.response?.data?.message ||
                    "Gagal menambahkan artikel ke Top News.",
            );
        } finally {
            settingHeroId.value = null;
        }
    }
}

async function handleToggleRunningText(item) {
    if (item.show_in_running_text) {
        const inputOptions = {};
        const count = Math.max(
            runningTextCount.value,
            item.running_text_order || 1,
        );
        for (let i = 1; i <= Math.min(5, Math.max(count, 1)); i++) {
            inputOptions[String(i)] = `Running Text ${i}`;
        }
        inputOptions["off"] = "Nonaktifkan / Lepas dari Running Text";

        const { value: choice } = await Swal.fire({
            title: "Atur Urutan Running Text",
            text: item.title,
            input: "select",
            inputOptions,
            inputValue: String(item.running_text_order || 1),
            showCancelButton: true,
            confirmButtonText: "Simpan",
            cancelButtonText: "Batal",
            confirmButtonColor: "#e10600",
        });

        if (!choice) return;

        togglingRunningTextId.value = item.id;
        try {
            const payload =
                choice === "off"
                    ? { action: "off" }
                    : { order: parseInt(choice, 10) };
            const res = await cmsResources.artikel.toggleRunningText(
                item.id,
                payload,
            );
            await loadData();
            alertSuccess(
                res.message || "Status Running Text berhasil diperbarui.",
            );
        } catch (err) {
            alertError(
                err?.response?.data?.message ||
                    "Gagal mengubah status running text.",
            );
        } finally {
            togglingRunningTextId.value = null;
        }
    } else {
        if (runningTextCount.value >= 5) {
            alertError(
                "Maksimal 5 running text. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.",
            );
            return;
        }

        togglingRunningTextId.value = item.id;
        try {
            const res = await cmsResources.artikel.toggleRunningText(
                item.id,
                {},
            );
            await loadData();
            alertSuccess(
                res.message || "Artikel berhasil ditambahkan ke Running Text.",
            );
        } catch (err) {
            alertError(
                err?.response?.data?.message ||
                    "Gagal menambahkan artikel ke running text.",
            );
        } finally {
            togglingRunningTextId.value = null;
        }
    }
}

async function handleToggleTopRank(item) {
    if (item.show_in_top_rank) {
        const labels = {
            1: "Top Artikel 1 (Peringkat 1 - Gold)",
            2: "Top Artikel 2 (Peringkat 2 - Red)",
            3: "Top Artikel 3 (Peringkat 3 - Silver)",
        };
        const inputOptions = {};
        const count = Math.max(topRankCount.value, item.top_rank_order || 1);
        for (let i = 1; i <= Math.min(3, Math.max(count, 1)); i++) {
            inputOptions[String(i)] = labels[String(i)];
        }
        inputOptions["off"] = "Nonaktifkan / Lepas dari Top Artikel";

        const { value: choice } = await Swal.fire({
            title: "Atur Peringkat Top Artikel",
            text: item.title,
            input: "select",
            inputOptions,
            inputValue: String(item.top_rank_order || 1),
            showCancelButton: true,
            confirmButtonText: "Simpan",
            cancelButtonText: "Batal",
            confirmButtonColor: "#d97706",
        });

        if (!choice) return;

        togglingTopRankId.value = item.id;
        try {
            const payload =
                choice === "off"
                    ? { action: "off" }
                    : { order: parseInt(choice, 10) };
            const res = await cmsResources.artikel.toggleTopRank(
                item.id,
                payload,
            );
            await loadData();
            alertSuccess(
                res.message || "Status Top Artikel berhasil diperbarui.",
            );
        } catch (err) {
            alertError(
                err?.response?.data?.message ||
                    "Gagal mengubah status top artikel.",
            );
        } finally {
            togglingTopRankId.value = null;
        }
    } else {
        if (topRankCount.value >= 3) {
            alertError(
                "Maksimal 3 Top Artikel. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.",
            );
            return;
        }

        togglingTopRankId.value = item.id;
        try {
            const res = await cmsResources.artikel.toggleTopRank(item.id, {});
            await loadData();
            alertSuccess(
                res.message || "Artikel berhasil ditambahkan ke Top Artikel.",
            );
        } catch (err) {
            alertError(
                err?.response?.data?.message ||
                    "Gagal menambahkan artikel ke top artikel.",
            );
        } finally {
            togglingTopRankId.value = null;
        }
    }
}

async function handleEditArticle(item) {
    if (
        props.isAdminOrSuperAdmin &&
        item.is_by_member &&
        item.status === "ditolak"
    ) {
        const ok = await confirmAction({
            title: "Ubah Menjadi Artikel Reguler?",
            text: 'Artikel "by member" ini berstatus ditolak. Mengedit artikel ini akan mengubahnya menjadi artikel reguler dan menghapus status penolakan setelah disimpan. Lanjutkan ke halaman edit?',
            confirmText: "Ya, Lanjutkan Edit",
            cancelText: "Batal",
            icon: "warning",
        });
        if (!ok) return;
    }
    emit("edit", item);
}

async function handleDelete(item) {
    const confirmed = await confirmDelete(item.title);
    if (!confirmed) return;
    try {
        await cmsResources.artikel.remove(item.id);
        alertSuccess("Artikel berhasil dihapus.");
        loadData();
    } catch (err) {
        alertError(err?.response?.data?.message || "Gagal menghapus artikel.");
    }
}

async function handleBatchMove() {
    if (!selectedIds.value.length || !batchCategory.value) return;
    const ok = await confirmAction({
        title: "Pindahkan Kategori Artikel",
        text: `Pindahkan ${selectedIds.value.length} artikel terpilih ke kategori baru?`,
        confirmText: "Ya, Pindahkan",
    });
    if (!ok) return;
    batchBusy.value = true;
    try {
        const res = await cmsResources.artikel.batch({
            action: "move_category",
            ids: selectedIds.value,
            category: batchCategory.value,
            subcategory: batchSubcategoryOptions.value.length
                ? batchSubcategory.value || null
                : null,
        });
        alertSuccess(res.message || "Kategori artikel berhasil diperbarui.");
        exitSelectionMode();
        batchCategory.value = "";
        batchSubcategory.value = "";
        loadData();
    } catch (err) {
        alertError(
            err?.response?.data?.message ||
                "Gagal memindahkan kategori artikel.",
        );
    } finally {
        batchBusy.value = false;
    }
}

async function handleBatchDelete() {
    if (!selectedIds.value.length) return;
    const ok = await confirmDelete(`${selectedIds.value.length} artikel terpilih`);
    if (!ok) return;
    batchBusy.value = true;
    try {
        const res = await cmsResources.artikel.batch({
            action: "delete",
            ids: selectedIds.value,
        });
        alertSuccess(res.message || "Artikel terpilih berhasil dihapus.");
        exitSelectionMode();
        loadData();
    } catch (err) {
        alertError(
            err?.response?.data?.message || "Gagal menghapus artikel terpilih.",
        );
    } finally {
        batchBusy.value = false;
    }
}

function formatDate(val) {
    return formatCmsDate(val);
}

defineExpose({ loadData });

onMounted(() => {
    loadCategories();
    loadData();
});
</script>

<template>
    <div :class="compactContainer ? 'space-y-5 w-full' : 'p-4 sm:p-6 space-y-6 w-full'">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap">
                    <span>Kelola Artikel</span>
                    <Badge class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs">
                        {{ meta.total }} Total
                    </Badge>
                </h1>
                <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                    {{
                        isMember
                            ? "Kelola dan tulis artikel Anda untuk dikurasi redaksi Indonesia Strategy Forum."
                            : "Kelola berita, opini kebijakan, artikel hero, serta blok fakta kunci untuk halaman publik."
                    }}
                </p>
            </div>
            <Button
                v-if="canCreate"
                type="button"
                class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5 shrink-0 cursor-pointer"
                @click="emit('create')"
            >
                <IconComponent name="Plus" :size="15" />
                <span>Tambah Artikel</span>
            </Button>
        </div>

        <!-- Filter and Search (Sticky Panel) -->
        <div :class="[!compactContainer ? 'cms-sticky-filter' : '', 'flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between']">
            <div class="relative w-full sm:w-80">
                <Input
                    v-model="search"
                    @input="onSearchInput"
                    placeholder="Cari judul atau slug..."
                    class="pl-9 h-9 text-xs"
                />
                <IconComponent
                    name="Search"
                    :size="16"
                    class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:gap-3 w-full sm:w-auto justify-start py-0.5">
                <FilterSelect
                    id="filter-kategori"
                    v-model="categoryFilter"
                    placeholder="Semua Kategori"
                    :options="CATEGORIES"
                    class="w-full sm:w-44 lg:w-48"
                    @change="onCategoryChange"
                />

                <FilterSelect
                    id="filter-subkategori"
                    v-model="subcategoryFilter"
                    placeholder="Semua Sub-Kategori"
                    :options="subcategoryFilterOptions"
                    class="w-full sm:w-48 lg:w-52"
                    @change="onSubcategoryChange"
                />

                <FilterSelect
                    id="filter-status-artikel"
                    :model-value="statusDropdownValue"
                    placeholder="Semua Status"
                    :options="statusDropdownOptions"
                    class="w-full sm:w-44 lg:w-48"
                    @change="onStatusChange"
                />

                <CmsBatchToolbar
                    v-if="canEdit || (canDelete && !isMember)"
                    @start="toggleSelectionMode"
                    :selection-mode="selectionMode"
                    :selected-count="selectedCount"
                    :selected-items="batchSelectedItems"
                    item-label="artikel"
                    meta-label="Kategori"
                    :busy="batchBusy"
                    :can-move="canEdit"
                    :can-delete="canDelete && !isMember"
                    :move-disabled="!batchCategory"
                    move-label="Pindahkan"
                    move-title="Pindah Kategori & Sub-Kategori"
                    @move="handleBatchMove"
                    @delete="handleBatchDelete"
                    @close="exitSelectionMode"
                >
                    <template #move-controls>
                        <FilterSelect
                            id="batch-artikel-kategori"
                            v-model="batchCategory"
                            placeholder="Pindah Kategori"
                            aria-label="Pindah Kategori"
                            :options="CATEGORIES.filter((c) => c.value)"
                            class="w-full"
                            @change="onBatchCategoryChange"
                        />
                        <FilterSelect
                            id="batch-artikel-subkategori"
                            v-model="batchSubcategory"
                            :placeholder="
                                !batchCategory
                                    ? 'Pindah Sub-Kategori (pilih kategori dulu)'
                                    : batchSubcategoryOptions.length
                                      ? 'Pindah Sub-Kategori (opsional)'
                                      : 'Kategori ini tanpa sub-kategori'
                            "
                            aria-label="Pindah Sub-Kategori"
                            :options="batchSubcategoryOptions"
                            :disabled="batchSubcategoryOptions.length === 0"
                            class="w-full"
                        />
                    </template>
                </CmsBatchToolbar>
            </div>
        </div>

        <!-- Loading & Error -->
        <LoadingIndicator
            v-if="loading && items.length === 0"
            text="Memuat daftar artikel..."
        />
        <ErrorMessage v-else-if="errorMsg" :message="errorMsg" @retry="loadData" />

        <!-- Table (komponen UI Table dengan pagination bawaan identik CMS) -->
        <div
            v-else
            class="rounded-xl border border-border bg-card overflow-hidden shadow-xs"
        >
            <Table
                :current-page="meta.current_page"
                :per-page="meta.per_page"
                :total="meta.total"
                :total-pages="meta.last_page"
                :per-page-options="[10, 20, 50, 100]"
                @update:current-page="onPageChange"
                @update:per-page="onPerPageChange"
            >
                <TableHeader>
                    <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
                        <TableHead :class="[selectionMode ? 'w-20' : 'w-12', 'text-center text-xs']">
                            <div class="inline-flex items-center justify-center gap-1.5">
                                <input
                                    v-if="selectionMode"
                                    type="checkbox"
                                    aria-label="Pilih semua di halaman ini"
                                    class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                                    :checked="isAllSelected(visibleItemIds)"
                                    @change="toggleSelectAll(visibleItemIds)"
                                />
                                <span>#</span>
                            </div>
                        </TableHead>
                        <TableHead class="w-20 text-center text-xs">Gambar</TableHead>
                        <TableHead class="w-40 max-w-[160px] min-w-[140px]">Judul &amp; Slug</TableHead>
                        <TableHead class="w-28">Kategori</TableHead>
                        <TableHead class="w-32">Sub Kategori</TableHead>
                        <TableHead class="w-24">Status</TableHead>
                        <TableHead class="w-28 whitespace-nowrap">Tanggal</TableHead>
                        <TableHead v-if="!isMember" class="text-center w-40 whitespace-nowrap">
                            <div class="inline-flex items-center justify-center gap-1.5 relative group cursor-pointer select-none">
                                <span>Top News ({{ topNewsCount }}/3)</span>
                                <span class="inline-flex items-center justify-center w-3.5 h-3.5 rounded-full bg-muted text-muted-foreground hover:text-foreground text-[10px] font-bold border border-border">?</span>
                                <!-- Tooltip Popup with Beranda Peta Layout Illustration -->
                                <div class="absolute right-0 top-full mt-2 w-80 p-3.5 bg-neutral-900 text-neutral-100 rounded-xl shadow-2xl border border-neutral-700/80 z-50 opacity-0 pointer-events-none group-hover:opacity-100 group-hover:pointer-events-auto transition-all duration-200 text-left whitespace-normal break-words normal-case">
                                    <div class="text-xs font-bold font-space-grotesk text-white flex items-center gap-1.5 pb-2 border-b border-neutral-800 whitespace-normal">
                                        <span class="w-2 h-2 rounded-xs bg-red-600"></span>
                                        <span>Posisi Tayang: Top News Beranda (Maks. 3)</span>
                                    </div>
                                    <!-- Visual Peta Layout Diagram -->
                                    <div class="my-2.5 p-2 rounded-lg bg-neutral-950 border border-neutral-800 space-y-1.5 font-mono text-[9px] whitespace-normal">
                                        <div class="h-4 bg-neutral-800 rounded flex items-center justify-center text-neutral-400">
                                            [Navbar / Header ISF]
                                        </div>
                                        <div class="grid grid-cols-12 gap-1.5 items-stretch">
                                            <div class="col-span-3 p-1.5 rounded bg-neutral-900 border border-neutral-800 flex items-center justify-center text-center text-[8px] text-neutral-400">
                                                ISF Insight &amp; Top Artikel
                                            </div>
                                            <div class="col-span-6 space-y-1">
                                                <div class="p-1.5 rounded bg-emerald-950/80 border-2 border-dashed border-emerald-500 text-center text-emerald-200 font-bold whitespace-normal">
                                                    ★ 1. TOP NEWS UTAMA ★
                                                    <div class="text-[7.5px] font-sans font-normal text-emerald-300 whitespace-normal break-words">Headline paling atas &amp; terbesar</div>
                                                </div>
                                                <div class="grid grid-cols-2 gap-1">
                                                    <div class="p-1 rounded bg-emerald-950/50 border border-dashed border-emerald-500/70 text-center text-emerald-200 text-[8px] font-semibold">
                                                        2. Top News 2
                                                    </div>
                                                    <div class="p-1 rounded bg-emerald-950/50 border border-dashed border-emerald-500/70 text-center text-emerald-200 text-[8px] font-semibold">
                                                        3. Top News 3
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-span-3 p-1.5 rounded bg-neutral-900 border border-neutral-800 flex items-center justify-center text-center text-[8px] text-neutral-400">
                                                Media Sorotan
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-neutral-300 leading-relaxed font-sans whitespace-normal break-words">
                                        Pilih hingga <strong class="text-white font-semibold">3 artikel</strong> sesuai urutan: posisi <strong class="text-emerald-400 font-semibold">1</strong> tampil besar di atas, sedangkan posisi <strong class="text-emerald-400 font-semibold">2 &amp; 3</strong> tampil 2 kolom tepat di bawahnya.
                                    </p>
                                </div>
                            </div>
                        </TableHead>
                        <TableHead v-if="!isMember" class="text-center w-40 whitespace-nowrap">
                            Running Text ({{ runningTextCount }}/5)
                        </TableHead>
                        <TableHead v-if="!isMember" class="text-center w-40 whitespace-nowrap">
                            Top Artikel ({{ topRankCount }}/3)
                        </TableHead>
                        <TableHead class="w-[1%] whitespace-nowrap text-center">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="items.length === 0">
                        <TableCell
                            :colspan="isMember ? 8 : 11"
                            class="text-center py-10 text-muted-foreground text-sm"
                        >
                            {{
                                isMember
                                    ? "Belum ada artikel yang Anda buat. Klik Tambah Artikel untuk mulai menulis naskah."
                                    : "Tidak ada artikel ditemukan."
                            }}
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(item, idx) in items"
                        :key="item.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell class="text-center text-xs font-mono text-muted-foreground">
                            <div class="inline-flex items-center justify-center gap-1.5">
                                <input
                                    v-if="selectionMode"
                                    type="checkbox"
                                    :aria-label="`Pilih artikel ${item.title}`"
                                    class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                                    :checked="isSelected(item.id)"
                                    @change="toggleRow(item.id)"
                                />
                                <span>{{ (meta.current_page - 1) * meta.per_page + idx + 1 }}</span>
                            </div>
                        </TableCell>
                        <TableCell class="py-2.5 px-2 text-center">
                            <div class="w-14 h-10 rounded-md overflow-hidden border border-border bg-muted/60 mx-auto flex items-center justify-center shrink-0">
                                <img
                                    v-if="item.image_url"
                                    :src="item.image_url"
                                    :alt="item.title"
                                    class="w-full h-full object-cover"
                                    loading="lazy"
                                />
                                <div v-else class="w-full h-full flex items-center justify-center text-muted-foreground/40 bg-muted/30">
                                    <IconComponent name="Image" :size="16" />
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="py-3.5 px-3 w-64 max-w-[260px] min-w-[220px] align-top">
                            <div class="space-y-1.5">
                                <div
                                    class="font-semibold text-foreground text-xs sm:text-sm leading-snug line-clamp-2 whitespace-normal break-words"
                                    :title="item.title"
                                >
                                    {{ item.title }}
                                </div>
                                <span
                                    v-if="item.is_by_member && !isMember"
                                    class="inline-flex items-center px-1.5 py-0.2 rounded text-[9.5px] font-semibold bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 whitespace-nowrap"
                                >
                                    by member
                                </span>
                                <div class="text-[11px] text-muted-foreground font-mono truncate">
                                    /{{ item.slug }}
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="whitespace-nowrap">
                            <Badge
                                variant="outline"
                                class="pointer-events-none select-none bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/20 text-[9.5px] px-1.5 py-0.5 capitalize font-medium whitespace-nowrap"
                            >
                                {{ item.category }}
                            </Badge>
                        </TableCell>
                        <TableCell class="whitespace-nowrap">
                            <span
                                v-if="item.subcategory"
                                class="inline-block text-[10px] text-foreground/80 font-mono bg-muted/70 px-1.5 py-0.5 rounded whitespace-nowrap"
                            >
                                {{ getSubcategoryLabel(item.category, item.subcategory) }}
                            </span>
                            <span v-else class="text-xs text-muted-foreground">-</span>
                        </TableCell>
                        <TableCell>
                            <StatusBadge :status="item.is_hidden ? 'hide' : item.status" />
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground whitespace-nowrap">
                            {{ formatDate(item.published_at) }}
                        </TableCell>
                        <TableCell v-if="!isMember" class="text-center whitespace-nowrap py-2.5">
                            <span
                                v-if="!canFeatureOnHomepage(item)"
                                class="text-xs text-muted-foreground/50"
                                title="Artikel berstatus draft, ditolak, atau hide tidak dapat ditayangkan"
                                >-</span
                            >
                            <div v-else class="inline-flex flex-col items-center gap-1">
                                <Button
                                    v-if="item.is_hero"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="settingHeroId === item.id"
                                    class="h-7 px-2.5 text-[11px] bg-emerald-600 text-white font-bold hover:bg-emerald-700 border-emerald-600 shadow-xs inline-flex items-center cursor-pointer"
                                    @click="handleSetHero(item)"
                                    title="Klik untuk ubah urutan Top News (1-3) atau nonaktifkan"
                                >
                                    <IconComponent
                                        v-if="settingHeroId === item.id"
                                        name="Refresh"
                                        :size="12"
                                        class="mr-1 animate-spin"
                                    />
                                    <span v-else>✓ Top News {{ item.hero_order || 1 }}</span>
                                </Button>
                                <Button
                                    v-else
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="settingHeroId === item.id"
                                    class="h-7 px-2.5 text-[11px] border-dashed border-emerald-600/60 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 inline-flex items-center font-medium cursor-pointer"
                                    @click="handleSetHero(item)"
                                    title="Pilih untuk Top News Beranda (maksimal 3)"
                                >
                                    <IconComponent
                                        v-if="settingHeroId === item.id"
                                        name="Refresh"
                                        :size="12"
                                        class="mr-1 animate-spin"
                                    />
                                    <span v-else>Pilih Top News</span>
                                </Button>
                            </div>
                        </TableCell>
                        <TableCell v-if="!isMember" class="text-center whitespace-nowrap py-2.5">
                            <span
                                v-if="!canFeatureOnHomepage(item)"
                                class="text-xs text-muted-foreground/50"
                                title="Artikel berstatus draft, ditolak, atau hide tidak dapat ditayangkan"
                                >-</span
                            >
                            <div v-else class="inline-flex flex-col items-center gap-1">
                                <Button
                                    v-if="item.show_in_running_text"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="togglingRunningTextId === item.id"
                                    class="h-7 px-2.5 text-[11px] bg-red-600 text-white font-bold hover:bg-red-700 border-red-600 shadow-xs inline-flex items-center cursor-pointer"
                                    @click="handleToggleRunningText(item)"
                                >
                                    <IconComponent
                                        v-if="togglingRunningTextId === item.id"
                                        name="Refresh"
                                        :size="12"
                                        class="mr-1 animate-spin"
                                    />
                                    <span v-else>✓ Running Text {{ item.running_text_order || 1 }}</span>
                                </Button>
                                <Button
                                    v-else
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="togglingRunningTextId === item.id"
                                    class="h-7 px-2.5 text-[11px] border-dashed border-red-600/60 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40 inline-flex items-center font-medium cursor-pointer"
                                    @click="handleToggleRunningText(item)"
                                >
                                    <IconComponent
                                        v-if="togglingRunningTextId === item.id"
                                        name="Refresh"
                                        :size="12"
                                        class="mr-1 animate-spin"
                                    />
                                    <span v-else>Pilih Running Text</span>
                                </Button>
                            </div>
                        </TableCell>
                        <TableCell v-if="!isMember" class="text-center whitespace-nowrap py-2.5">
                            <span
                                v-if="!canFeatureOnHomepage(item)"
                                class="text-xs text-muted-foreground/50"
                                title="Artikel berstatus draft, ditolak, atau hide tidak dapat ditayangkan"
                                >-</span
                            >
                            <div v-else class="inline-flex flex-col items-center gap-1">
                                <Button
                                    v-if="item.show_in_top_rank"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="togglingTopRankId === item.id"
                                    class="h-7 px-2.5 text-[11px] bg-amber-600 text-white font-bold hover:bg-amber-700 border-amber-600 shadow-xs inline-flex items-center cursor-pointer"
                                    @click="handleToggleTopRank(item)"
                                >
                                    <IconComponent
                                        v-if="togglingTopRankId === item.id"
                                        name="Refresh"
                                        :size="12"
                                        class="mr-1 animate-spin"
                                    />
                                    <span v-else>✓ Top Artikel {{ item.top_rank_order || 1 }}</span>
                                </Button>
                                <Button
                                    v-else
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="togglingTopRankId === item.id"
                                    class="h-7 px-2.5 text-[11px] border-dashed border-amber-600/60 text-amber-700 hover:bg-amber-50 dark:hover:bg-amber-950/40 inline-flex items-center font-medium cursor-pointer"
                                    @click="handleToggleTopRank(item)"
                                >
                                    <IconComponent
                                        v-if="togglingTopRankId === item.id"
                                        name="Refresh"
                                        :size="12"
                                        class="mr-1 animate-spin"
                                    />
                                    <span v-else>Pilih Top Artikel</span>
                                </Button>
                            </div>
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <CmsActionButton
                                    icon="Eye"
                                    label="Lihat Detail Artikel"
                                    :icon-size="14"
                                    @click="emit('detail', item)"
                                />

                                <CmsActionButton
                                    v-if="!isMember && canEdit"
                                    icon="Edit"
                                    label="Edit Artikel"
                                    @click="handleEditArticle(item)"
                                />

                                <CmsActionButton
                                    v-if="!isMember && canDelete"
                                    icon="Trash"
                                    label="Hapus Artikel"
                                    tone="danger"
                                    @click="handleDelete(item)"
                                />
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
