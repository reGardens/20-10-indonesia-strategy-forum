<script setup>
import { useCmsPagination } from "@/Composables/useCmsPagination";
import { useFeaturePermission } from "@/Composables/useFeaturePermission";
import { ref, onMounted } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { cmsResources } from "@/api/services/isfCmsService";
import {
    confirmDelete,
    alertSuccess,
    alertError,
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

const { canCreate, canEdit, canDelete } = useFeaturePermission("email_briefing");

const items = ref([]);
const perPage = ref(10);
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 10 });
const loading = ref(true);
const errorMsg = ref("");

const search = ref("");
const statusFilter = ref("");
const page = useCmsPagination();
let searchTimeout = null;

async function loadData() {
    loading.value = true;
    errorMsg.value = "";
    try {
        const res = await cmsResources.emailBriefing.list({
            page: page.value,
            per_page: perPage.value,
            q: search.value || undefined,
            status: statusFilter.value || undefined,
        });
        items.value = res.data || [];
        meta.value = {
            current_page: res.current_page || 1,
            last_page: res.last_page || 1,
            total: res.total || 0,
            per_page: res.per_page || perPage.value,
        };
    } catch (err) {
        errorMsg.value =
            err?.response?.data?.message || "Gagal memuat email briefing.";
    } finally {
        loading.value = false;
    }
}

function onSearchInput() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        page.value = 1;
        loadData();
    }, 350);
}

function onStatusChange(val) {
    statusFilter.value = val;
    page.value = 1;
    loadData();
}

function onPageChange(newPage) {
    page.value = newPage;
    loadData();
}

function onPerPageChange(newPerPage) {
    perPage.value = newPerPage;
    page.value = 1;
    loadData();
}

async function handleDelete(item) {
    const confirmed = await confirmDelete(item.ringkasan_judul);
    if (!confirmed) return;
    try {
        await cmsResources.emailBriefing.remove(item.id);
        alertSuccess("Email briefing berhasil dihapus.");
        loadData();
    } catch (err) {
        alertError(err?.response?.data?.message || "Gagal menghapus briefing.");
    }
}

function formatDate(val) {
    if (!val) return "-";
    return new Date(val).toLocaleDateString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
    });
}

onMounted(() => {
    loadData();
});
</script>

<template>
    <Head title="Kelola Email Briefing — Indonesia Strategy Forum" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <!-- Header -->
        <div
            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border"
        >
            <div>
                <h1
                    class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2 flex-wrap"
                >
                    <span>Kelola Email Briefing</span>
                    <Badge
                        class="bg-red-500/10 text-red-600 dark:text-red-400 border border-red-500/20 text-xs"
                    >
                        {{ meta.total }} Total
                    </Badge>
                </h1>
                <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                    Kelola surel briefing eksekutif mingguan untuk anggota
                    terdaftar ISF.
                </p>
            </div>
            <Link v-if="canCreate" href="/cms/email-briefing/create" class="shrink-0">
                <Button
                    class="h-8 px-2.5 text-xs sm:h-9 sm:px-4 sm:text-sm bg-red-600 hover:bg-red-700 text-white font-medium shadow-sm inline-flex items-center gap-1.5"
                >
                    <IconComponent name="Plus" :size="15" />
                    <span>Buat Briefing Baru</span>
                </Button>
            </Link>
        </div>

        <!-- Filter and Search -->
        <div
            class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between"
        >
            <div class="relative w-full sm:w-80">
                <Input
                    v-model="search"
                    @input="onSearchInput"
                    placeholder="Cari judul briefing..."
                    class="pl-9 h-9 text-xs"
                />
                <IconComponent
                    name="Search"
                    :size="16"
                    class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
                />
            </div>

            <div
                class="flex items-center gap-2 w-full sm:w-auto justify-start py-0.5"
            >
                <FilterSelect
                    id="filter-status-briefing"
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

        <!-- Loading & Error -->
        <LoadingIndicator
            v-if="loading && items.length === 0"
            text="Memuat briefing..."
        />
        <ErrorMessage
            v-else-if="errorMsg"
            :message="errorMsg"
            @retry="loadData"
        />

        <!-- Table -->
        <div
            v-else
            class="rounded-xl border border-border bg-card overflow-hidden shadow-xs"
        >
            <Table
                :current-page="meta.current_page"
                :per-page="meta.per_page"
                :total="meta.total"
                :total-pages="meta.last_page"
                @update:current-page="onPageChange"
                @update:per-page="onPerPageChange"
            >
                <TableHeader>
                    <TableRow
                        class="bg-muted/40 hover:bg-muted/40 border-b border-border"
                    >
                        <TableHead class="w-12 text-center text-xs"
                            >#</TableHead
                        >
                        <TableHead class="w-[40%]">Judul Briefing</TableHead>
                        <TableHead>Penerima Contoh</TableHead>
                        <TableHead>Organisasi</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Tanggal</TableHead>
                        <TableHead class="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="items.length === 0">
                        <TableCell
                            colspan="7"
                            class="text-center py-10 text-muted-foreground text-sm"
                        >
                            Tidak ada data email briefing ditemukan.
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(item, idx) in items"
                        :key="item.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell
                            class="text-center text-xs font-mono text-muted-foreground"
                        >
                            {{
                                (meta.current_page - 1) * meta.per_page +
                                idx +
                                1
                            }}
                        </TableCell>
                        <TableCell
                            class="py-3 font-semibold text-foreground text-sm"
                        >
                            <div class="line-clamp-2">
                                {{ item.ringkasan_judul }}
                            </div>
                        </TableCell>
                        <TableCell class="text-xs text-foreground font-medium">
                            <div class="line-clamp-2">{{ item.penerima }}</div>
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">
                            <div class="line-clamp-2">
                                {{ item.organisasi }}
                            </div>
                        </TableCell>
                        <TableCell>
                            <StatusBadge :status="item.status" />
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">
                            {{ formatDate(item.tanggal) }}
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a
                                    :href="`/cms/email-briefing/${item.id}/preview`"
                                    target="_blank"
                                    class="h-8 px-2.5 inline-flex items-center gap-1 rounded-md text-xs font-medium border border-border bg-card text-foreground hover:bg-accent transition"
                                    title="Buka pratinjau surel di tab baru"
                                >
                                    <IconComponent
                                        name="ExternalLink"
                                        :size="13"
                                    />
                                    <span>Pratinjau</span>
                                </a>
                                <Link
                                    v-if="canEdit"
                                    :href="`/cms/email-briefing/${item.id}/edit`"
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
