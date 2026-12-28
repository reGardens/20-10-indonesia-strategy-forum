<script setup>
import { ref, reactive, computed, watch, onMounted } from "vue";
import { cmsResources, errorMessage } from "@/api/services/isfCmsService";
import { confirmAction, confirmDelete, alertSuccess, alertError } from "@/Composables/useAlert";
import { useCmsForm } from "@/Composables/useCmsForm";
import { useSlugCheck } from "@/Composables/useSlugCheck";
import { generateSlug } from "@/Utils/slugify";
import {
    activeCategories as CATEGORIES,
    loadCategories,
    getSubcategoriesFor,
    normalizeCanonicalSubcategory,
} from "@/Pages/Cms/Isf/options";
import RepeatableRows from "@/Pages/Cms/components/shared/RepeatableRows.vue";
import LoadingIndicator from "@/Pages/Cms/components/shared/LoadingIndicator.vue";
import ErrorMessage from "@/Pages/Cms/components/shared/ErrorMessage.vue";
import ImageUploadTab from "@/Components/Cms/ImageUploadTab.vue";
import StatusSelectWithBadge from "@/Components/Cms/StatusSelectWithBadge.vue";
import TokohMultiSelect from "@/Components/Cms/TokohMultiSelect.vue";
import TagMultiSelect from "@/Components/Cms/TagMultiSelect.vue";
import QuickAddSosokModal from "@/Components/Cms/QuickAddSosokModal.vue";
import ArticleMultiSelect from "@/Components/Cms/ArticleMultiSelect.vue";
import {
    Button,
    Input,
    Label,
    Card,
    CardHeader,
    CardTitle,
    CardDescription,
    CardContent,
    RichTextEditor,
    DatePicker,
    Select,
    SelectTrigger,
    SelectValue,
    SelectContent,
    SelectItem,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

const props = defineProps({
    id: { type: Number, default: null },
    isMember: { type: Boolean, default: false },
    isAdminOrSuperAdmin: { type: Boolean, default: true },
    authUser: { type: Object, default: null },
});

const emit = defineEmits(["saved"]);

const isEdit = computed(() => Boolean(props.id));
const wasRejectedByMember = ref(false);

const factBlockFields = [
    {
        key: "claim",
        label: "Klaim / Poin Fakta",
        type: "textarea",
        span: "sm:col-span-2 lg:col-span-3",
        required: true,
        placeholder: "Klaim atau ringkasan data penting...",
    },
    {
        key: "sourceTitle",
        label: "Nama Sumber",
        type: "text",
        required: true,
        placeholder: "e.g. Kementerian ESDM",
    },
    {
        key: "sourceUrl",
        label: "URL Sumber (https://)",
        type: "url",
        required: true,
        placeholder: "https://...",
    },
    {
        key: "sourceDate",
        label: "Tanggal Sumber",
        type: "date",
        required: true,
    },
];

const DEFAULTS = {
    slug: "",
    title: "",
    category: "kebijakan",
    subcategory: "",
    published_at: new Date().toISOString().slice(0, 10),
    summary: "",
    meta_title: "",
    meta_description: "",
    body: "",
    author_name: "",
    author_role: "",
    author_avatar: "",
    image_alt: "",
    image_url: "",
    link_url: "",
    baca_juga_article_ids: [],
    baca_juga_preview: [],
    fact_blocks: [],
    show_in_running_text: false,
    running_text_order: null,
    show_in_top_rank: false,
    top_rank_order: null,
    is_expert_opinion: false,
    expert_name: "",
    expert_title: "",
    expert_avatar: "",
    show_in_terkini: true,
    is_popular: false,
    popular_rank: null,
    is_by_member: false,
    status: "draf",
    related_tokoh_ids: [],
    tag_ids: [],
    new_tags: [],
    tags_preview: [],
};

const clone = (val) => JSON.parse(JSON.stringify(val));

const form = reactive(clone(DEFAULTS));
const errors = ref({});
const loading = ref(Boolean(props.id));
const loadError = ref("");
const saving = ref(false);
const slugManuallyEdited = ref(false);
const tokohSelectRef = ref(null);
const quickSosokOpen = ref(false);
const editingQuickSosok = ref(null);

const { slugWarning } = useSlugCheck({
    module: "artikel",
    slugGetter: () => form.slug,
    excludeIdGetter: () => props.id,
});

function openCreateQuickSosok() {
    editingQuickSosok.value = null;
    quickSosokOpen.value = true;
}

function onEditQuickSosok(tokoh) {
    if (!tokoh?.is_quick_created) return;
    editingQuickSosok.value = { ...tokoh };
    quickSosokOpen.value = true;
}

async function onDeleteQuickSosok(tokoh) {
    if (!tokoh?.id || !tokoh?.is_quick_created) return;
    const confirmed = await confirmDelete(tokoh.name || "Sosok");
    if (!confirmed) return;
    try {
        await cmsResources.artikel.quickTokohRemove(tokoh.id);
        tokohSelectRef.value?.removeDeletedTokoh(tokoh.id);
        alertSuccess(`Sosok "${tokoh.name}" berhasil dihapus.`);
    } catch (err) {
        alertError(errorMessage(err, "Gagal menghapus sosok."));
    }
}

function onQuickSosokCreated(createdTokoh) {
    if (createdTokoh) {
        tokohSelectRef.value?.addCreatedTokoh(createdTokoh);
    }
}

function onQuickSosokUpdated(updatedTokoh) {
    if (updatedTokoh) {
        tokohSelectRef.value?.updateTokohItem(updatedTokoh);
    }
    editingQuickSosok.value = null;
}

function fillForm(record) {
    for (const key of Object.keys(DEFAULTS)) {
        if (key === "tags_preview") {
            form.tags_preview = Array.isArray(record?.tags) ? clone(record.tags) : [];
            continue;
        }
        if (key === "baca_juga_preview") {
            form.baca_juga_preview = Array.isArray(record?.baca_juga_articles)
                ? clone(record.baca_juga_articles)
                : [];
            continue;
        }
        if (key === "new_tags") {
            form.new_tags = [];
            continue;
        }
        const value = record?.[key];
        form[key] =
            value === null || value === undefined
                ? clone(DEFAULTS[key])
                : clone(value);
    }
}

function buildPayload() {
    const data = {};
    for (const key of Object.keys(DEFAULTS)) {
        if (key === "tags_preview" || key === "baca_juga_preview") continue;
        data[key] = clone(form[key]);
    }
    return data;
}

function onBacaJugaChange(list) {
    const safeList = Array.isArray(list) ? list.slice(0, 1) : [];
    form.baca_juga_preview = safeList;
    form.baca_juga_article_ids = safeList
        .map((item) => Number(item?.id))
        .filter((id) => Number.isFinite(id) && id > 0);
}

function err(key) {
    if (errors.value[key]?.[0]) return errors.value[key][0];
    const match = Object.keys(errors.value).find(
        (k) => k === key || k.startsWith(`${key}.`),
    );
    return match ? errors.value[match]?.[0] || "" : "";
}

async function load() {
    if (!props.id) {
        Object.assign(form, clone(DEFAULTS));
        slugManuallyEdited.value = false;
        loading.value = false;
        loadError.value = "";
        return;
    }
    loading.value = true;
    loadError.value = "";
    try {
        const record = await cmsResources.artikel.get(props.id);
        fillForm(record);
        // Biarkan slug kembali mengikuti judul bila judul diedit, hingga user mengubah kolom slug secara manual
        slugManuallyEdited.value = false;
        if (form.is_by_member && form.status === "ditolak") {
            wasRejectedByMember.value = true;
        }
        if (form.subcategory) {
            form.subcategory = normalizeCanonicalSubcategory(
                form.category,
                form.subcategory,
            );
        }
    } catch (error) {
        loadError.value = errorMessage(error, "Data gagal dimuat.");
    } finally {
        loading.value = false;
    }
}

function getCanonicalDetailUrl(cat, slug) {
    if (!slug) return "";
    const c = cat || "kebijakan";
    return `/artikel/${c}/${slug}`;
}

function onTitleInput(e) {
    const val = e?.target?.value ?? form.title;
    if (!props.isMember && slugManuallyEdited.value) {
        return;
    }
    if (!val || !String(val).trim()) {
        form.slug = "";
        form.link_url = "";
        return;
    }
    form.slug = generateSlug(val);
    form.link_url = getCanonicalDetailUrl(form.category, form.slug);
}

function onSlugInput(e) {
    if (props.isMember) return;
    const raw = String(e?.target?.value ?? form.slug ?? "");
    const sanitized = raw
        .toLowerCase()
        .replace(/\s+/g, "-")
        .replace(/[^a-z0-9-]/g, "")
        .replace(/-+/g, "-");
    form.slug = sanitized;
    slugManuallyEdited.value = sanitized.trim() !== "";
    form.link_url = getCanonicalDetailUrl(form.category, form.slug);
}

async function handleSave() {
    if (
        isEdit.value &&
        props.isAdminOrSuperAdmin &&
        wasRejectedByMember.value
    ) {
        const ok = await confirmAction({
            title: "Konversi ke Artikel Reguler?",
            text: 'Menyimpan perubahan ini akan mengubah artikel "by member" yang ditolak menjadi artikel reguler dan menghapus status penolakan. Lanjutkan menyimpan?',
            confirmText: "Ya, Simpan & Konversi",
            cancelText: "Batal",
            icon: "warning",
        });
        if (!ok) return;
        form.is_by_member = false;
        if (form.status === "ditolak") {
            form.status = "draf";
        }
    }
    if (!form.slug && form.title) {
        form.slug = generateSlug(form.title);
    } else if (form.slug) {
        form.slug = generateSlug(form.slug);
    }
    if (props.isMember) {
        if (!form.author_name) form.author_name = props.authUser?.name || "";
        if (!form.author_role)
            form.author_role = props.authUser?.author_role || "Member ISF";
        form.author_avatar = props.authUser?.avatar_url || props.authUser?.author_avatar || "";
    }
    form.link_url = getCanonicalDetailUrl(form.category, form.slug);

    saving.value = true;
    errors.value = {};
    try {
        const result = props.id
            ? await cmsResources.artikel.update(props.id, buildPayload())
            : await cmsResources.artikel.create(buildPayload());
        alertSuccess("Berhasil disimpan.");
        emit("saved", result);
    } catch (error) {
        if (error?.response?.status === 422) {
            errors.value = error.response.data.errors || {};
            const errorEntries = Object.entries(errors.value);
            const firstEntry = errorEntries[0];
            const firstMsg = firstEntry
                ? `${firstEntry[0]}: ${firstEntry[1]?.[0] || ""}`
                : "";
            alertError(
                firstMsg
                    ? `Periksa isian (${firstMsg})`
                    : "Periksa kembali isian yang ditandai.",
            );
            setTimeout(() => {
                const firstErrEl = document.querySelector(
                    ".text-red-500, .text-red-400, .border-red-500",
                );
                firstErrEl?.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }, 100);
        } else {
            alertError(errorMessage(error));
        }
    } finally {
        saving.value = false;
    }
}

onMounted(async () => {
    await loadCategories();
    if (props.id) {
        await load();
    } else if (props.isMember) {
        if (!form.author_name) form.author_name = props.authUser?.name || "";
        if (!form.author_role)
            form.author_role = props.authUser?.author_role || "Member ISF";
        form.author_avatar = props.authUser?.avatar_url || props.authUser?.author_avatar || "";
    }
    if (!isEdit.value && !form.link_url && form.slug) {
        form.link_url = getCanonicalDetailUrl(form.category, form.slug);
    }
});

watch(
    () => props.id,
    () => {
        wasRejectedByMember.value = false;
        errors.value = {};
        load();
    },
);

watch(
    () => props.authUser,
    (user) => {
        if (props.isMember && user) {
            if (!form.author_name) form.author_name = user.name || "";
            if (!form.author_role)
                form.author_role = user.author_role || "Member ISF";
            form.author_avatar = user.avatar_url || user.author_avatar || "";
        }
    },
    { immediate: true },
);

const availableSubcategories = computed(() => getSubcategoriesFor(form.category));
const catVisibleCount = ref(10);
const subVisibleCount = ref(10);

const displayedFormCategories = computed(() => {
    const all = CATEGORIES.value || [];
    const slice = all.slice(0, catVisibleCount.value);
    if (form.category && !slice.some((c) => c.value === form.category)) {
        const current = all.find((c) => c.value === form.category);
        if (current) return [...slice, current];
    }
    return slice;
});

const displayedFormSubcategories = computed(() => {
    const all = availableSubcategories.value || [];
    const slice = all.slice(0, subVisibleCount.value);
    if (form.subcategory && !slice.some((s) => s.value === form.subcategory)) {
        const current = all.find((s) => s.value === form.subcategory);
        if (current) return [...slice, current];
    }
    return slice;
});

function onCategoryScroll(e) {
    const el = e?.target;
    if (!el) return;
    if (el.scrollTop + el.clientHeight >= el.scrollHeight - 24 && catVisibleCount.value < CATEGORIES.value.length) {
        catVisibleCount.value += 10;
    }
}

function onSubcategoryScroll(e) {
    const el = e?.target;
    if (!el) return;
    if (el.scrollTop + el.clientHeight >= el.scrollHeight - 24 && subVisibleCount.value < availableSubcategories.value.length) {
        subVisibleCount.value += 10;
    }
}

const subcategoryValue = computed({
    get: () => form.subcategory || "__NONE__",
    set: (val) => {
        form.subcategory = val === "__NONE__" ? "" : val;
    },
});

watch(
    () => form.category,
    (newCat) => {
        if (loading.value) return;
        const validValues = availableSubcategories.value.map((s) => s.value);
        if (form.subcategory && !validValues.includes(form.subcategory)) {
            form.subcategory = "";
        }
        if (form.slug) {
            form.link_url = getCanonicalDetailUrl(newCat, form.slug);
        }
    },
);

watch([() => form.slug, () => form.category], ([newSlug, newCat]) => {
    if (newSlug) {
        form.link_url = getCanonicalDetailUrl(newCat, newSlug);
    }
});

defineExpose({ submitForm: handleSave, saving, loading });
</script>

<template>
    <div>
        <LoadingIndicator v-if="loading" text="Memuat data artikel..." />
        <ErrorMessage v-else-if="loadError" :message="loadError" @retry="load" />

        <form v-else @submit.prevent="handleSave" class="space-y-6">
            <div
                v-if="isMember"
                class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2.5"
            >
                <IconComponent
                    name="AlertTriangle"
                    :size="16"
                    class="shrink-0 mt-0.5 text-amber-600 dark:text-amber-400"
                />
                <span>
                    Artikel akan ditinjau terlebih dahulu oleh tim redaksi/admin sebelum diterbitkan ke halaman publik. Notifikasi status artikel akan muncul otomatis atau silakan cek statusnya secara berkala.
                </span>
            </div>

            <div
                v-if="isEdit && isAdminOrSuperAdmin && wasRejectedByMember"
                class="p-4 rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-300 text-xs flex items-start gap-2.5"
            >
                <IconComponent
                    name="AlertTriangle"
                    :size="16"
                    class="shrink-0 mt-0.5 text-amber-600 dark:text-amber-400"
                />
                <div>
                    <p class="font-semibold">
                        Konversi Artikel "by member" yang Ditolak
                    </p>
                    <p class="mt-0.5 text-amber-700 dark:text-amber-300/90">
                        Menyimpan perubahan ini akan mengubah artikel menjadi artikel reguler dan menghapus status penolakan sebelumnya.
                    </p>
                </div>
            </div>

            <!-- Informasi Utama -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base font-semibold">Informasi Utama</CardTitle>
                    <CardDescription class="text-xs">
                        Judul, slug unik, kategori dan status publikasi artikel.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="title" class="text-xs font-medium">
                            Judul Artikel <span class="text-red-500">*</span>
                        </Label>
                        <Input
                            id="title"
                            v-model="form.title"
                            @input="onTitleInput"
                            placeholder="e.g. Arah Kebijakan Energi Baru Terbarukan 2026"
                            class="h-9 text-sm"
                        />
                        <p v-if="err('title')" class="text-xs text-red-500 font-medium">
                            {{ err("title") }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <Label for="slug" class="text-xs font-medium">
                                Slug URL <span class="text-red-500">*</span>
                            </Label>
                            <Input
                                id="slug"
                                v-model="form.slug"
                                :disabled="isMember"
                                @input="onSlugInput"
                                placeholder="Dibuat otomatis dari judul atau ketik slug..."
                                :class="[
                                    'h-9 font-mono text-xs',
                                    isMember ? 'bg-muted/50 text-muted-foreground' : 'bg-background text-foreground',
                                ]"
                            />
                            <p class="text-[11px] text-muted-foreground">
                                {{
                                    isMember
                                        ? "Dibuat otomatis dari judul artikel."
                                        : "Otomatis terisi dari judul, dapat diedit sesuai kebutuhan URL."
                                }}
                            </p>
                            <p v-if="slugWarning" class="text-xs text-amber-600 dark:text-amber-400 font-medium">
                                ⚠ {{ slugWarning }}
                            </p>
                            <p v-if="err('slug')" class="text-xs text-red-500 font-medium">
                                {{ err("slug") }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="category" class="text-xs font-medium">
                                Kategori <span class="text-red-500">*</span>
                            </Label>
                            <Select v-model="form.category" @update:open="(o) => { if (o) catVisibleCount = 10 }">
                                <SelectTrigger
                                    id="category"
                                    class="h-9 text-xs font-medium bg-background border-input"
                                >
                                    <SelectValue placeholder="Select Kategori" />
                                </SelectTrigger>
                                <SelectContent @viewport-scroll="onCategoryScroll">
                                    <SelectItem
                                        v-for="cat in displayedFormCategories"
                                        :key="cat.value"
                                        :value="cat.value"
                                        class="text-xs font-medium cursor-pointer"
                                    >
                                        {{ cat.label }}
                                    </SelectItem>
                                    <div
                                        v-if="catVisibleCount < CATEGORIES.length"
                                        class="px-2 py-1.5 text-center text-[10.5px] text-muted-foreground border-t border-border/50"
                                    >
                                        Gulir ke bawah untuk muat lagi...
                                    </div>
                                </SelectContent>
                            </Select>
                            <p v-if="err('category')" class="text-xs text-red-500 font-medium">
                                {{ err("category") }}
                            </p>
                        </div>

                        <!-- Sub-Kategori -->
                        <div
                            v-if="availableSubcategories.length > 0"
                            class="space-y-1.5 sm:col-span-2"
                        >
                            <Label for="subcategory" class="text-xs font-medium">
                                Sub-Kategori
                            </Label>
                            <Select v-model="subcategoryValue" @update:open="(o) => { if (o) subVisibleCount = 10 }">
                                <SelectTrigger
                                    id="subcategory"
                                    class="h-9 text-xs font-medium bg-background border-input"
                                >
                                    <SelectValue placeholder="Select Sub-Kategori" />
                                </SelectTrigger>
                                <SelectContent @viewport-scroll="onSubcategoryScroll">
                                    <SelectItem
                                        value="__NONE__"
                                        class="text-xs font-medium cursor-pointer"
                                    >
                                        -- Tanpa Sub-Kategori (Utama) --
                                    </SelectItem>
                                    <SelectItem
                                        v-for="sub in displayedFormSubcategories"
                                        :key="sub.value"
                                        :value="sub.value"
                                        class="text-xs font-medium cursor-pointer"
                                    >
                                        {{ sub.label }}
                                    </SelectItem>
                                    <div
                                        v-if="subVisibleCount < availableSubcategories.length"
                                        class="px-2 py-1.5 text-center text-[10.5px] text-muted-foreground border-t border-border/50"
                                    >
                                        Gulir ke bawah untuk muat lagi...
                                    </div>
                                </SelectContent>
                            </Select>
                            <p class="text-[11px] text-muted-foreground">
                                Tentukan sub-rubrik artikel (mis. Pemilu &amp; Pilkada, DPR/DPD/MPR, Eksekutif, Dinamika Partai).
                            </p>
                            <p v-if="err('subcategory')" class="text-xs text-red-500 font-medium">
                                {{ err("subcategory") }}
                            </p>
                        </div>
                    </div>

                    <div v-if="!isMember" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <Label for="published_at" class="text-xs font-medium">
                                Tanggal Publikasi <span class="text-red-500">*</span>
                            </Label>
                            <DatePicker id="published_at" v-model="form.published_at" />
                            <p v-if="err('published_at')" class="text-xs text-red-500 font-medium">
                                {{ err("published_at") }}
                            </p>
                        </div>

                        <StatusSelectWithBadge
                            id="status-artikel"
                            v-model="form.status"
                            label="Status"
                            :required="true"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="summary" class="text-xs font-medium">
                            Ringkasan Eksekutif (Summary)
                        </Label>
                        <textarea
                            id="summary"
                            v-model="form.summary"
                            rows="3"
                            placeholder="Ringkasan singkat artikel (tampil di kartu Beranda / hero)..."
                            class="w-full rounded-md border border-input bg-background p-3 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring leading-relaxed"
                        />
                        <p v-if="err('summary')" class="text-xs text-red-500 font-medium">
                            {{ err("summary") }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <!-- Penulis & Tautan -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base font-semibold">
                        Penulis, Tautan &amp; Media
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Detail atribusi penulis, target navigasi, dan aset grafis artikel.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <template v-if="!isMember">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <Label for="author_name" class="text-xs font-medium">
                                    Nama Penulis / Tim Riset
                                </Label>
                                <Input
                                    id="author_name"
                                    v-model="form.author_name"
                                    placeholder="e.g. Tim Riset Kebijakan ISF"
                                    class="h-9 text-xs"
                                />
                                <p v-if="err('author_name')" class="text-xs text-red-500 font-medium">
                                    {{ err("author_name") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="author_role" class="text-xs font-medium">
                                    Jabatan / Keahlian
                                </Label>
                                <Input
                                    id="author_role"
                                    v-model="form.author_role"
                                    placeholder="e.g. Analis Regulasi"
                                    class="h-9 text-xs"
                                />
                                <p v-if="err('author_role')" class="text-xs text-red-500 font-medium">
                                    {{ err("author_role") }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="isAdminOrSuperAdmin"
                            class="space-y-1.5 p-3.5 rounded-lg border border-border bg-muted/20"
                        >
                            <Label class="text-xs font-semibold flex items-center gap-1.5">
                                <IconComponent name="User" :size="14" class="text-isf-red" />
                                <span>Foto Penulis (Ukuran 1:1 Kecil)</span>
                            </Label>
                            <p class="text-[11px] text-muted-foreground">
                                Unggah foto profil penulis dengan rasio aspek persegi 1:1 untuk identitas artikel.
                            </p>
                            <ImageUploadTab
                                v-model="form.author_avatar"
                                aspect-class="aspect-square w-24 h-24 max-h-24"
                                preview-label="Pratinjau Foto Penulis (1:1)"
                                placeholder="https://... (URL foto penulis 1:1)"
                                hint="Rekomendasi rasio 1:1 (contoh 400×400 px), format JPG, PNG, atau WebP (maks. 3 MB)."
                            />
                            <p v-if="err('author_avatar')" class="text-xs text-red-500 font-medium">
                                {{ err("author_avatar") }}
                            </p>
                        </div>
                    </template>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-medium">
                            URL Gambar Sampul <span class="text-red-500">*</span>
                        </Label>
                        <ImageUploadTab
                            v-model="form.image_url"
                            aspect-class="aspect-[3/2]"
                            placeholder="https://..."
                            hint="Rekomendasi rasio 3:2 (contoh 1200×800 px), format JPG, PNG, atau WebP (maks. 3 MB)."
                        />
                        <p v-if="err('image_url')" class="text-xs text-red-500 font-medium">
                            {{ err("image_url") }}
                        </p>
                    </div>

                    <div v-if="form.image_url" class="space-y-1.5">
                        <Label for="image_alt" class="text-xs font-medium">
                            Deskripsi Gambar (Alt Text) <span class="text-red-500">*</span>
                        </Label>
                        <Input
                            id="image_alt"
                            v-model="form.image_alt"
                            placeholder="Deskripsi singkat gambar untuk aksesibilitas..."
                            class="h-9 text-xs"
                        />
                        <p v-if="err('image_alt')" class="text-xs text-red-500 font-medium">
                            {{ err("image_alt") }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <!-- Penempatan halaman publik diatur langsung dari tabel CMS Artikel -->

            <!-- Sosok Terkait -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                    <div>
                        <CardTitle class="text-base font-semibold">Sosok Terkait</CardTitle>
                        <CardDescription class="text-xs mt-1">
                            Tautkan figur dari master Direktori Sosok yang dibahas pada artikel ini. Begitu artikel berstatus Terbit, artikel otomatis muncul di profil tokoh dan kartu artikel menampilkan tautan Sosok Terkait.
                        </CardDescription>
                    </div>
                    <Button
                        v-if="!isMember"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="openCreateQuickSosok"
                        class="h-8 px-2.5 text-xs font-semibold shrink-0 inline-flex items-center gap-1 border-red-500/40 text-red-600 hover:bg-red-500/10"
                    >
                        <IconComponent name="Plus" :size="13" />
                        <span>Tambah Sosok Baru</span>
                    </Button>
                </CardHeader>
                <CardContent class="space-y-2">
                    <TokohMultiSelect
                        ref="tokohSelectRef"
                        v-model="form.related_tokoh_ids"
                        placeholder="Cari nama atau jabatan tokoh dari master Sosok..."
                        @edit-tokoh="onEditQuickSosok"
                        @delete-tokoh="onDeleteQuickSosok"
                    />
                    <p v-if="err('related_tokoh_ids')" class="text-xs text-red-500 font-medium">
                        {{ err("related_tokoh_ids") }}
                    </p>
                </CardContent>
            </Card>

            <!-- Blok Fakta Kunci -->
            <RepeatableRows
                v-model="form.fact_blocks"
                :fields="factBlockFields"
                legend="Blok Fakta Kunci (Key Fact Blocks)"
                description="Fakta atau temuan penting yang disorot dengan rujukan sumber primer."
                add-label="Tambah Fakta Kunci"
                :max="10"
            />

            <!-- Isi Artikel -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base font-semibold">
                        Konten Lengkap Artikel
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Gunakan editor rich-text untuk menyusun naskah analisis.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <RichTextEditor
                        v-model="form.body"
                        placeholder="Tulis naskah lengkap artikel di sini..."
                    />
                    <p v-if="err('body')" class="text-xs text-red-500 font-medium mt-1">
                        {{ err("body") }}
                    </p>
                </CardContent>
            </Card>

            <!-- Baca Juga (Sisipan Artikel Rujukan via tombol toolbar editor atau otomatis paragraf 2 & 3) -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base font-semibold">Baca Juga (Sisipan Artikel Rujukan)</CardTitle>
                    <CardDescription class="text-xs">
                        Pilih artikel rujukan (maks. 1 artikel). Sistem otomatis menyisipkan blok Baca Juga setelah paragraf ke-2 pada halaman detail artikel publik.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-2">
                    <ArticleMultiSelect
                        :model-value="form.baca_juga_preview"
                        :max-selected="1"
                        :category="form.category"
                        placeholder="Cari judul artikel atau tags dalam kategori yang sama untuk disisipkan sebagai Baca Juga..."
                        @update:model-value="onBacaJugaChange"
                    />
                    <p v-if="err('baca_juga_article_ids')" class="text-xs text-red-500 font-medium">
                        {{ err("baca_juga_article_ids") }}
                    </p>
                </CardContent>
            </Card>

            <!-- Tags Artikel -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base font-semibold">Tags Artikel</CardTitle>
                    <CardDescription class="text-xs">
                        Ketik tag lalu tekan Tab, Enter, atau klik salah satu saran (seperti YouTube). Tag baru yang belum ada akan otomatis tersimpan di modul Tags setelah artikel disimpan.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-2">
                    <TagMultiSelect
                        v-model="form.tag_ids"
                        v-model:new-tags="form.new_tags"
                        :initial-tags="form.tags_preview"
                    />
                    <p v-if="err('tag_ids')" class="text-xs text-red-500 font-medium">
                        {{ err("tag_ids") }}
                    </p>
                </CardContent>
            </Card>

            <!-- Metadata SEO Artikel -->
            <Card class="border border-border/80 shadow-xs">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base font-semibold">Metadata SEO Artikel (Opsional)</CardTitle>
                    <CardDescription class="text-xs">
                        Sesuaikan judul dan deskripsi untuk hasil pencarian Google serta pratinjau media sosial (kata kunci SEO otomatis diambil dari Tags artikel). Kosongkan untuk memakai judul &amp; ringkasan default.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="meta_title" class="text-xs font-medium">Meta Title</Label>
                        <Input
                            id="meta_title"
                            v-model="form.meta_title"
                            placeholder="Contoh: Arah Kebijakan Energi Baru Terbarukan 2026 | Indonesia Strategy Forum"
                            class="h-9 text-xs"
                        />
                        <p class="text-[11px] text-muted-foreground">
                            Judul yang tampil di tab browser &amp; hasil pencarian Google (disarankan 50–60 karakter).
                        </p>
                        <p v-if="err('meta_title')" class="text-xs text-red-500 font-medium">
                            {{ err("meta_title") }}
                        </p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="meta_description" class="text-xs font-medium">Meta Description</Label>
                        <textarea
                            id="meta_description"
                            v-model="form.meta_description"
                            rows="2"
                            placeholder="Contoh: Analisis regulasi transisi energi nasional 2026, skema insentif fiskal, dan dampaknya terhadap industri serta investasi hijau."
                            class="w-full rounded-md border border-input bg-background p-3 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                        />
                        <p class="text-[11px] text-muted-foreground">
                            Ringkasan singkat di bawah judul pada hasil Google (disarankan 120–160 karakter).
                        </p>
                        <p v-if="err('meta_description')" class="text-xs text-red-500 font-medium">
                            {{ err("meta_description") }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </form>

        <QuickAddSosokModal
            v-if="!isMember"
            v-model:open="quickSosokOpen"
            :tokoh="editingQuickSosok"
            @created="onQuickSosokCreated"
            @updated="onQuickSosokUpdated"
        />
    </div>
</template>
