<script setup>
import { Head, router, usePage } from "@inertiajs/vue3";
import { ref, computed, watch } from "vue";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import { alertSuccess } from "@/Composables/useAlert";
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
    roles: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
});

const features = [
    { key: "banner", label: "Banner Sorotan", desc: "Kelola carousel banner sorotan di bagian atas beranda publik (judul, kicker, gambar, dan urutan)" },
    { key: "artikel", label: "Artikel", desc: "Hero beranda, artikel terkini, isu terpopuler, dan konten editorial analitis" },
    { key: "infografik", label: "Infografik", desc: "Grafik data visual, infografik terbaru, dan aset publikasi" },
    { key: "tokoh", label: "Tokoh", desc: "Profil tokoh pekan ini, skor sorotan, jejak legislasi, dan jejaring relasi" },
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
    { key: "kutipan_publik", label: "Kutipan Publik", desc: "Kumpulan kutipan tokoh dan warga netizen terkait isu strategis nasional, sumber, dan tautan profil" },
    { key: "surat_pembaca", label: "Moderasi Surat Pembaca", desc: "Kelola dan moderasi antrean surat pembaca publik (setujui, tolak, penyuntingan editorial)" },
    { key: "media_kit", label: "Kemitraan & Media Kit", desc: "Kelola permintaan kemitraan (RFP), pitch audiens, saluran, alur kerjasama, dan FAQ" },
];

const selectedRole = ref(props.roles[0] || null);
const resettingRole = ref(false);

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

function roleDisplayName(name) {
    if (!name) return "-";
    if (name === "admin") return "Admin";
    if (name === "member") return "Member";
    return name.charAt(0).toUpperCase() + name.slice(1);
}

function toggleRoleFeature(featureKey) {
    if (!selectedRole.value) return;

    router.post(
        `/cms/acl/roles/${selectedRole.value.id}/toggle`,
        { feature: featureKey },
        {
            preserveScroll: true,
            onSuccess: () => {
                const updated = props.roles.find((r) => r.id === selectedRole.value?.id);
                if (updated) selectedRole.value = updated;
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
const savingDefaults = ref(false);

const activeDefaultRole = computed(
    () => props.roles.find((r) => r.id === defaultRoleId.value) || props.roles[0] || null
);

function openDefaultAclModal(role = null) {
    const target = role || selectedRole.value || props.roles[0] || null;
    if (target) {
        defaultRoleId.value = target.id;
        draftDefaultFeatures.value = [...(target.default_features || [])];
    }
    showDefaultModal.value = true;
}

function switchDefaultModalRole(role) {
    defaultRoleId.value = role.id;
    draftDefaultFeatures.value = [...(role.default_features || [])];
}

function isDraftChecked(featureKey) {
    return draftDefaultFeatures.value.includes(featureKey);
}

function toggleDraftFeature(featureKey) {
    if (isDraftChecked(featureKey)) {
        draftDefaultFeatures.value = draftDefaultFeatures.value.filter((k) => k !== featureKey);
    } else {
        draftDefaultFeatures.value = [...draftDefaultFeatures.value, featureKey];
    }
}

function selectAllDraftFeatures() {
    draftDefaultFeatures.value = features.map((f) => f.key);
}

function clearAllDraftFeatures() {
    draftDefaultFeatures.value = [];
}

function saveDefaultAclRole() {
    if (!activeDefaultRole.value || savingDefaults.value) return;
    savingDefaults.value = true;

    router.put(
        `/cms/acl/roles/${activeDefaultRole.value.id}/defaults`,
        {
            features: draftDefaultFeatures.value,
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
                    Atur hak akses modul berdasarkan Role (Peran) serta konfigurasi Default ACL untuk akun pengguna baru.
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

        <div class="grid gap-6 md:grid-cols-5">
            <!-- Left Side: Roles list -->
            <div class="md:col-span-2 rounded-xl border border-border bg-card overflow-hidden h-fit">
                <div class="p-4 border-b border-border bg-muted/20 flex items-center justify-between">
                    <h2 class="font-semibold text-sm">Daftar Role (Peran)</h2>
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
                            {{ r.active_features ? r.active_features.length : 0 }} / {{ features.length }} Fitur
                        </Badge>
                    </div>

                    <div v-if="roles.length === 0" class="p-8 text-center text-muted-foreground text-sm">
                        Belum ada role non super-admin terdaftar.
                    </div>
                </div>
            </div>

            <!-- Right Side: Role features checklist -->
            <div class="md:col-span-3 rounded-xl border border-border bg-card flex flex-col">
                <div v-if="selectedRole" class="flex-1 flex flex-col">
                    <div class="p-4 border-b border-border bg-muted/20 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-sm">
                                Konfigurasi Fitur Role:
                                <span class="text-red-600 dark:text-red-400">{{ roleDisplayName(selectedRole.name) }}</span>
                            </h2>
                            <p class="text-xs text-muted-foreground mt-0.5">
                                Default ACL tersimpan: {{ selectedRole.default_features?.length ?? 0 }} dari {{ features.length }} fitur.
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

                    <div class="p-6 space-y-4 max-h-[65vh] overflow-y-auto divide-y divide-border/60">
                        <div
                            v-for="(feat, idx) in features"
                            :key="feat.key"
                            :class="['flex items-start justify-between gap-4 py-3.5', idx === 0 ? '' : 'pt-4']"
                        >
                            <div class="space-y-1 pr-4">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-sm text-foreground">{{ feat.label }}</span>
                                    <Badge
                                        :class="[
                                            'text-[9px] px-1 py-0.5 rounded',
                                            hasRoleFeature(selectedRole, feat.key)
                                                ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                                                : 'bg-muted text-muted-foreground',
                                        ]"
                                    >
                                        {{ hasRoleFeature(selectedRole, feat.key) ? 'Aktif' : 'Non-aktif' }}
                                    </Badge>
                                </div>
                                <p class="text-xs text-muted-foreground leading-relaxed">{{ feat.desc }}</p>
                            </div>

                            <!-- Toggle button -->
                            <button
                                type="button"
                                @click="toggleRoleFeature(feat.key)"
                                :class="[
                                    'relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none shrink-0',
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
                    Tentukan modul bawaan yang otomatis diwarisi oleh setiap pengguna baru saat mendaftar atau dibuat dengan role tertentu.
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
                <label
                    v-for="feat in features"
                    :key="feat.key"
                    class="flex items-start justify-between gap-4 py-3 cursor-pointer hover:bg-muted/30 px-2 rounded transition-colors"
                >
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
