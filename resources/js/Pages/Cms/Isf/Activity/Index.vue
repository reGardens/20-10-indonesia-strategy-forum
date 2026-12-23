<script setup>
import { ref, onMounted, watch } from "vue";
import { Head } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import http from "@/api/http";
import { formatCmsDate } from "@/Utils/formatters";
import LoadingIndicator from "@/Pages/Cms/components/shared/LoadingIndicator.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import {
    Input,
    Badge,
    DatePicker,
    FilterSelect,
    Table,
    TableHeader,
    TableBody,
    TableRow,
    TableHead,
    TableCell,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

defineOptions({ layout: CmsLayout });

const items = ref([]);
const loading = ref(true);
const errorMsg = ref("");
const scope = ref("self");
const dateFilter = ref("");
const userFilter = ref("");
const actionFilter = ref("");
const contentFilter = ref("");
const search = ref("");
const page = ref(1);
const perPage = ref(20);
const meta = ref({ current_page: 1, last_page: 1, total: 0, per_page: 20 });
const userList = ref([]);
const usersPage = ref(1);
const usersLastPage = ref(1);
const usersLoadingMore = ref(false);

const userOptions = [
    { value: "", label: "Semua User" },
];

const actionOptions = [
    { value: "", label: "Semua Aksi" },
    { value: "tambah", label: "Tambah" },
    { value: "edit", label: "Edit" },
    { value: "hapus", label: "Hapus" },
    { value: "suka", label: "Suka" },
    { value: "simpan", label: "Simpan" },
    { value: "setujui", label: "Setujui" },
    { value: "tolak", label: "Tolak" },
];

const contentOptions = [
    { value: "", label: "Semua Konten" },
    { value: "artikel", label: "Artikel" },
    { value: "kategori", label: "Kategori" },
    { value: "banner", label: "Hero Banner" },
    { value: "infografik", label: "Infografik" },
    { value: "sosok", label: "Direktori Sosok" },
    { value: "politik", label: "Politik / Kursi Parlemen" },
    { value: "hukum", label: "Hukum (Glosarium & Timeline)" },
    { value: "kebijakan", label: "Kebijakan Publik" },
    { value: "opini", label: "Opini Publik" },
    { value: "survei", label: "Survei" },
    { value: "alert", label: "Alert Peringatan Dini" },
    { value: "briefing", label: "Email Briefing" },
    { value: "iklan", label: "Iklan" },
    { value: "qris", label: "QRIS" },
    { value: "report", label: "Report" },
    { value: "profil", label: "Profil & Akun" },
    { value: "pengaturan", label: "Pengaturan Halaman" },
];

function getActionBadgeClass(item) {
    const label = String(item?.action_label || "").toLowerCase();
    const act = String(item?.action || "").toLowerCase();
    if (label.includes("batal")) {
        return "bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30";
    }
    if (label.includes("suka")) {
        return "bg-pink-500/15 text-pink-700 dark:text-pink-300 border-pink-500/30";
    }
    if (label.includes("simpan")) {
        return "bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/30";
    }
    if (act === "deleted" || label.includes("hapus") || act === "rejected" || label.includes("tolak")) {
        return "bg-red-500/15 text-red-700 dark:text-red-300 border-red-500/30";
    }
    if (act === "updated" || label.includes("perbarui") || label.includes("ubah")) {
        return "bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30";
    }
    if (act === "created" || act === "approved" || label.includes("buat") || label.includes("tambah") || label.includes("setujui") || label.includes("daftar")) {
        return "bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30";
    }
    return "bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border-cyan-500/30";
}

async function loadData() {
    loading.value = true;
    errorMsg.value = "";
    try {
        const res = await http.get("/cms/aktifitas", {
            params: {
                content: contentFilter.value || undefined,
                user_id: userFilter.value || undefined,
                action: actionFilter.value || undefined,
                date: dateFilter.value || undefined,
                search: search.value || undefined,
                page: page.value,
                per_page: perPage.value,
            },
        });
        items.value = res.data?.data || [];
        if (Array.isArray(res.data?.users) && usersPage.value === 1) {
            userList.value = [{ value: "", label: "Semua User" }, ...res.data.users];
            usersLastPage.value = Number(res.data?.users_meta?.last_page) || 1;
        } else if (userList.value.length === 0) {
            userList.value = userOptions;
        }
        meta.value = res.data?.meta || {
            current_page: 1,
            last_page: 1,
            total: 0,
            per_page: perPage.value,
        };
        scope.value = res.data?.scope || "self";
    } catch (err) {
        errorMsg.value =
            err?.response?.data?.message || "Gagal memuat data aktifitas.";
    } finally {
        loading.value = false;
    }
}

async function loadMoreUsers() {
    if (usersLoadingMore.value || usersPage.value >= usersLastPage.value) return;
    usersLoadingMore.value = true;
    try {
        const nextPage = usersPage.value + 1;
        const res = await http.get("/cms/aktifitas/users", {
            params: { page: nextPage, per_page: 10 },
        });
        const rows = Array.isArray(res.data?.data) ? res.data.data : [];
        const existing = new Set(userList.value.map((u) => String(u.value)));
        userList.value = [
            ...userList.value,
            ...rows.filter((u) => !existing.has(String(u.value))),
        ];
        usersPage.value = Number(res.data?.current_page) || nextPage;
        usersLastPage.value = Number(res.data?.last_page) || usersLastPage.value;
    } catch {
        // abaikan gagal muat halaman user berikutnya
    } finally {
        usersLoadingMore.value = false;
    }
}

onMounted(loadData);

let debounceTimer = null;
watch(search, () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        page.value = 1;
        loadData();
    }, 350);
});

function onFilterChange() {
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
</script>

<template>
    <Head title="Aktifitas — Indonesia Strategy Forum" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <!-- Header -->
        <div
            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border"
        >
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground">
                    Aktifitas
                </h1>
                <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                    Catatan aktifitas penulisan artikel, rating sosok,
                    partisipasi survei, dan report pengguna.
                </p>
            </div>
        </div>

        <!-- Filter and Search -->
        <div
            class="cms-sticky-filter flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between"
        >
            <div class="relative w-full lg:w-72">
                <Input
                    v-model="search"
                    placeholder="Cari judul atau nama..."
                    class="pl-9 h-9 text-xs"
                />
                <IconComponent
                    name="Search"
                    :size="16"
                    class="absolute left-3 top-2.5 text-muted-foreground pointer-events-none"
                />
            </div>

            <div
                class="flex flex-wrap items-center gap-2 sm:gap-3 justify-start lg:justify-end"
            >
                <div class="w-36">
                    <DatePicker
                        id="filter-date-aktifitas"
                        v-model="dateFilter"
                        @update:model-value="onFilterChange"
                    />
                </div>

                <FilterSelect
                    id="filter-user-aktifitas"
                    v-model="userFilter"
                    placeholder="Semua User"
                    :options="userList.length ? userList : userOptions"
                    :has-more="usersPage < usersLastPage"
                    :loading-more="usersLoadingMore"
                    @load-more="loadMoreUsers"
                    @change="onFilterChange"
                />

                <FilterSelect
                    id="filter-aksi-aktifitas"
                    v-model="actionFilter"
                    placeholder="Semua Aksi"
                    :options="actionOptions"
                    @change="onFilterChange"
                />

                <FilterSelect
                    id="filter-konten-aktifitas"
                    v-model="contentFilter"
                    placeholder="Semua Konten"
                    :options="contentOptions"
                    @change="onFilterChange"
                />
            </div>
        </div>

        <!-- Loading & Error -->
        <LoadingIndicator
            v-if="loading && items.length === 0"
            text="Memuat aktifitas..."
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
                :sticky-actions="false"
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
                        <TableHead class="min-w-[280px] sm:min-w-[380px]">Aktifitas &amp; Keterangan</TableHead>
                        <TableHead class="text-right w-40 whitespace-nowrap">Waktu</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="items.length === 0">
                        <TableCell
                            colspan="3"
                            class="text-center py-10 text-muted-foreground text-sm"
                        >
                            Tidak ada data aktifitas ditemukan.
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(item, idx) in items"
                        :key="item.uid"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell
                            class="text-center font-mono text-xs text-muted-foreground"
                        >
                            {{
                                (meta.current_page - 1) * meta.per_page +
                                idx +
                                1
                            }}
                        </TableCell>
                        <TableCell>
                            <div
                                class="flex flex-wrap items-center gap-1.5 text-sm leading-snug"
                            >
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border mr-1"
                                    :class="{
                                        'bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/20':
                                            item.type === 'artikel',
                                        'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20':
                                            item.type === 'rating',
                                        'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20':
                                            item.type === 'survei',
                                        'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20':
                                            item.type === 'report',
                                        'bg-muted text-muted-foreground border-border':
                                            !['artikel', 'rating', 'survei', 'report'].includes(item.type),
                                    }"
                                >
                                    {{ item.type_label }}
                                </span>
                                <span class="font-bold text-foreground">{{
                                    item.actor_label || item.user_name
                                }}</span>
                                <span
                                    v-if="
                                        scope !== 'self' &&
                                        item.actor_label !== 'Anda'
                                    "
                                    class="text-[10px] uppercase font-mono px-1.5 py-0.5 rounded bg-muted text-muted-foreground/80"
                                >
                                    {{ item.user_role }}
                                </span>
                                <Badge
                                    variant="outline"
                                    :class="[
                                        'text-[11px] font-bold px-2 py-0.5 border pointer-events-none select-none',
                                        getActionBadgeClass(item),
                                    ]"
                                >
                                    {{ item.action_label }}
                                </Badge>
                                <span
                                    class="font-semibold text-red-600 dark:text-red-400"
                                    >"{{
                                        item.target_label || item.title
                                    }}"</span
                                >
                            </div>
                        </TableCell>
                        <TableCell
                            class="text-right text-xs text-muted-foreground whitespace-nowrap"
                        >
                            {{ formatCmsDate(item.created_at) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
