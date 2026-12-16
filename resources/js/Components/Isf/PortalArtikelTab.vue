<script setup>
/**
 * PortalArtikelTab — Tab Buat & Kelola Artikel (Table, Detail, Create, Edit, Delete)
 * pada Portal Anggota khusus untuk role Admin & Super Admin.
 * Menggunakan komponen CMS ArtikelTableManager & ArtikelFormManager agar 100% identik dengan CMS.
 */
import { computed, ref } from "vue";
import {
    IconArrowLeft,
    IconDeviceFloppy,
    IconEdit,
    IconExternalLink,
    IconTrash,
} from "@tabler/icons-vue";
import { cmsResources, errorMessage } from "@/api/services/isfCmsService";
import { confirmDelete, alertSuccess, alertError } from "@/Composables/useAlert";
import { sanitizeHtml } from "@/Utils/sanitizeHtml";
import ArtikelTableManager from "@/Components/Cms/Artikel/ArtikelTableManager.vue";
import ArtikelFormManager from "@/Components/Cms/Artikel/ArtikelFormManager.vue";
import StatusBadge from "@/Pages/Cms/components/shared/StatusBadge.vue";
import LoadingIndicator from "@/Pages/Cms/components/shared/LoadingIndicator.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import {
    Button,
    Badge,
    Card,
    CardHeader,
    CardTitle,
    CardContent,
} from "@/Components/UI";

const props = defineProps({
    roles: {
        type: Array,
        default: () => [],
    },
    crudPermissions: {
        type: Object,
        default: () => ({}),
    },
});

const isSuperAdmin = computed(() =>
    (props.roles || []).includes("super-admin"),
);
const canCreate = computed(
    () =>
        isSuperAdmin.value ||
        props.crudPermissions?.artikel?.create !== false,
);
const canEdit = computed(
    () =>
        isSuperAdmin.value ||
        props.crudPermissions?.artikel?.edit !== false,
);
const canDelete = computed(
    () =>
        isSuperAdmin.value ||
        props.crudPermissions?.artikel?.delete !== false,
);

const viewMode = ref("list"); // 'list' | 'form' | 'detail'
const page = ref(1);
const tableRef = ref(null);
const formRef = ref(null);

const editingId = ref(null);

const detailItem = ref(null);
const detailLoading = ref(false);
const detailError = ref("");

function openCreate() {
    editingId.value = null;
    viewMode.value = "form";
}

function openEdit(item) {
    editingId.value = item.id;
    viewMode.value = "form";
}

async function openDetail(item) {
    viewMode.value = "detail";
    detailLoading.value = true;
    detailError.value = "";
    detailItem.value = null;
    try {
        detailItem.value = await cmsResources.artikel.get(item.id);
    } catch (e) {
        detailError.value = errorMessage(e, "Gagal memuat detail artikel.");
    } finally {
        detailLoading.value = false;
    }
}

function backToList() {
    viewMode.value = "list";
    editingId.value = null;
    detailItem.value = null;
}

async function onFormSaved() {
    backToList();
    if (tableRef.value?.loadData) {
        await tableRef.value.loadData();
    }
}

async function handleDeleteFromDetail() {
    if (!detailItem.value) return;
    const ok = await confirmDelete(detailItem.value.title);
    if (!ok) return;
    try {
        await cmsResources.artikel.remove(detailItem.value.id);
        alertSuccess("Artikel berhasil dihapus.");
        backToList();
        if (tableRef.value?.loadData) {
            await tableRef.value.loadData();
        }
    } catch (e) {
        alertError(errorMessage(e, "Gagal menghapus artikel."));
    }
}

const renderedDetailBody = computed(() => {
    const content = detailItem.value?.body || "";
    if (!content) return "";
    const normalized = /<[a-z][\s\S]*>/i.test(content)
        ? content
        : content.replace(/\n/g, "<br>");
    return sanitizeHtml(normalized);
});
</script>

<template>
    <section aria-labelledby="portal-artikel-heading" class="space-y-5">
        <span id="portal-artikel-heading" class="sr-only">
            Kelola Artikel Portal Anggota
        </span>

        <!-- MODE LIST: 100% identik dengan Kelola Artikel CMS -->
        <ArtikelTableManager
            v-if="viewMode === 'list'"
            ref="tableRef"
            :page="page"
            :is-member="false"
            :is-admin-or-super-admin="true"
            :can-create="canCreate"
            :can-edit="canEdit"
            :can-delete="canDelete"
            compact-container
            @update:page="page = $event"
            @create="openCreate"
            @edit="openEdit"
            @detail="openDetail"
        />

        <!-- MODE FORM: 100% identik dengan Form Artikel CMS -->
        <template v-else-if="viewMode === 'form'">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
                <div class="flex items-start gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9 px-3 text-xs shrink-0 cursor-pointer"
                        @click="backToList"
                    >
                        <IconArrowLeft class="w-4 h-4 mr-1" />
                        Kembali
                    </Button>
                    <div>
                        <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-foreground">
                            {{ editingId ? "Edit Artikel" : "Tambah Artikel Baru" }}
                        </h2>
                        <p class="text-xs sm:text-sm text-muted-foreground mt-0.5">
                            {{
                                editingId
                                    ? `Mengubah data artikel #${editingId}`
                                    : "Isi formulir berikut untuk menerbitkan artikel baru."
                            }}
                        </p>
                    </div>
                </div>

                <Button
                    type="button"
                    size="sm"
                    :disabled="Boolean(formRef?.saving) || Boolean(formRef?.loading)"
                    class="h-9 px-4 bg-red-600 hover:bg-red-700 text-white font-medium text-xs shrink-0 cursor-pointer"
                    @click="formRef?.submitForm()"
                >
                    <IconDeviceFloppy class="w-4 h-4 mr-1.5" />
                    {{ formRef?.saving ? "Menyimpan..." : "Simpan Artikel" }}
                </Button>
            </div>

            <ArtikelFormManager
                ref="formRef"
                :id="editingId"
                :is-member="false"
                :is-admin-or-super-admin="true"
                @saved="onFormSaved"
            />
        </template>

        <!-- MODE DETAIL PREVIEW -->
        <template v-else-if="viewMode === 'detail'">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-border">
                <div class="flex items-center gap-3 min-w-0">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9 px-3 text-xs shrink-0 cursor-pointer"
                        @click="backToList"
                    >
                        <IconArrowLeft class="w-4 h-4 mr-1" />
                        Kembali
                    </Button>
                    <div class="min-w-0">
                        <h2 class="text-lg sm:text-2xl font-bold tracking-tight text-foreground">
                            Detail Artikel
                        </h2>
                        <p v-if="detailItem" class="text-xs text-muted-foreground">
                            ID #{{ detailItem.id }} • {{ detailItem.category }}
                        </p>
                    </div>
                </div>

                <div v-if="detailItem" class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        v-if="detailItem.status === 'terbit'"
                        :href="`/artikel/${detailItem.category || 'kebijakan'}/${detailItem.slug}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 h-9 px-3 rounded-md border border-border text-xs font-medium hover:bg-muted"
                    >
                        <IconExternalLink class="w-3.5 h-3.5" />
                        Lihat di Publik
                    </a>
                    <Button
                        v-if="canEdit"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9 px-3 text-xs cursor-pointer"
                        @click="openEdit(detailItem)"
                    >
                        <IconEdit class="w-3.5 h-3.5 mr-1" />
                        Edit
                    </Button>
                    <Button
                        v-if="canDelete"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9 px-3 text-xs text-red-600 border-red-300 hover:bg-red-50 cursor-pointer"
                        @click="handleDeleteFromDetail"
                    >
                        <IconTrash class="w-3.5 h-3.5 mr-1" />
                        Hapus
                    </Button>
                </div>
            </div>

            <LoadingIndicator v-if="detailLoading" text="Memuat detail artikel..." />
            <ErrorMessage
                v-else-if="detailError"
                :message="detailError"
                @retry="openDetail({ id: detailItem?.id })"
            />

            <Card v-else-if="detailItem" class="border border-border/80 shadow-xs">
                <CardHeader class="space-y-3 border-b border-border/60">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge :status="detailItem.status" />
                        <Badge variant="outline" class="text-xs capitalize">
                            {{ detailItem.category }}
                        </Badge>
                        <span v-if="detailItem.subcategory" class="text-xs text-muted-foreground font-mono">
                            / {{ detailItem.subcategory }}
                        </span>
                    </div>
                    <CardTitle class="text-xl sm:text-2xl font-bold leading-snug">
                        {{ detailItem.title }}
                    </CardTitle>
                    <p v-if="detailItem.summary" class="text-sm text-muted-foreground leading-relaxed">
                        {{ detailItem.summary }}
                    </p>
                </CardHeader>
                <CardContent class="pt-5 space-y-5">
                    <img
                        v-if="detailItem.image_url"
                        :src="detailItem.image_url"
                        :alt="detailItem.image_alt || detailItem.title"
                        class="w-full max-w-2xl rounded-lg border border-border object-cover aspect-[3/2]"
                    />
                    <div
                        v-if="renderedDetailBody"
                        class="isf-article-body max-w-none"
                        v-html="renderedDetailBody"
                    />
                </CardContent>
            </Card>
        </template>
    </section>
</template>
