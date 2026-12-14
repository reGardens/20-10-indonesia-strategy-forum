<script setup>
import { useCmsPagination } from "@/Composables/useCmsPagination";
import { useFeaturePermission } from "@/Composables/useFeaturePermission";
import { ref, computed, onMounted } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { cmsResources, errorMessage } from "@/api/services/isfCmsService";
import {
    alertSuccess,
    alertError,
    confirmDelete,
} from "@/Composables/useAlert";
import StatusBadge from "@/Pages/Cms/components/shared/StatusBadge.vue";
import LoadingIndicator from "@/Pages/Cms/components/shared/LoadingIndicator.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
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

defineOptions({ layout: CmsLayout });

const { canCreate, canEdit, canDelete } = useFeaturePermission("monitoring_kebijakan");

const items = ref([]);
const loading = ref(true);
const loadError = ref("");
const search = ref("");
const sectorFilter = ref("");
const statusLabelFilter = ref("");
const statusFilter = ref("");
const currentPage = useCmsPagination();
const perPage = ref(10);
let searchTimeout = null;

const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return items.value.slice(start, start + perPage.value);
});

const sectorOptions = ref([
    { value: "", label: "Semua Sektor" },
    { value: "politik", label: "Politik" },
    { value: "hukum", label: "Hukum" },
    { value: "korupsi", label: "Korupsi" },
    { value: "ekonomi", label: "Ekonomi" },
    { value: "pemilu", label: "Pemilu" },
    { value: "pendidikan", label: "Pendidikan" },
]);

async function loadSectors() {
    try {
        const res = await cmsResources.kategoriSektor.list({ per_page: 100 });
        const list = Array.isArray(res) ? res : res?.data || [];
        if (list.length > 0) {
            sectorOptions.value = [
                { value: "", label: "Semua Sektor" },
                ...list.map((s) => ({ value: s.slug, label: s.nama })),
            ];
        }
    } catch {}
}

const progressStatusOptions = [
    { value: "", label: "Semua Status Progres" },
    { value: "tercapai", label: "Tercapai" },
    { value: "dalam_proses", label: "Dalam Proses" },
    { value: "tertunda", label: "Tertunda" },
    { value: "perlu_evaluasi", label: "Perlu Evaluasi" },
];

function getSectorBadge(sector) {
    const found = sectorOptions.value.find((s) => s.value === sector);
    const label = found ? found.label : sector || "-";
    const map = {
        politik: { color: "bg-red-500/10 text-red-600 border-red-500/20" },
        hukum: { color: "bg-slate-500/10 text-slate-600 dark:text-slate-300 border-slate-500/20" },
        korupsi: { color: "bg-rose-500/10 text-rose-600 border-rose-500/20" },
        ekonomi: { color: "bg-blue-500/10 text-blue-600 border-blue-500/20" },
        pemilu: {
            color: "bg-purple-500/10 text-purple-600 border-purple-500/20",
        },
        pendidikan: {
            color: "bg-amber-500/10 text-amber-600 border-amber-500/20",
        },
    };
    return {
        label,
        color:
            map[sector]?.color ||
            "bg-muted text-muted-foreground border-border",
    };
}

function getProgressBadge(label) {
    const map = {
        tercapai: {
            label: "Tercapai",
            color: "bg-emerald-500/10 text-emerald-600 border-emerald-500/20",
        },
        dalam_proses: {
            label: "Dalam Proses",
            color: "bg-blue-500/10 text-blue-600 border-blue-500/20",
        },
        tertunda: {
            label: "Tertunda",
            color: "bg-amber-500/10 text-amber-600 border-amber-500/20",
        },
        perlu_evaluasi: {
            label: "Perlu Evaluasi",
            color: "bg-rose-500/10 text-rose-600 border-rose-500/20",
        },
    };
    return (
        map[label] || {
            label: label || "-",
            color: "bg-muted text-muted-foreground border-border",
        }
    );
}

async function loadData() {
    loading.value = true;
    loadError.value = "";
    try {
        const res = await cmsResources.monitoringKebijakan.list({
            q: search.value || undefined,
            sector: sectorFilter.value || undefined,
            status_label: statusLabelFilter.value || undefined,
            status: statusFilter.value || undefined,
        });
        items.value = Array.isArray(res) ? res : res?.data || [];
    } catch (err) {
        loadError.value = errorMessage(
            err,
            "Gagal memuat data monitoring kebijakan.",
        );
    } finally {
        loading.value = false;
    }
}

function onSearchInput() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        currentPage.value = 1;
        loadData();
    }, 350);
}

function onSectorChange() {
    currentPage.value = 1;
    loadData();
}

function onStatusLabelChange() {
    currentPage.value = 1;
    loadData();
}

function onStatusChange(status) {
    statusFilter.value = status;
    currentPage.value = 1;
    loadData();
}

async function handleDelete(item) {
    const confirmed = await confirmDelete(
        `Hapus pelacakan program "${item.program_name}"? Tindakan ini tidak dapat dibatalkan.`,
    );
    if (!confirmed) return;

    try {
        await cmsResources.monitoringKebijakan.remove(item.id);
        alertSuccess("Program monitoring kebijakan berhasil dihapus.");
        items.value = items.value.filter((i) => i.id !== item.id);
    } catch (err) {
        alertError(errorMessage(err, "Gagal menghapus program monitoring."));
    }
}

onMounted(() => {
    loadSectors();
    loadData();
});
</script>

<template>
    <Head title="Kelola Monitoring Kebijakan — Indonesia Strategy Forum" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <!-- Header & Action Button -->
        <div
            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border"
        >
            <div>
                <h1
                    class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap"
                >
                    <span>Kelola Monitoring Kebijakan</span>
                    <Badge
                        class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs"
                    >
                        {{ items.length }} Total
                    </Badge>
                </h1>
                <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                    Pantau realisasi janji pemerintah, persentase capaian
                    target, status hambatan, dan evaluasi berkala.
                </p>
            </div>
            <Link v-if="canCreate" href="/cms/monitoring-kebijakan/create" class="shrink-0">
                <Button
                    class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5"
                >
                    <IconComponent name="Plus" :size="15" />
                    <span>Tambah Program</span>
                </Button>
            </Link>
        </div>

        <!-- Filters Toolbar -->
        <div
            class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between"
        >
            <div class="relative w-full sm:w-80">
                <Input
                    v-model="search"
                    @input="onSearchInput"
                    placeholder="Cari program, janji, realisasi..."
                    class="pl-9 h-9 text-xs"
                />
                <IconComponent
                    name="Search"
                    :size="16"
                    class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
                />
            </div>

            <div
                class="flex flex-wrap items-center gap-2 sm:gap-3 w-full sm:w-auto justify-start py-0.5"
            >
                <FilterSelect
                    id="filter-sektor"
                    v-model="sectorFilter"
                    placeholder="Semua Sektor"
                    :options="sectorOptions"
                    @change="onSectorChange"
                />

                <FilterSelect
                    id="filter-status-progres"
                    v-model="statusLabelFilter"
                    placeholder="Semua Progres"
                    :options="progressStatusOptions"
                    @change="onStatusLabelChange"
                />

                <FilterSelect
                    id="filter-status-monitoring"
                    v-model="statusFilter"
                    placeholder="Semua Status"
                    :options="[
                        { value: 'terbit', label: 'Terbit' },
                        { value: 'draf', label: 'Draf' },
                    ]"
                    @change="onStatusChange"
                />
            </div>
        </div>

        <!-- Data Table Container -->
        <LoadingIndicator
            v-if="loading && items.length === 0"
            text="Memuat data monitoring kebijakan..."
        />
        <ErrorMessage
            v-else-if="loadError"
            :message="loadError"
            @retry="loadData"
        />

        <div
            v-else
            class="rounded-xl border border-border bg-card overflow-hidden shadow-xs"
        >
            <Table
                :current-page="currentPage"
                :per-page="perPage"
                :total="items.length"
                @update:current-page="currentPage = $event"
                @update:per-page="
                    perPage = $event;
                    currentPage = 1;
                "
            >
                <TableHeader>
                    <TableRow
                        class="bg-muted/40 hover:bg-muted/40 border-b border-border"
                    >
                        <TableHead class="w-12 text-center text-xs"
                            >#</TableHead
                        >
                        <TableHead class="min-w-[240px]"
                            >Program & Janji</TableHead
                        >
                        <TableHead class="w-36">Sektor</TableHead>
                        <TableHead class="w-32">Progres</TableHead>
                        <TableHead class="w-32 text-center"
                            >Status Capaian</TableHead
                        >
                        <TableHead class="w-28">Update</TableHead>
                        <TableHead class="w-24 text-center">Status</TableHead>
                        <TableHead class="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="items.length === 0">
                        <TableCell
                            colspan="8"
                            class="text-center py-10 text-muted-foreground text-sm"
                        >
                            Tidak ada data program monitoring kebijakan
                            ditemukan.
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(item, idx) in paginatedItems"
                        :key="item.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell
                            class="text-center font-mono text-xs text-muted-foreground"
                        >
                            {{ idx + 1 + (currentPage - 1) * perPage }}
                        </TableCell>
                        <TableCell class="py-3">
                            <div
                                class="font-semibold text-foreground text-sm leading-snug line-clamp-2"
                            >
                                {{ item.program_name }}
                            </div>
                            <div
                                class="text-xs text-muted-foreground line-clamp-1 mt-0.5"
                            >
                                Janji: {{ item.promise }}
                            </div>
                            <div
                                v-if="item.source_title"
                                class="text-[11px] text-muted-foreground/80 mt-0.5"
                            >
                                Sumber: {{ item.source_title }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <span
                                :class="[
                                    'inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border',
                                    getSectorBadge(item.sector).color,
                                ]"
                            >
                                {{ getSectorBadge(item.sector).label }}
                            </span>
                        </TableCell>
                        <TableCell>
                            <div class="space-y-1">
                                <div
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span
                                        class="font-bold text-foreground font-mono"
                                        >{{ item.progress_percent }}%</span
                                    >
                                </div>
                                <div
                                    class="w-full bg-muted rounded-full h-1.5 overflow-hidden"
                                >
                                    <div
                                        class="h-full rounded-full transition-all duration-500"
                                        :class="
                                            item.progress_percent >= 100
                                                ? 'bg-emerald-500'
                                                : 'bg-red-600'
                                        "
                                        :style="{
                                            width: `${Math.min(100, Math.max(0, item.progress_percent))}%`,
                                        }"
                                    ></div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="text-center">
                            <span
                                :class="[
                                    'inline-flex items-center px-2.5 py-0.5 rounded text-[11px] font-semibold border',
                                    getProgressBadge(item.status_label).color,
                                ]"
                            >
                                {{ getProgressBadge(item.status_label).label }}
                            </span>
                        </TableCell>
                        <TableCell
                            class="text-xs text-muted-foreground whitespace-nowrap"
                        >
                            {{ item.last_updated_date || "-" }}
                        </TableCell>
                        <TableCell class="text-center">
                            <StatusBadge :status="item.status" />
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <Link
                                    v-if="canEdit"
                                    :href="`/cms/monitoring-kebijakan/${item.id}/edit`"
                                >
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="h-8 px-2.5 text-xs font-medium hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center"
                                    >
                                        <IconComponent
                                            name="Edit"
                                            :size="14"
                                            class="mr-1"
                                        />
                                        Edit
                                    </Button>
                                </Link>
                                <Button
                                    v-if="canDelete"
                                    variant="outline"
                                    size="sm"
                                    class="h-8 px-2.5 text-xs font-medium text-red-500 border-red-500/30 hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center"
                                    @click="handleDelete(item)"
                                >
                                    <IconComponent
                                        name="Trash"
                                        :size="14"
                                        class="mr-1"
                                    />
                                    Hapus
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
