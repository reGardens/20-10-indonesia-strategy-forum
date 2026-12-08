<script setup>
import { useCmsPagination } from '@/Composables/useCmsPagination'
import { ref, computed } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { useI18n } from "@/Composables/useI18n";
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
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from "@/Components/UI";

defineOptions({ layout: CmsLayout });

const { t } = useI18n();

const props = defineProps({
    roles: { type: Array, required: true },
});

const currentPage = useCmsPagination()
const perPage = ref(10);

const paginatedRoles = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return props.roles.slice(start, start + perPage.value);
});

const showDeleteDialog = ref(false);
const roleToDelete = ref(null);

function confirmDelete(role) {
    roleToDelete.value = role;
    showDeleteDialog.value = true;
}

function deleteRole() {
    if (roleToDelete.value) {
        router.delete(`/cms/roles/${roleToDelete.value.id}`, {
            onSuccess: () => {
                showDeleteDialog.value = false;
                roleToDelete.value = null;
            },
        });
    }
}
</script>

<template>
    <Head :title="t('role.title')" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2">
                    <IconComponent name="Shield" :size="22" class="text-red-500 shrink-0" />
                    <span>{{ t("role.title") }}</span>
                </h1>
                <p class="text-xs text-muted-foreground mt-0.5">
                    Kelola daftar peran otorisasi pengguna pada sistem CMS.
                </p>
            </div>
            <Link href="/cms/roles/create" class="shrink-0">
                <Button class="bg-red-600 hover:bg-red-700 text-white text-xs font-semibold h-8 px-2.5 sm:h-9 sm:px-4 shadow-sm inline-flex items-center gap-1.5">
                    <IconComponent name="Plus" :size="15" />
                    <span>{{ t("role.add_role") }}</span>
                </Button>
            </Link>
        </div>

        <div class="rounded-xl border border-border bg-card overflow-hidden shadow-xs">
            <Table
                :current-page="currentPage"
                :per-page="perPage"
                :total="roles.length"
                @update:current-page="currentPage = $event"
                @update:per-page="perPage = $event; currentPage = 1"
            >
                <TableHeader>
                    <TableRow class="bg-muted/40 hover:bg-muted/40 border-b border-border">
                        <TableHead class="w-12 text-center text-xs">#</TableHead>
                        <TableHead class="text-xs">{{ t("role.name") }}</TableHead>
                        <TableHead class="w-32 text-xs">{{ t("role.guard") }}</TableHead>
                        <TableHead class="w-28 text-center text-xs">Users</TableHead>
                        <TableHead class="w-44 text-right text-xs">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="roles.length === 0">
                        <TableCell colspan="5" class="h-32 text-center text-xs text-muted-foreground">
                            <div class="flex flex-col items-center justify-center gap-1.5">
                                <IconComponent name="Shield" :size="24" class="text-muted-foreground/60" />
                                <span>{{ t("common.no_data") }}</span>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow
                        v-for="(role, idx) in paginatedRoles"
                        :key="role.id"
                        class="hover:bg-muted/30 transition border-b border-border/50"
                    >
                        <TableCell class="text-center font-mono text-xs text-muted-foreground">
                            {{ idx + 1 + (currentPage - 1) * perPage }}
                        </TableCell>
                        <TableCell>
                            <Badge
                                :class="
                                    role.name === 'super-admin'
                                        ? 'bg-purple-100 text-purple-700 dark:bg-purple-900 dark:text-purple-300'
                                        : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300'
                                "
                            >
                                <span class="line-clamp-2">{{ role.name }}</span>
                            </Badge>
                        </TableCell>
                        <TableCell class="text-xs font-mono text-muted-foreground">
                            {{ role.guard_name }}
                        </TableCell>
                        <TableCell class="text-center text-xs font-mono">
                            {{ role.users_count }}
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <Link :href="`/cms/roles/${role.id}/edit`">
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
                                    v-if="role.name !== 'super-admin'"
                                    variant="outline"
                                    size="sm"
                                    class="h-8 px-2.5 text-xs font-medium text-red-500 border-red-500/30 hover:bg-red-500/10 hover:text-red-600 hover:border-red-500 inline-flex items-center"
                                    @click="confirmDelete(role)"
                                >
                                    <IconComponent name="Trash" :size="14" class="mr-1" />
                                    Hapus
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <Dialog v-model:open="showDeleteDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t("common.delete") }}</DialogTitle>
                    <DialogDescription>{{ t("common.confirm_delete") }}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="showDeleteDialog = false">{{ t("common.cancel") }}</Button>
                    <Button variant="destructive" @click="deleteRole">{{ t("common.delete") }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
