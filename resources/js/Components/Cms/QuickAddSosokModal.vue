<script setup>
import { ref, computed, watch, onMounted } from "vue";
import { cmsResources, errorMessage } from "@/api/services/isfCmsService";
import { alertSuccess, alertWarning, alertError } from "@/Composables/useAlert";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import {
    Button,
    Input,
    Label,
    Modal,
    Select,
    SelectTrigger,
    SelectValue,
    SelectContent,
    SelectItem,
} from "@/Components/UI";

const props = defineProps({
    open: { type: Boolean, default: false },
    tokoh: { type: Object, default: null },
});

const emit = defineEmits(["update:open", "created", "updated"]);
const isEditMode = computed(() => Boolean(props.tokoh?.id));

const DEFAULT_CATEGORIES = [
    { slug: "eksekutif-birokrat", nama: "Eksekutif & Birokrat" },
    { slug: "legislatif-politisi", nama: "Legislatif & Politisi" },
    { slug: "hukum-yudikatif", nama: "Hukum & Yudikatif" },
    { slug: "akademisi-pakar", nama: "Akademisi & Pakar" },
    { slug: "ekonom-pelaku-usaha", nama: "Ekonom & Pelaku Usaha" },
    { slug: "aktivis-masyarakat-sipil", nama: "Aktivis & Masyarakat Sipil" },
    { slug: "tokoh-masyarakat-agama", nama: "Tokoh Masyarakat & Agama" },
];

const categoryOptions = ref(DEFAULT_CATEGORIES);
const name = ref("");
const roleCategory = ref("legislatif-politisi");
const saving = ref(false);
const errors = ref({});

async function loadCategories() {
    try {
        const res = await cmsResources.kategoriSosok.list({ per_page: 100 });
        const rows = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : [];
        const active = rows.filter((c) => !c.status || c.status === "terbit");
        if (active.length > 0) {
            categoryOptions.value = active;
            if (!active.some((c) => c.slug === roleCategory.value)) {
                roleCategory.value = active[0].slug;
            }
        }
    } catch {
        // fallback ke default
    }
}

function resetForm() {
    name.value = "";
    roleCategory.value = categoryOptions.value[0]?.slug || "legislatif-politisi";
    errors.value = {};
}

watch(
    () => [props.open, props.tokoh],
    ([isOpen, item]) => {
        if (!isOpen) return;
        errors.value = {};
        if (item?.id) {
            name.value = item.name || "";
            roleCategory.value = item.role_category || categoryOptions.value[0]?.slug || "legislatif-politisi";
        } else {
            resetForm();
        }
    },
    { immediate: true },
);

async function handleSubmit() {
    errors.value = {};
    if (!name.value.trim()) {
        errors.value.name = ["Nama Lengkap & Gelar wajib diisi."];
        return;
    }
    if (!roleCategory.value) {
        errors.value.role_category = ["Kategori Sosok wajib dipilih."];
        return;
    }

    saving.value = true;
    try {
        if (isEditMode.value) {
            const updated = await cmsResources.artikel.quickTokohUpdate(props.tokoh.id, {
                name: name.value.trim(),
                role_category: roleCategory.value,
            });
            alertSuccess(`Sosok "${updated?.name || name.value.trim()}" berhasil diperbarui.`);
            emit("updated", updated);
        } else {
            const created = await cmsResources.artikel.quickTokohStore({
                name: name.value.trim(),
                role_category: roleCategory.value,
            });
            alertWarning(
                `Sosok "${created?.name || name.value.trim()}" berhasil ditautkan. Jangan lupa lengkapi profil lengkapnya melalui modul Direktori Sosok.`,
            );
            emit("created", created);
        }
        emit("update:open", false);
        resetForm();
    } catch (err) {
        if (err?.response?.status === 422) {
            errors.value = err.response.data?.errors || {};
        } else {
            alertError(errorMessage(err, isEditMode.value ? "Gagal memperbarui sosok." : "Gagal menambahkan sosok baru."));
        }
    } finally {
        saving.value = false;
    }
}

onMounted(loadCategories);
</script>

<template>
    <Modal
        :open="open"
        @update:open="emit('update:open', $event)"
        :title="isEditMode ? 'Edit Sosok (Dari Form Artikel)' : 'Tambah Sosok Baru (Cepat)'"
        :description="
            isEditMode
                ? 'Ubah nama atau kategori sosok yang dibuat dari form artikel ini.'
                : 'Isi nama dan kategori tokoh untuk langsung ditautkan ke artikel.'
        "
        content-class="sm:max-w-md"
    >
        <form id="quick-add-sosok-form" @submit.prevent="handleSubmit" class="space-y-4 py-1">
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2.5 text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2.5">
                <IconComponent
                    name="AlertTriangle"
                    :size="15"
                    class="shrink-0 mt-0.5 text-amber-600 dark:text-amber-400"
                />
                <span>
                    {{
                        isEditMode
                            ? "Perubahan cepat hanya memperbarui nama dan kategori. Lengkapi biodata, jabatan, dan foto melalui modul Direktori Sosok."
                            : "Sosok baru dari form ini hanya menyimpan nama dan kategori. Jangan lupa lengkapi biodata, jabatan, dan foto melalui modul Direktori Sosok."
                    }}
                </span>
            </div>
            <div class="space-y-1.5">
                <Label for="quick-sosok-name" class="text-xs font-medium">
                    Nama Lengkap &amp; Gelar <span class="text-red-500">*</span>
                </Label>
                <Input
                    id="quick-sosok-name"
                    v-model="name"
                    placeholder="e.g. Prof. Dr. Budi Santoso, S.H."
                    class="h-9 text-xs"
                />
                <p v-if="errors.name?.[0]" class="text-xs text-red-500">{{ errors.name[0] }}</p>
            </div>

            <div class="space-y-1.5">
                <Label for="quick-sosok-category" class="text-xs font-medium">
                    Kategori Sosok <span class="text-red-500">*</span>
                </Label>
                <Select v-model="roleCategory">
                    <SelectTrigger id="quick-sosok-category" class="h-9 text-xs">
                        <SelectValue placeholder="Pilih Kategori Sosok" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="cat in categoryOptions"
                            :key="cat.slug"
                            :value="cat.slug"
                            class="text-xs"
                        >
                            {{ cat.nama }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p v-if="errors.role_category?.[0]" class="text-xs text-red-500">
                    {{ errors.role_category[0] }}
                </p>
            </div>
        </form>

        <template #footer>
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="emit('update:open', false)"
            >
                Batal
            </Button>
            <Button
                type="submit"
                form="quick-add-sosok-form"
                size="sm"
                :disabled="saving"
                class="bg-red-600 hover:bg-red-700 text-white"
            >
                {{ saving ? "Menyimpan..." : "Simpan & Tautkan" }}
            </Button>
        </template>
    </Modal>
</template>
