<script setup>
import { Head, Link, router } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { useI18n } from "@/Composables/useI18n";
import { confirmDelete } from "@/Composables/useAlert";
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
                        <TableHead class="w-12 text-center text-xs">#</TableHead>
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
                        <TableCell colspan="7" class="h-32 text-center text-xs text-muted-foreground">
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
                            {{ ((users.current_page || 1) - 1) * (users.per_page || 10) + idx + 1 }}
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
