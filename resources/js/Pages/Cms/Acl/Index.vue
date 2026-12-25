<script setup>
import { Head, router, usePage } from "@inertiajs/vue3";
import { ref, computed, watch } from "vue";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import { alertSuccess, alertError } from "@/Composables/useAlert";
import {
    Badge,
    Button,
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from "@/Components/UI";

defineOptions({ layout: CmsLayout });

const page = usePage();

const props = defineProps({
    landingContents: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
});

const actorRoles = computed(() => page.props?.auth?.user?.roles || []);
const isSuperAdminActor = computed(() => actorRoles.value.includes("super-admin"));

const crudActionMeta = [
    { key: "create", label: "Create", title: "Izinkan menambah data baru" },
    { key: "edit", label: "Edit", title: "Izinkan mengubah data & status" },
    { key: "delete", label: "Delete", title: "Izinkan menghapus data" },
];

const features = [
    { key: "banner", label: "Hero Banner", desc: "Kelola carousel hero banner di bagian atas beranda publik (judul, kicker, gambar desktop/mobile, dan urutan)" },
    { key: "artikel", label: "Artikel", desc: "Hero beranda, artikel terkini, isu terpopuler, dan konten editorial analitis" },
    { key: "infografik", label: "Infografik", desc: "Grafik data visual, infografik terbaru, dan aset publikasi" },
    { key: "tokoh", label: "Tokoh", desc: "Profil tokoh pekan ini, skor sorotan, jejak legislasi, dan jejaring relasi" },
    { key: "kategori_sosok", label: "Kategori Sosok", desc: "Kelola taksonomi kategori tokoh (Eksekutif & Birokrat, Legislatif & Politisi, dll.) dan aturan tagging halaman Sosok" },
    { key: "isu_sosok", label: "Isu & Sektor Terkait (Sosok)", desc: "Kelola master data Isu & Sektor Terkait yang ditautkan ke Direktori Sosok dan Infografik (maks. 3 pilihan)" },
    { key: "kebijakan_sosok", label: "Kebijakan & Regulasi (Analisis ISF)", desc: "Kelola master daftar Kebijakan & Regulasi pada Tab Analisis ISF di Direktori Sosok" },
    { key: "data_grafik", label: "Data Grafik", desc: "Polling, survei, data visual beranda, dan grafik visual isu" },
    { key: "alert", label: "Alert Peringatan Dini", desc: "Feed peringatan dini regulasi, tingkat urgensi, dan status kepatuhan B2B" },
    { key: "email_briefing", label: "Email Briefing", desc: "Briefing eksklusif anggota, ringkasan eksekutif, dan pratinjau newsletter" },
    { key: "pengaturan_halaman", label: "Pengaturan Halaman", desc: "Footer, Media Sorotan, Hot News, Kelola Iklan, dan pengaturan beranda" },
    { key: "kategori", label: "Kategori & Sub-Kategori", desc: "Kelola struktur kategori dan sub-kategori konten (Politik, Hukum, Kebijakan, Pemilu, Parlemen, dll.)" },
    { key: "kursi_parlemen", label: "Peta Kursi Parlemen", desc: "Kelola data komposisi kursi parlemen DPR/DPD/MPR per partai, warna, dan status publikasi" },
    { key: "glosarium_hukum", label: "Glosarium Hukum", desc: "Kamus istilah hukum interaktif, definisi, dasar hukum, istilah terkait, dan status" },
    { key: "timeline_kasus", label: "Timeline Kasus", desc: "Kelola alur waktu kasus hukum besar/tipikor, kronologi peristiwa, tahap, dan sumber" },
    { key: "policy_brief", label: "Policy Brief", desc: "Ringkasan eksekutif riset kebijakan, rekomendasi kunci, dokumen PDF, dan status" },
    { key: "monitoring_kebijakan", label: "Monitoring Kebijakan", desc: "Pelacakan program pemerintah, komparasi Janji vs Realisasi, progres %, dan status evaluasi" },
    { key: "reader_poll", label: "Reader Poll (Jajak Pendapat)", desc: "Kelola pertanyaan jajak pendapat publik, opsi dinamis, periode aktif, dan pantau rekapitulasi suara" },
    { key: "survei", label: "Survei Opini Publik", desc: "Kelola survei opini publik lembaga riset/ISF, metodologi, segmen grafik interaktif, dan PDF laporan" },
    { key: "tags", label: "Tags Artikel", desc: "Kelola master tags untuk pengelompokan artikel, halaman detail artikel, dan pencarian terpadu" },
    { key: "kutipan_publik", label: "Kutipan Publik", desc: "Kumpulan kutipan tokoh dan warga netizen terkait isu strategis nasional, sumber, dan tautan profil" },
    { key: "surat_pembaca", label: "Moderasi Surat Pembaca", desc: "Kelola dan moderasi antrean surat pembaca publik (setujui, tolak, penyuntingan editorial)" },
    { key: "qris", label: "Upload Image QRIS", desc: "Kelola gambar QRIS rasio 1:1, judul, deskripsi, dan status di CMS" },
    { key: "simpan_suka", label: "Save & Like Member", desc: "Pantau dan kelola daftar konten Sosok, Artikel, dan Survei yang disimpan atau disukai oleh member" },
];

const selectedRole = ref(props.roles[0] || null);
const resettingRole = ref(false);
const togglingBusy = ref(false);
const togglingLandingKey = ref("");
const landingSectionOpen = ref(false);
const openLandingGroups = ref({});

function isLandingGroupOpen(groupName) {
    return Boolean(openLandingGroups.value[groupName]);
}

function toggleLandingGroup(groupName) {
    openLandingGroups.value = {
        ...openLandingGroups.value,
        [groupName]: !openLandingGroups.value[groupName],
    };
}

const visibleLandingCount = computed(
    () => (props.landingContents || []).filter((item) => item?.visible !== false).length
);

const groupedLandingContents = computed(() => {
    const groups = [];
    const byName = new Map();
    for (const item of props.landingContents || []) {
        const groupName = item.group || "Lainnya";
        if (!byName.has(groupName)) {
            const entry = {
                name: groupName,
                route: item.group_route || "",
                items: [],
            };
            byName.set(groupName, entry);
            groups.push(entry);
        }
        byName.get(groupName).items.push(item);
    }
    return groups;
});

function toggleLandingContent(contentKey) {
    if (!contentKey || togglingLandingKey.value) return;
    togglingLandingKey.value = contentKey;

    router.post(
        "/cms/acl/landing-content/toggle",
        { key: contentKey },
        {
            preserveScroll: true,
            onSuccess: () => {
                const msg = page.props?.flash?.success;
                if (msg) alertSuccess(msg);
            },
            onError: () => {
                alertError("Gagal mengubah visibilitas konten landing page.");
            },
            onFinish: () => {
                togglingLandingKey.value = "";
            },
        }
    );
}

watch(
    () => props.roles,
    (nextRoles) => {
        if (!nextRoles.length) {
            selectedRole.value = null;
            return;
        }
        if (selectedRole.value) {
            const updated = nextRoles.find((r) => r.id === selectedRole.value.id);
            if (updated) {
                selectedRole.value = updated;
                return;
            }
        }
        selectedRole.value = nextRoles[0];
    },
    { deep: true }
);

function selectRole(role) {
    selectedRole.value = role;
}

function hasRoleFeature(role, featureKey) {
    return Array.isArray(role?.active_features) && role.active_features.includes(featureKey);
}

function hasRoleCrudAction(role, featureKey, actionKey) {
    if (!hasRoleFeature(role, featureKey)) return false;
    const map = role?.active_crud_permissions?.[featureKey];
    if (!map) return true;
    return map[actionKey] !== false;
}

function countEnabledActions(role, featureKey) {
    return crudActionMeta.filter((a) => hasRoleCrudAction(role, featureKey, a.key)).length;
}

function roleDisplayName(name) {
    if (!name) return "-";
    if (name === "admin") return "Admin";
    if (name === "member") return "Member";
    return name.charAt(0).toUpperCase() + name.slice(1);
}

function toggleRoleFeature(featureKey) {
    if (!selectedRole.value || togglingBusy.value) return;
    togglingBusy.value = true;

    router.post(
        `/cms/acl/roles/${selectedRole.value.id}/toggle`,
        { feature: featureKey },
        {
            preserveScroll: true,
            onSuccess: () => {
                const updated = props.roles.find((r) => r.id === selectedRole.value?.id);
                if (updated) selectedRole.value = updated;
                const msg = page.props?.flash?.success;
                if (msg) alertSuccess(msg);
            },
            onError: () => {
                alertError("Gagal mengubah hak akses modul.");
            },
            onFinish: () => {
                togglingBusy.value = false;
            },
        }
    );
}

function toggleRoleFeatureAction(featureKey, actionKey) {
    if (!selectedRole.value || togglingBusy.value) return;
    if (!hasRoleFeature(selectedRole.value, featureKey)) return;
    togglingBusy.value = true;

    router.post(
        `/cms/acl/roles/${selectedRole.value.id}/toggle-action`,
        { feature: featureKey, action: actionKey },
        {
            preserveScroll: true,
            onSuccess: () => {
                const updated = props.roles.find((r) => r.id === selectedRole.value?.id);
                if (updated) selectedRole.value = updated;
            },
            onError: () => {
                alertError("Gagal mengubah izin CRUD modul.");
            },
            onFinish: () => {
                togglingBusy.value = false;
            },
        }
    );
}

function resetRoleToDefault() {
    if (!selectedRole.value || resettingRole.value) return;
    resettingRole.value = true;

    router.post(
        `/cms/acl/roles/${selectedRole.value.id}/reset`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                const updated = props.roles.find((r) => r.id === selectedRole.value?.id);
                if (updated) selectedRole.value = updated;
                const msg = page.props?.flash?.success;
                if (msg) alertSuccess(msg);
            },
            onFinish: () => {
                resettingRole.value = false;
            },
        }
    );
}

// --- Modal / Sub-Menu: Set Default ACL Role ---
const initialQuery = typeof window !== "undefined" ? new URLSearchParams(window.location.search) : null;
const showDefaultModal = ref(initialQuery?.get("mode") === "default-role");
const defaultRoleId = ref(props.roles[0]?.id || null);
const draftDefaultFeatures = ref([...(props.roles[0]?.default_features || [])]);
const draftDefaultCrud = ref(JSON.parse(JSON.stringify(props.roles[0]?.default_crud_permissions || {})));
const savingDefaults = ref(false);

const activeDefaultRole = computed(
    () => props.roles.find((r) => r.id === defaultRoleId.value) || props.roles[0] || null
);

function syncDraftFromRole(role) {
    if (!role) return;
    defaultRoleId.value = role.id;
    draftDefaultFeatures.value = [...(role.default_features || [])];
    draftDefaultCrud.value = JSON.parse(JSON.stringify(role.default_crud_permissions || {}));
}

function openDefaultAclModal(role = null) {
    const target = role || selectedRole.value || props.roles[0] || null;
    syncDraftFromRole(target);
    showDefaultModal.value = true;
}

function switchDefaultModalRole(role) {
    syncDraftFromRole(role);
}

function isDraftChecked(featureKey) {
    return draftDefaultFeatures.value.includes(featureKey);
}

function hasDraftCrudAction(featureKey, actionKey) {
    if (!isDraftChecked(featureKey)) return false;
    const map = draftDefaultCrud.value?.[featureKey];
    if (!map) return true;
    return map[actionKey] !== false;
}

function toggleDraftFeature(featureKey) {
    if (isDraftChecked(featureKey)) {
        draftDefaultFeatures.value = draftDefaultFeatures.value.filter((k) => k !== featureKey);
    } else {
        draftDefaultFeatures.value = [...draftDefaultFeatures.value, featureKey];
        if (!draftDefaultCrud.value[featureKey]) {
            draftDefaultCrud.value[featureKey] = { create: true, edit: true, delete: true };
        }
    }
}

function toggleDraftCrudAction(featureKey, actionKey) {
    if (!isDraftChecked(featureKey)) return;
    const prev = draftDefaultCrud.value[featureKey] || { create: true, edit: true, delete: true };
    draftDefaultCrud.value = {
        ...draftDefaultCrud.value,
        [featureKey]: {
            ...prev,
            [actionKey]: prev[actionKey] === false,
        },
    };
}

function selectAllDraftFeatures() {
    draftDefaultFeatures.value = features.map((f) => f.key);
    const nextCrud = {};
    features.forEach((f) => {
        nextCrud[f.key] = { create: true, edit: true, delete: true };
    });
    draftDefaultCrud.value = nextCrud;
}

function clearAllDraftFeatures() {
    draftDefaultFeatures.value = [];
    draftDefaultCrud.value = {};
}

function saveDefaultAclRole() {
    if (!activeDefaultRole.value || savingDefaults.value) return;
    savingDefaults.value = true;

    router.put(
        `/cms/acl/roles/${activeDefaultRole.value.id}/defaults`,
        {
            features: draftDefaultFeatures.value,
            crud_permissions: draftDefaultCrud.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showDefaultModal.value = false;
                const msg = page.props?.flash?.success;
                if (msg) alertSuccess(msg);
            },
            onFinish: () => {
                savingDefaults.value = false;
            },
        }
    );
}
</script>

<template>
    <Head title="ACL - Hak Akses Role & Default ACL" />

    <div class="p-4 sm:p-6 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-border">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight flex items-center gap-2">
                    <IconComponent name="Lock" :size="22" class="text-red-500 shrink-0" />
                    <span>ACL (Access Control List)</span>
                </h1>
                <p class="text-muted-foreground text-xs mt-0.5">
                    Atur hak akses modul serta izin Create, Edit, Delete per peran.
                    <span class="font-medium text-foreground">
                        {{ isSuperAdminActor ? "Super Admin mengelola ACL Admin & Member." : "Admin mengelola ACL Member." }}
                    </span>
                </p>
            </div>

            <Button
                type="button"
                class="bg-red-600 hover:bg-red-700 text-white dark:bg-red-600 dark:hover:bg-red-700 text-xs font-semibold h-8 px-2.5 sm:h-9 sm:px-4 shadow-sm inline-flex items-center gap-2 shrink-0 w-fit"
                :disabled="roles.length === 0"
                @click="openDefaultAclModal()"
            >
                <IconComponent name="Shield" :size="15" />
                <span>Set Default ACL Role</span>
            </Button>
        </div>

        <!-- Daftar Content Landing Page (Accordion Show / Hide konten di Beranda / Landing Page publik) -->
        <div
            data-testid="acl-landing-content-card"
            class="rounded-xl border border-border bg-card overflow-hidden"
        >
            <button
                type="button"
                @click="landingSectionOpen = !landingSectionOpen"
                data-testid="acl-landing-content-accordion-trigger"
                :aria-expanded="landingSectionOpen"
                :class="[
                    'w-full p-4 bg-muted/20 hover:bg-muted/30 transition-colors flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-left cursor-pointer',
                    landingSectionOpen ? 'border-b border-border' : '',
                ]"
            >
                <div class="min-w-0">
                    <h2 class="font-semibold text-sm text-foreground">Daftar Content Landing Page</h2>
                    <p class="text-xs text-muted-foreground mt-0.5">
                        Atur tampil atau sembunyi (show / hide) setiap blok konten di halaman Landing Page (Beranda) publik.
                    </p>
                </div>
                <div class="flex items-center gap-2.5 shrink-0 w-fit">
                    <Badge class="bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300 text-[10px]">
                        {{ visibleLandingCount }} / {{ landingContents.length }} Tampil
                    </Badge>
                    <IconComponent
                        name="ChevronDown"
                        :size="16"
                        :class="[
                            'text-muted-foreground transition-transform duration-200',
                            landingSectionOpen ? 'rotate-180' : '',
                        ]"
                    />
                </div>
            </button>

            <div
                v-show="landingSectionOpen"
                data-testid="acl-landing-content-accordion-body"
                class="p-3 sm:p-4 space-y-2.5 bg-muted/10"
            >
                <div
                    v-for="group in groupedLandingContents"
                    :key="group.name"
                    class="rounded-lg border border-border bg-card overflow-hidden"
                >
                    <button
                        type="button"
                        @click="toggleLandingGroup(group.name)"
                        :data-testid="`acl-landing-group-trigger-${group.name}`"
                        :aria-expanded="isLandingGroupOpen(group.name)"
                        :class="[
                            'w-full px-4 py-3 bg-muted/25 hover:bg-muted/40 transition-colors flex items-center justify-between gap-3 text-left cursor-pointer',
                            isLandingGroupOpen(group.name) ? 'border-b border-border/70' : '',
                        ]"
                    >
                        <div class="flex items-center gap-2 min-w-0 flex-wrap">
                            <span class="text-xs font-bold uppercase tracking-wider text-foreground truncate">
                                {{ group.name }}
                            </span>
                            <span
                                v-if="group.route"
                                class="text-[10px] font-mono text-muted-foreground bg-muted/70 px-1.5 py-0.5 rounded"
                            >
                                {{ group.route }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <Badge class="bg-muted text-muted-foreground text-[10px] px-2 py-0">
                                {{ group.items.filter((i) => i.visible !== false).length }} / {{ group.items.length }} Tampil
                            </Badge>
                            <IconComponent
                                name="ChevronDown"
                                :size="15"
                                :class="[
                                    'text-muted-foreground transition-transform duration-200',
                                    isLandingGroupOpen(group.name) ? 'rotate-180' : '',
                                ]"
                            />
                        </div>
                    </button>

                    <div
                        v-show="isLandingGroupOpen(group.name)"
                        :data-testid="`acl-landing-group-body-${group.name}`"
                        class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 divide-y md:divide-y-0 md:gap-px md:bg-border/60"
                    >
                        <div
                            v-for="item in group.items"
                            :key="item.key"
                            class="p-4 bg-card flex items-start justify-between gap-3"
                        >
                            <div class="min-w-0 space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-semibold text-sm text-foreground">{{ item.label }}</span>
                                    <Badge
                                        :class="[
                                            'text-[10px] px-1.5 py-0 rounded',
                                            item.visible
                                                ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                                                : 'bg-muted text-muted-foreground',
                                        ]"
                                    >
                                        {{ item.visible ? 'Tampil' : 'Disembunyikan' }}
                                    </Badge>
                                </div>
                                <p v-if="item.route" class="text-[10px] font-mono text-muted-foreground">
                                    {{ item.route }}
                                </p>
                                <p class="text-xs text-muted-foreground leading-relaxed">
                                    {{ item.desc }}
                                </p>
                            </div>

                            <button
                                type="button"
                                :disabled="Boolean(togglingLandingKey)"
                                @click="toggleLandingContent(item.key)"
                                :data-testid="`landing-content-switch-${item.key}`"
                                :class="[
                                    'relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none shrink-0 cursor-pointer disabled:opacity-60',
                                    item.visible
                                        ? 'bg-red-600 dark:bg-red-500'
                                        : 'bg-gray-300 dark:bg-gray-700',
                                ]"
                                role="switch"
                                :aria-checked="item.visible"
                                :aria-label="`Tampilkan konten ${item.label} di landing page`"
                            >
                                <span
                                    :class="[
                                        'inline-block h-4 w-4 transform rounded-full bg-white transition-transform shadow-sm',
                                        item.visible ? 'translate-x-6' : 'translate-x-1',
                                    ]"
                                />
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid gap-6 md:grid-cols-5">
            <!-- Left Side: Editable Roles list (below actor role) -->
            <div class="md:col-span-2 rounded-xl border border-border bg-card overflow-hidden h-fit">
                <div class="p-4 border-b border-border bg-muted/20 flex items-center justify-between">
                    <h2 class="font-semibold text-sm">Daftar Role yang Dapat Dikelola</h2>
                    <span class="text-[11px] text-muted-foreground">{{ roles.length }} Role</span>
                </div>
                <div class="divide-y divide-border max-h-[60vh] overflow-y-auto">
                    <div
                        v-for="r in roles"
                        :key="r.id"
                        @click="selectRole(r)"
                        :class="[
                            'p-4 cursor-pointer transition-colors flex items-center justify-between gap-3',
                            selectedRole && selectedRole.id === r.id
                                ? 'bg-red-500/10 dark:bg-red-950/30 border-l-4 border-red-600 dark:border-red-500'
                                : 'hover:bg-muted/40 border-l-4 border-transparent',
                        ]"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="font-semibold text-sm text-foreground">{{ roleDisplayName(r.name) }}</p>
                                <Badge
                                    v-if="r.is_custom_default"
                                    class="bg-muted text-muted-foreground text-[10px] px-1.5 py-0"
                                >
                                    Default Kustom
                                </Badge>
                            </div>
                            <p class="text-xs text-muted-foreground mt-0.5">
                                {{ r.users_count ?? 0 }} Pengguna terdaftar
                            </p>
                        </div>
                        <Badge class="bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300 text-[10px] shrink-0">
                            {{ r.active_features ? r.active_features.length : 0 }} / {{ features.length }} Modul
                        </Badge>
                    </div>

                    <div v-if="roles.length === 0" class="p-8 text-center text-muted-foreground text-sm">
                        Tidak ada role di bawah peran Anda yang dapat dikonfigurasi.
                    </div>
                </div>
            </div>

            <!-- Right Side: Role features checklist + Granular CRUD switches -->
            <div class="md:col-span-3 rounded-xl border border-border bg-card flex flex-col">
                <div v-if="selectedRole" class="flex-1 flex flex-col">
                    <div class="p-4 border-b border-border bg-muted/20 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-sm">
                                Konfigurasi Fitur Role:
                                <span class="text-red-600 dark:text-red-400">{{ roleDisplayName(selectedRole.name) }}</span>
                            </h2>
                            <p class="text-xs text-muted-foreground mt-0.5">
                                Aktifkan modul di kanan, lalu klik tombol Create / Edit / Delete untuk mengatur izin aksi.
                            </p>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="text-xs inline-flex items-center gap-1.5 shrink-0"
                            :disabled="resettingRole || !selectedRole.is_modified_from_default"
                            @click="resetRoleToDefault"
                        >
                            <IconComponent name="Refresh" :size="13" :class="{ 'animate-spin': resettingRole }" />
                            <span>{{ resettingRole ? "Mereset..." : `Reset Default ${roleDisplayName(selectedRole.name)}` }}</span>
                        </Button>
                    </div>

                    <div class="p-4 sm:p-6 space-y-1 max-h-[65vh] overflow-y-auto divide-y divide-border/60">
                        <div
                            v-for="(feat, idx) in features"
                            :key="feat.key"
                            :class="['py-3.5 space-y-2.5', idx === 0 ? 'pt-0' : '']"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-1 pr-2 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-semibold text-sm text-foreground">{{ feat.label }}</span>
                                        <Badge
                                            :class="[
                                                'text-[10px] px-1.5 py-0 rounded',
                                                hasRoleFeature(selectedRole, feat.key)
                                                    ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                                                    : 'bg-muted text-muted-foreground',
                                            ]"
                                        >
                                            {{ hasRoleFeature(selectedRole, feat.key) ? `Aktif (${countEnabledActions(selectedRole, feat.key)}/3 CRUD)` : 'Non-aktif' }}
                                        </Badge>
                                    </div>
                                    <p class="text-xs text-muted-foreground leading-relaxed">{{ feat.desc }}</p>
                                </div>

                                <!-- Toggle button -->
                                <button
                                    type="button"
                                    :disabled="togglingBusy"
                                    @click="toggleRoleFeature(feat.key)"
                                    :class="[
                                        'relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none shrink-0 cursor-pointer disabled:opacity-60',
                                        hasRoleFeature(selectedRole, feat.key)
                                            ? 'bg-red-600 dark:bg-red-500'
                                            : 'bg-gray-300 dark:bg-gray-700',
                                    ]"
                                    role="switch"
                                    :aria-checked="hasRoleFeature(selectedRole, feat.key)"
                                    :aria-label="`Toggle ${feat.label} untuk role ${selectedRole.name}`"
                                >
                                    <span
                                        :class="[
                                            'inline-block h-4 w-4 transform rounded-full bg-white transition-transform shadow-sm',
                                            hasRoleFeature(selectedRole, feat.key)
                                                ? 'translate-x-6'
                                                : 'translate-x-1',
                                        ]"
                                    />
                                </button>
                            </div>

                            <!-- Opsi CRUD (muncul saat toggle modul aktif) -->
                            <div
                                v-if="hasRoleFeature(selectedRole, feat.key)"
                                class="flex flex-wrap items-center gap-2 pt-0.5"
                                :data-testid="`crud-controls-${feat.key}`"
                            >
                                <span class="text-[11px] font-medium text-muted-foreground mr-1">Izin Aksi:</span>
                                <button
                                    v-for="act in crudActionMeta"
                                    :key="act.key"
                                    type="button"
                                    :disabled="togglingBusy"
                                    :title="act.title"
                                    :aria-pressed="hasRoleCrudAction(selectedRole, feat.key, act.key)"
                                    :data-testid="`crud-${feat.key}-${act.key}`"
                                    @click="toggleRoleFeatureAction(feat.key, act.key)"
                                    :class="[
                                        'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-[11px] font-semibold transition-all cursor-pointer disabled:opacity-60',
                                        hasRoleCrudAction(selectedRole, feat.key, act.key)
                                            ? 'border-emerald-500/50 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/20'
                                            : 'border-border bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                                    ]"
                                >
                                    <IconComponent
                                        :name="hasRoleCrudAction(selectedRole, feat.key, act.key) ? 'Check' : 'X'"
                                        :size="12"
                                    />
                                    <span>{{ act.label }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else class="flex-1 flex flex-col items-center justify-center p-12 text-muted-foreground text-center">
                    <IconComponent name="Shield" class="h-12 w-12 text-muted-foreground/50 mb-3" />
                    <p class="text-sm">Pilih role di sebelah kiri untuk mengonfigurasi hak akses fitur.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Set Default ACL Role -->
    <Dialog v-model:open="showDefaultModal">
        <DialogContent class="max-w-2xl max-h-[88vh] flex flex-col overflow-hidden">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <IconComponent name="Shield" :size="18" class="text-red-600" />
                    <span>Set Default ACL Role</span>
                </DialogTitle>
                <DialogDescription>
                    Tentukan modul bawaan beserta izin Create, Edit, dan Delete yang otomatis diwarisi oleh setiap pengguna baru dengan role tertentu.
                </DialogDescription>
            </DialogHeader>

            <!-- Role Tabs -->
            <div class="flex flex-wrap items-center gap-2 border-b border-border pb-3">
                <Button
                    v-for="r in roles"
                    :key="r.id"
                    type="button"
                    size="sm"
                    :variant="activeDefaultRole?.id === r.id ? 'default' : 'outline'"
                    :class="
                        activeDefaultRole?.id === r.id
                            ? 'bg-red-600 hover:bg-red-700 text-white text-xs'
                            : 'text-xs'
                    "
                    @click="switchDefaultModalRole(r)"
                >
                    {{ roleDisplayName(r.name) }}
                    <span class="ml-1.5 opacity-80">({{ r.default_features?.length ?? 0 }})</span>
                </Button>

                <div class="ml-auto flex items-center gap-2">
                    <Button type="button" variant="ghost" size="sm" class="text-xs h-7 px-2" @click="selectAllDraftFeatures">
                        Pilih Semua
                    </Button>
                    <Button type="button" variant="ghost" size="sm" class="text-xs h-7 px-2 text-muted-foreground" @click="clearAllDraftFeatures">
                        Kosongkan
                    </Button>
                </div>
            </div>

            <!-- Checklist -->
            <div class="flex-1 overflow-y-auto divide-y divide-border/60 pr-1 max-h-[45vh]">
                <div
                    v-for="feat in features"
                    :key="feat.key"
                    class="py-3 px-2 rounded hover:bg-muted/30 transition-colors space-y-2"
                >
                    <label class="flex items-start justify-between gap-4 cursor-pointer">
                        <div class="space-y-0.5">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium text-foreground">{{ feat.label }}</span>
                                <Badge
                                    :class="[
                                        'text-[9px] px-1 py-0 rounded',
                                        isDraftChecked(feat.key)
                                            ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                                            : 'bg-muted text-muted-foreground',
                                    ]"
                                >
                                    {{ isDraftChecked(feat.key) ? 'Aktif' : 'Non-aktif' }}
                                </Badge>
                            </div>
                            <p class="text-xs text-muted-foreground">{{ feat.desc }}</p>
                        </div>

                        <input
                            type="checkbox"
                            :checked="isDraftChecked(feat.key)"
                            class="mt-1 h-4 w-4 rounded border-border accent-red-600 cursor-pointer shrink-0"
                            @change="toggleDraftFeature(feat.key)"
                        />
                    </label>

                    <div v-if="isDraftChecked(feat.key)" class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] text-muted-foreground mr-1">CRUD:</span>
                        <button
                            v-for="act in crudActionMeta"
                            :key="act.key"
                            type="button"
                            @click="toggleDraftCrudAction(feat.key, act.key)"
                            :class="[
                                'inline-flex items-center gap-1 rounded border px-2 py-0.5 text-[11px] font-semibold transition cursor-pointer',
                                hasDraftCrudAction(feat.key, act.key)
                                    ? 'border-emerald-500/50 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                    : 'border-border bg-muted/40 text-muted-foreground',
                            ]"
                        >
                            <IconComponent :name="hasDraftCrudAction(feat.key, act.key) ? 'Check' : 'X'" :size="11" />
                            <span>{{ act.label }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="pt-3 border-t border-border">
                <DialogFooter class="gap-2">
                    <Button type="button" variant="outline" @click="showDefaultModal = false">
                        Batal
                    </Button>
                    <Button
                        type="button"
                        class="bg-red-600 hover:bg-red-700 text-white"
                        :disabled="savingDefaults || !activeDefaultRole"
                        @click="saveDefaultAclRole"
                    >
                        {{ savingDefaults ? "Menyimpan..." : "Simpan Default ACL Role" }}
                    </Button>
                </DialogFooter>
            </div>
        </DialogContent>
    </Dialog>
</template>
