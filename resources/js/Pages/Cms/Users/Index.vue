<script setup>
import { computed, ref } from "vue";
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import axios from "axios";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { useI18n } from "@/Composables/useI18n";
import { confirmDelete, alertSuccess, alertError } from "@/Composables/useAlert";
import { useCmsBatchSelection } from "@/Composables/useCmsBatchSelection";
import CmsBatchToolbar from "@/Pages/Cms/components/shared/CmsBatchToolbar.vue";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import {
    Button,
    Badge,
    Table,
    TableHeader,
    TableBody,
    TableRow,
    TableHead,
    TableCell,
} from "@/Components/UI";

defineOptions({ layout: CmsLayout });
const { t } = useI18n();

const props = defineProps({
    users: { type: Object, required: true },
});

const inertiaPage = usePage();
const authUserId = computed(() => inertiaPage.props.auth?.user?.id);
const brokenAvatarIds = ref({});

function userInitials(name) {
    const clean = String(name || "").trim();
    if (!clean) return "?";
    const parts = clean.split(/\s+/);
    if (parts.length >= 2) {
        return `${parts[0][0] || ""}${parts[1][0] || ""}`.toUpperCase();
    }
    return clean.slice(0, 2).toUpperCase();
}

const {
    selectionMode,
    selectedIds,
    selectedCount,
    batchBusy,
    toggleSelectionMode,
    clearSelection,
    exitSelectionMode,
    isSelected,
    toggleRow,
    isAllSelected,
    toggleSelectAll,
} = useCmsBatchSelection();
// Data terpilih untuk tabel popup Batch (data di halaman lain tampil sebagai #id).
const batchSelectedItems = computed(() =>
  selectedIds.value.map((id) => {
    const row = (props.users?.data || []).find((r) => r.id === id)
    return row ? { id, title: row.name, meta: row.email || '' } : { id, title: '', meta: '' }
  })
)

function isDeletableUser(user) {
    return (
        user &&
        user.id !== authUserId.value &&
        user.email !== "superadmin@gmail.com" &&
        !user.roles?.some((r) => r.name === "super-admin")
    );
}

const selectableUserIds = computed(() =>
    (props.users?.data || []).filter(isDeletableUser).map((u) => u.id)
);

async function handleBatchDelete() {
    if (!selectedIds.value.length) return;
    const ok = await confirmDelete(`${selectedIds.value.length} pengguna terpilih`);
    if (!ok) return;
    batchBusy.value = true;
    try {
        const res = await axios.post("/cms/users/batch", {
            action: "delete",
            ids: selectedIds.value,
        });
        alertSuccess(res.data?.message || "Pengguna terpilih berhasil dihapus.");
        exitSelectionMode();
        router.reload({ only: ["users"], preserveScroll: true });
    } catch (err) {
        alertError(err?.response?.data?.message || "Gagal menghapus pengguna terpilih.");
    } finally {
        batchBusy.value = false;
    }
}

function handlePageChange(page) {
    router.get(
        '/cms/users',
        { page, per_page: props.users.per_page },
        { preserveState: true, preserveScroll: true }
    );
}

function handlePerPageChange(perPage) {
    router.get(
        '/cms/users',
        { page: 1, per_page: perPage },
        { preserveState: true, preserveScroll: true }
    );
}

async function handleDelete(user) {
    const confirmed = await confirmDelete(user.name);
    if (!confirmed) return;
    router.delete(`/cms/users/${user.id}`);
}

function formatDate(dateString) {
    if (!dateString) return "-";
    return new Date(dateString).toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}
</script>

<template>
    <Head title="Users" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2">
                    <IconComponent name="Users" :size="22" class="text-red-500 shrink-0" />
                    <span>Users</span>
                </h1>
                <p class="text-xs text-muted-foreground mt-0.5">
                    Kelola daftar akun pengguna, peran otorisasi, dan status verifikasi kontak.
                </p>
            </div>
            <Link href="/cms/users/create" class="shrink-0">
                <Button class="bg-red-600 hover:bg-red-700 text-white text-xs font-semibold h-8 px-2.5 sm:h-9 sm:px-4 shadow-sm inline-flex items-center gap-1.5">
                    <IconComponent name="Plus" :size="15" />
                    <span>{{ t("users.add_user") }}</span>
                </Button>
            </Link>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs text-muted-foreground">
                Total <strong class="text-foreground">{{ users.total || 0 }}</strong> pengguna terdaftar
            </span>
            <CmsBatchToolbar
                @start="toggleSelectionMode"
                :selection-mode="selectionMode"
                :selected-count="selectedCount"
                :selected-items="batchSelectedItems"
                item-label="pengguna"
                meta-label="Email"
                :busy="batchBusy"
                :can-move="false"
                :can-delete="true"
                @delete="handleBatchDelete"
                @close="exitSelectionMode"
            />
        </div>


        <div class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
            <Table
                :current-page="users.current_page || 1"
                :per-page="users.per_page || 10"
                :total="users.total || 0"
                :total-pages="users.last_page || 1"
                @update:current-page="handlePageChange"
                @update:per-page="handlePerPageChange"
            >
                <TableHeader>
                    <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
                        <TableHead :class="[selectionMode ? 'w-20' : 'w-12', 'text-center text-xs']">
                            <div class="inline-flex items-center justify-center gap-1.5">
                                <input
                                    v-if="selectionMode"
                                    type="checkbox"
                                    aria-label="Pilih semua pengguna di halaman ini"
                                    class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                                    :checked="isAllSelected(selectableUserIds)"
                                    @change="toggleSelectAll(selectableUserIds)"
                                />
                                <span>#</span>
                            </div>
                        </TableHead>
                        <TableHead class="w-16 text-center text-xs">Foto</TableHead>
                        <TableHead class="text-xs min-w-[180px] sm:min-w-[200px]">{{ t("users.name") }}</TableHead>
                        <TableHead class="text-xs">{{ t("users.email") }}</TableHead>
                        <TableHead class="text-xs">{{ t("users.role") }}</TableHead>
                        <TableHead class="text-xs">WhatsApp</TableHead>
                        <TableHead class="text-xs">{{ t("users.created_at") }}</TableHead>
                        <TableHead class="w-44 text-right text-xs">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="users.data.length === 0">
                        <TableCell colspan="8" class="h-32 text-center text-xs text-muted-foreground">
                            <div class="flex flex-col items-center justify-center gap-1.5">
                                <IconComponent name="Users" :size="24" class="text-muted-foreground/60" />
                                <span>{{ t("common.no_data") }}</span>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(user, idx) in users.data"
                        :key="user.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell class="text-center text-xs font-mono text-muted-foreground">
                            <div class="inline-flex items-center justify-center gap-1.5">
                                <input
                                    v-if="selectionMode && isDeletableUser(user)"
                                    type="checkbox"
                                    :aria-label="`Pilih pengguna ${user.name}`"
                                    class="h-3.5 w-3.5 rounded border-border accent-red-600 cursor-pointer"
                                    :checked="isSelected(user.id)"
                                    @change="toggleRow(user.id)"
                                />
                                <span>{{ ((users.current_page || 1) - 1) * (users.per_page || 10) + idx + 1 }}</span>
                            </div>
                        </TableCell>
                        <TableCell class="py-2.5 px-2 text-center">
                            <div class="w-10 h-10 rounded-md overflow-hidden border border-border bg-muted/60 mx-auto flex items-center justify-center shrink-0 shadow-2xs">
                                <img
                                    v-if="user.avatar_url && !brokenAvatarIds[user.id]"
                                    :src="user.avatar_url"
                                    :alt="user.name"
                                    class="w-full h-full object-cover"
                                    @error="brokenAvatarIds[user.id] = true"
                                />
                                <span
                                    v-else
                                    class="text-xs font-bold uppercase text-muted-foreground"
                                >
                                    {{ userInitials(user.name) }}
                                </span>
                            </div>
                        </TableCell>
                        <TableCell class="font-medium text-xs">
                            <div class="line-clamp-2">{{ user.name }}</div>
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">
                            <div class="line-clamp-2">{{ user.email }}</div>
                        </TableCell>
                        <TableCell>
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="role in user.roles"
                                    :key="role.id"
                                    :class="
                                        role.name === 'super-admin'
                                            ? 'bg-purple-100 text-purple-700 dark:bg-purple-900 dark:text-purple-300'
                                            : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300'
                                    "
                                >
                                    {{ role.name }}
                                </Badge>
                                <span
                                    v-if="!user.roles || user.roles.length === 0"
                                    class="text-xs text-muted-foreground"
                                >-</span>
                            </div>
                        </TableCell>
                        <TableCell>
                            <span class="text-xs font-mono text-muted-foreground">{{ user.whatsapp || "-" }}</span>
                            <span
                                v-if="user.whatsapp && $page.props.auth?.user?.whatsapp_verification"
                                :class="[
                                    'ml-2 inline-flex rounded px-1.5 py-0.5 text-[10px] font-semibold',
                                    user.whatsapp_verified_at
                                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300'
                                        : 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
                                ]"
                            >{{ user.whatsapp_verified_at ? "Terverifikasi" : "Belum" }}</span>
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">{{ formatDate(user.created_at) }}</TableCell>
                        <TableCell class="text-right">
                            <div
                                v-if="
                                    user.email !== 'superadmin@gmail.com' &&
                                    !user.roles?.some((r) => r.name === 'super-admin')
                                "
                                class="flex items-center justify-end gap-1.5"
                            >
                                <Link :href="`/cms/users/${user.id}/edit`">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="h-8 px-2.5 text-xs font-medium hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center"
                                    >
                                        <IconComponent name="Edit" :size="14" class="mr-1" />
                                        Edit
                                    </Button>
                                </Link>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="h-8 px-2.5 text-xs font-medium text-red-500 border-red-500/30 hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center"
                                    @click="handleDelete(user)"
                                >
                                    <IconComponent name="Trash" :size="14" class="mr-1" />
                                    Hapus
                                </Button>
                            </div>
                            <span
                                v-else
                                class="text-xs text-muted-foreground italic px-3"
                            >Protected</span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
