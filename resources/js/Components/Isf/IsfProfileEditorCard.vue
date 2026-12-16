<script setup>
/**
 * IsfProfileEditorCard — Tab Profile di Portal Anggota (/anggota?tab=profil)
 * untuk seluruh role (Super Admin, Admin, Member).
 * Default menampilkan detail profil (Show Profile) + tombol "Edit Profile"
 * untuk beralih ke form edit beserta upload foto profil user.
 */
import { ref, onMounted } from "vue";
import { IconEdit, IconX } from "@tabler/icons-vue";
import http from "@/api/http";
import { useIsfSession } from "@/Composables/useIsfSession";
import { alertSuccess, alertError } from "@/Composables/useAlert";
import ImageUploadTab from "@/Components/Cms/ImageUploadTab.vue";
import {
    blockNonNumericKeydown,
    handleNumericInput,
} from "@/Utils/phoneValidation";

const props = defineProps({
    sectionPad: {
        type: String,
        default: "px-3 lg:px-4 xl:px-[30px]",
    },
    showAccountSummary: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(["updated"]);

const { session, isLoggedIn, updateProfileSession } = useIsfSession();

const loading = ref(true);
const saving = ref(false);
const isEditing = ref(false);
const avatarLoadError = ref(false);

const profile = ref({
    name: "",
    first_name: "",
    last_name: "",
    email: "",
    email_verified: false,
    whatsapp: "",
    whatsappDisplay: "",
    whatsappVerified: false,
    avatar_url: "",
    initials: "",
    roles: [],
    role_label: "Anggota",
    created_at: "",
});

const form = ref({
    first_name: "",
    last_name: "",
    whatsapp: "",
    avatar_url: "",
});

function syncFormFromProfile() {
    form.value = {
        first_name: profile.value.first_name || "",
        last_name: profile.value.last_name || "",
        whatsapp: profile.value.whatsapp || "",
        avatar_url: profile.value.avatar_url || "",
    };
    avatarLoadError.value = false;
}

async function fetchProfile() {
    if (!isLoggedIn.value) {
        loading.value = false;
        return;
    }

    loading.value = true;
    try {
        const res = await http.get("/isf/profile");
        if (res.data?.data) {
            profile.value = res.data.data;
            syncFormFromProfile();
        }
    } catch {
        profile.value.name = session.value.name || "Pengguna ISF";
        profile.value.avatar_url = session.value.avatar_url || "";
        profile.value.whatsapp = session.value.whatsapp || "";
        profile.value.whatsappDisplay = session.value.whatsappDisplay || "";
        profile.value.whatsappVerified = session.value.whatsappVerified || false;
        syncFormFromProfile();
    } finally {
        loading.value = false;
    }
}

function startEditing() {
    syncFormFromProfile();
    isEditing.value = true;
}

function cancelEditing() {
    syncFormFromProfile();
    isEditing.value = false;
}

async function handleSave() {
    if (!isLoggedIn.value) return;

    saving.value = true;
    try {
        const res = await http.put("/isf/profile", {
            first_name: form.value.first_name,
            last_name: form.value.last_name,
            whatsapp: form.value.whatsapp,
            avatar_url: form.value.avatar_url || "",
        });
        alertSuccess("Profil akun Anda berhasil diperbarui.");

        if (res.data?.data) {
            profile.value = { ...profile.value, ...res.data.data };
            syncFormFromProfile();
            updateProfileSession?.({
                name: res.data.data.name,
                avatar_url: res.data.data.avatar_url || "",
                whatsapp: res.data.data.whatsapp,
                whatsappDisplay: res.data.data.whatsappDisplay,
                whatsappVerified: res.data.data.whatsappVerified,
            });
            emit("updated", res.data.data);
        }
        isEditing.value = false;
    } catch (err) {
        alertError(
            err.response?.data?.message ||
                "Gagal menyimpan perubahan profil.",
        );
    } finally {
        saving.value = false;
    }
}

onMounted(fetchProfile);
</script>

<template>
    <div v-if="loading" class="animate-pulse space-y-4 py-4">
        <div class="h-28 bg-neutral-100 border border-neutral-200" />
        <div class="h-64 bg-neutral-100 border border-neutral-200" />
    </div>

    <div v-else class="space-y-6">
        <!-- Ringkasan Identitas & Status Verifikasi (hanya tampil di mode View Profile, tersembunyi saat Edit Profile) -->
        <section
            v-if="showAccountSummary && !isEditing"
            class="border border-neutral-300 bg-white shadow-xs overflow-hidden"
        >
            <div class="border-b border-neutral-200 bg-neutral-50/70 p-4 sm:p-6">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                    <div class="flex items-center gap-4 min-w-0">
                        <div
                            class="w-16 h-16 sm:w-20 sm:h-20 rounded-full overflow-hidden bg-isf-navy text-white flex items-center justify-center font-headline text-xl sm:text-2xl font-black shrink-0 shadow-xs border-2 border-isf-red"
                        >
                            <img
                                v-if="profile.avatar_url && !avatarLoadError"
                                :src="profile.avatar_url"
                                :alt="profile.name || 'Foto Profil'"
                                class="w-full h-full object-cover"
                                @error="avatarLoadError = true"
                            />
                            <span v-else>
                                {{
                                    profile.initials ||
                                    (profile.name || "A").slice(0, 2).toUpperCase()
                                }}
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2
                                    class="font-headline text-xl sm:text-2xl font-bold text-neutral-950 truncate"
                                >
                                    {{ profile.name }}
                                </h2>
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-isf-red/10 text-isf-red border border-isf-red/20 rounded font-ui"
                                >
                                    {{ profile.role_label || "Anggota" }}
                                </span>
                            </div>
                            <p class="text-xs sm:text-sm text-neutral-600 font-ui tabular-nums mt-1">
                                {{ profile.email }}
                            </p>
                            <p
                                v-if="profile.created_at"
                                class="text-[11px] text-neutral-400 font-ui tabular-nums mt-0.5"
                            >
                                Terdaftar sejak {{ profile.created_at }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 shrink-0">
                        <button
                            v-if="!isEditing"
                            type="button"
                            data-testid="btn-edit-profile"
                            class="inline-flex items-center gap-2 rounded bg-isf-red px-4 py-2 font-ui text-xs font-bold uppercase tracking-wider text-white shadow-xs hover:bg-isf-red-dark transition-colors cursor-pointer"
                            @click="startEditing"
                        >
                            <IconEdit class="h-4 w-4" />
                            <span>Edit Profile</span>
                        </button>
                        <button
                            v-else
                            type="button"
                            data-testid="btn-cancel-edit-profile"
                            class="inline-flex items-center gap-1.5 rounded border border-neutral-300 bg-white px-4 py-2 font-ui text-xs font-bold uppercase tracking-wider text-neutral-700 hover:bg-neutral-50 transition-colors cursor-pointer"
                            @click="cancelEditing"
                        >
                            <IconX class="h-4 w-4" />
                            <span>Batal Edit</span>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-5 pt-5 border-t border-neutral-200">
                    <div class="p-3 border border-neutral-200 bg-white">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400 block font-ui">
                            Status Email
                        </span>
                        <div
                            class="mt-1 flex items-center gap-1.5 text-xs font-bold"
                            :class="profile.email_verified ? 'text-emerald-700' : 'text-amber-700'"
                        >
                            <span>
                                {{ profile.email_verified ? "✓ Terverifikasi" : "Belum Terverifikasi" }}
                            </span>
                        </div>
                    </div>
                    <div class="p-3 border border-neutral-200 bg-white">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400 block font-ui">
                            Status WhatsApp
                        </span>
                        <div
                            class="mt-1 flex items-center gap-1.5 text-xs font-bold"
                            :class="
                                profile.whatsappVerified
                                    ? 'text-emerald-700'
                                    : profile.whatsapp
                                      ? 'text-amber-700'
                                      : 'text-neutral-500'
                            "
                        >
                            <span>
                                {{
                                    profile.whatsappVerified
                                        ? "✓ Terverifikasi"
                                        : profile.whatsapp
                                          ? "Menunggu Verifikasi"
                                          : "Belum Diisi"
                                }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- MODE 1: TAMPILAN DETAIL PROFIL (DEFAULT SHOW PROFILE) -->
        <section
            v-if="!isEditing"
            data-testid="profile-detail-summary"
            class="bg-white border border-neutral-300 shadow-xs overflow-hidden"
        >
            <div :class="[sectionPad, 'py-4 border-b border-neutral-200 bg-neutral-50/50 flex items-center justify-between gap-3']">
                <div>
                    <p class="text-[11px] font-ui font-bold uppercase tracking-wider text-isf-red">
                        Detail Informasi Akun
                    </p>
                    <h3 class="font-headline text-lg sm:text-xl font-bold text-neutral-900 mt-0.5">
                        Informasi Pribadi &amp; Kontak Resmi
                    </h3>
                </div>
            </div>

            <div :class="[sectionPad, 'py-6']">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-5 max-w-3xl">
                    <div>
                        <dt class="text-[11px] font-ui font-bold uppercase tracking-wider text-neutral-400">
                            Nama Depan
                        </dt>
                        <dd class="mt-1 text-sm font-semibold text-neutral-900">
                            {{ profile.first_name || "-" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-ui font-bold uppercase tracking-wider text-neutral-400">
                            Nama Belakang
                        </dt>
                        <dd class="mt-1 text-sm font-semibold text-neutral-900">
                            {{ profile.last_name || "-" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-ui font-bold uppercase tracking-wider text-neutral-400">
                            Alamat Email (Akun Utama)
                        </dt>
                        <dd class="mt-1 text-sm font-medium text-neutral-800 font-ui tabular-nums">
                            {{ profile.email || "-" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-ui font-bold uppercase tracking-wider text-neutral-400">
                            Nomor WhatsApp Resmi
                        </dt>
                        <dd class="mt-1 text-sm font-medium text-neutral-800 font-ui tabular-nums">
                            {{ profile.whatsappDisplay || profile.whatsapp || "-" }}
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        <!-- MODE 2: FORM EDIT PROFILE + UPLOAD FOTO PROFIL -->
        <section
            v-else
            data-testid="profile-edit-form"
            class="bg-white border border-neutral-300 shadow-xs overflow-hidden"
        >
            <div :class="[sectionPad, 'py-4 border-b border-neutral-200 bg-neutral-50/50']">
                <p class="text-[11px] font-ui font-bold uppercase tracking-wider text-isf-red">
                    Kelengkapan Data Profil Pengguna
                </p>
                <h3 class="font-headline text-lg sm:text-xl font-bold text-neutral-900 mt-0.5">
                    Edit Profile &amp; Foto Pengguna
                </h3>
            </div>

            <div :class="[sectionPad, 'py-6']">
                <form @submit.prevent="handleSave" class="max-w-3xl space-y-6">
                    <!-- Upload Foto Profil (komponen standar CMS ImageUploadTab) -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 font-ui">
                            Foto Profil Pengguna
                        </label>
                        <ImageUploadTab
                            v-model="form.avatar_url"
                            aspect-class="aspect-square"
                            preview-label="Pratinjau Foto Profil"
                            placeholder="https://... atau unggah foto profil (maks. 3 MB)"
                            hint="Unggah foto profil (JPG, PNG, WebP, GIF — maks. 3 MB) atau masukkan URL gambar."
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label
                                for="isf_profile_first_name"
                                class="block text-xs font-bold uppercase tracking-wider text-neutral-700 font-ui"
                            >
                                Nama Depan
                            </label>
                            <input
                                id="isf_profile_first_name"
                                v-model="form.first_name"
                                type="text"
                                placeholder="Contoh: Rina"
                                class="w-full rounded border border-neutral-300 bg-white px-3.5 py-2 text-sm text-neutral-900 focus:border-isf-red focus:outline-none focus:ring-1 focus:ring-isf-red transition-all"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <label
                                for="isf_profile_last_name"
                                class="block text-xs font-bold uppercase tracking-wider text-neutral-700 font-ui"
                            >
                                Nama Belakang
                            </label>
                            <input
                                id="isf_profile_last_name"
                                v-model="form.last_name"
                                type="text"
                                placeholder="Contoh: Santoso"
                                class="w-full rounded border border-neutral-300 bg-white px-3.5 py-2 text-sm text-neutral-900 focus:border-isf-red focus:outline-none focus:ring-1 focus:ring-isf-red transition-all"
                            />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            class="block text-xs font-bold uppercase tracking-wider text-neutral-700 font-ui"
                        >
                            Alamat Email (Akun Utama)
                        </label>
                        <input
                            :value="profile.email"
                            type="email"
                            disabled
                            class="w-full rounded border border-neutral-200 bg-neutral-100 px-3.5 py-2 text-sm text-neutral-500 cursor-not-allowed font-ui tabular-nums"
                        />
                        <p class="text-[10px] text-neutral-500 font-serif">
                            Alamat email terdaftar tidak dapat diubah secara mandiri. Hubungi redaksi untuk pembaruan email.
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="isf_profile_whatsapp"
                            class="block text-xs font-bold uppercase tracking-wider text-neutral-700 font-ui"
                        >
                            Nomor WhatsApp Resmi
                        </label>
                        <input
                            id="isf_profile_whatsapp"
                            :value="form.whatsapp"
                            type="tel"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            maxlength="13"
                            placeholder="Contoh: 08123456789 atau 628123456789"
                            class="w-full rounded border border-neutral-300 bg-white px-3.5 py-2 text-sm text-neutral-900 focus:border-isf-red focus:outline-none focus:ring-1 focus:ring-isf-red transition-all"
                            @keydown="blockNonNumericKeydown"
                            @input="
                                handleNumericInput($event, (val) => {
                                    form.whatsapp = val;
                                })
                            "
                        />
                        <p class="text-[10px] text-neutral-500 font-serif">
                            Maksimal 13 digit angka tanpa spasi atau tanda hubung. Digunakan untuk verifikasi keamanan dan briefing berkala.
                        </p>
                    </div>

                    <div class="pt-4 border-t border-neutral-200 flex items-center justify-end gap-3">
                        <button
                            type="button"
                            class="rounded border border-neutral-300 bg-white px-5 py-2.5 font-ui text-xs font-bold uppercase tracking-wider text-neutral-700 hover:bg-neutral-50 transition-colors cursor-pointer"
                            @click="cancelEditing"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="saving"
                            class="inline-flex items-center gap-2 rounded bg-isf-red px-6 py-2.5 font-ui text-xs font-bold uppercase tracking-wider text-white shadow hover:bg-isf-red-dark transition-all focus:outline-none focus:ring-2 focus:ring-isf-red focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <svg
                                v-if="saving"
                                class="h-4 w-4 animate-spin text-white"
                                viewBox="0 0 24 24"
                                fill="none"
                            >
                                <circle
                                    class="opacity-25"
                                    cx="12"
                                    cy="12"
                                    r="10"
                                    stroke="currentColor"
                                    stroke-width="4"
                                />
                                <path
                                    class="opacity-75"
                                    fill="currentColor"
                                    d="M4 12a8 8 0 018-8v8H4z"
                                />
                            </svg>
                            <span>{{ saving ? "Menyimpan..." : "Simpan Perubahan" }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</template>
