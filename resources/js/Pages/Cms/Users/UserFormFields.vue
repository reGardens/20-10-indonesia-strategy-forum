<script setup>
import { computed, ref } from "vue";
import { validateEmailAddress } from "@/Utils/emailValidation";
import { blockNonNumericKeydown, handleNumericInput, sanitizeDigitsOnly } from "@/Utils/phoneValidation";
import {
    Input,
    Label,
    Select,
    SelectTrigger,
    SelectContent,
    SelectItem,
    SelectValue,
    Card,
    CardHeader,
    CardTitle,
    CardDescription,
    CardContent,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import ImageUploadTab from "@/Components/Cms/ImageUploadTab.vue";

const props = defineProps({
    form: { type: Object, required: true },
    roles: { type: Array, required: true },
    isEdit: { type: Boolean, default: false },
    isSuperAdminTarget: { type: Boolean, default: false },
    subtitle: { type: String, default: "" },
});

const showPassword = ref(false);
const showConfirmPassword = ref(false);
const emailBlurError = ref("");

// Pastikan Super Admin tidak muncul di pilihan peran form (hanya 1 super-admin di sistem).
const selectableRoles = computed(() =>
    (props.roles || []).filter((r) => r?.name && r.name !== "super-admin")
);

const passwordStrength = computed(() => {
    const pwd = props.form.password || "";
    if (!pwd) return { score: 0, text: "", color: "" };
    let score = 0;
    if (pwd.length >= 8) score += 1;
    if (/[a-zA-Z]/.test(pwd) && /\d/.test(pwd)) score += 1;
    if (/[!@#$%^&*(),.?":{}|<>]/.test(pwd)) score += 1;
    if (pwd.length >= 12) score += 1;

    if (score <= 1) return { score: 1, text: "Lemah", color: "bg-red-500" };
    if (score === 2) return { score: 2, text: "Cukup", color: "bg-amber-500" };
    if (score === 3) return { score: 3, text: "Kuat", color: "bg-emerald-500" };
    return { score: 4, text: "Sangat Kuat", color: "bg-emerald-600" };
});

const passwordsMatch = computed(() => {
    if (!props.form.password_confirmation) return true;
    return (props.form.password || "") === props.form.password_confirmation;
});

function validateEmailOnBlur() {
    const val = (props.form.email || "").trim();
    if (!val) {
        emailBlurError.value = "";
        return;
    }
    emailBlurError.value = validateEmailAddress(val) || "";
}
</script>

<template>
    <Card class="bg-card border-border shadow-sm">
        <CardHeader class="pb-4">
            <CardTitle class="text-base font-semibold text-foreground">Informasi Akun Pengguna</CardTitle>
            <CardDescription class="text-xs text-muted-foreground">
                {{ subtitle || "Isi informasi identitas, kontak WhatsApp, peran, dan kredensial login pengguna." }}
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-6">
            <div
                v-if="isSuperAdminTarget"
                data-testid="super-admin-password-only-notice"
                class="rounded-md border border-amber-300 bg-amber-50/90 px-3.5 py-2.5 text-xs text-amber-900 dark:border-amber-700/70 dark:bg-amber-950/40 dark:text-amber-200"
            >
                Akun <strong>Super Admin</strong> dilindungi. Hanya <strong>Password Baru</strong> yang dapat diubah oleh Super Admin; data identitas, WhatsApp, email, dan peran tetap terkunci.
            </div>

            <!-- General Information (sama dengan Landing Page Register) -->
            <fieldset class="space-y-4">
                <legend class="text-[11px] font-bold uppercase tracking-[0.14em] text-muted-foreground pb-2 border-b border-border w-full">
                    General Information
                </legend>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <Label for="user-first-name" class="text-xs font-medium text-foreground">
                            First Name <span class="text-red-500">*</span>
                        </Label>
                        <Input
                            id="user-first-name"
                            v-model="form.first_name"
                            name="isf_user_first_name"
                            autocomplete="off"
                            placeholder="Enter First Name"
                            class="text-xs bg-background text-foreground"
                            :disabled="isSuperAdminTarget"
                            :required="!isSuperAdminTarget"
                        />
                        <p v-if="form.errors.first_name" class="text-xs text-destructive mt-1">
                            {{ form.errors.first_name }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user-last-name" class="text-xs font-medium text-foreground">
                            Last Name
                        </Label>
                        <Input
                            id="user-last-name"
                            v-model="form.last_name"
                            name="isf_user_last_name"
                            autocomplete="off"
                            placeholder="Enter Last Name"
                            class="text-xs bg-background text-foreground"
                            :disabled="isSuperAdminTarget"
                        />
                        <p v-if="form.errors.last_name" class="text-xs text-destructive mt-1">
                            {{ form.errors.last_name }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <Label for="user-whatsapp" class="text-xs font-medium text-foreground">
                            Nomor WhatsApp Aktif
                        </Label>
                        <Input
                            id="user-whatsapp"
                            :model-value="form.whatsapp"
                            name="isf_user_whatsapp"
                            type="tel"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            maxlength="13"
                            autocomplete="off"
                            placeholder="0812xxxxxxxx"
                            class="text-xs bg-background text-foreground"
                            :disabled="isSuperAdminTarget"
                            @keydown="blockNonNumericKeydown"
                            @update:model-value="(val) => { form.whatsapp = sanitizeDigitsOnly(val) }"
                            @input="handleNumericInput($event, (val) => { form.whatsapp = val })"
                        />
                        <p v-if="form.errors.whatsapp" class="text-xs text-destructive mt-1">
                            {{ form.errors.whatsapp }}
                        </p>
                        <p v-else class="text-[11px] text-muted-foreground">
                            Maksimal 13 digit sesuai standar Indonesia.
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user-role" class="text-xs font-medium text-foreground">
                            Peran (Role) <span class="text-red-500">*</span>
                        </Label>
                        <Input
                            v-if="isSuperAdminTarget"
                            id="user-role"
                            model-value="Super Admin"
                            disabled
                            class="text-xs bg-muted text-muted-foreground border-input"
                        />
                        <Select v-else v-model="form.role">
                            <SelectTrigger id="user-role" class="text-xs bg-background text-foreground border-input">
                                <SelectValue placeholder="Pilih Peran" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="role in selectableRoles"
                                    :key="role.id"
                                    :value="role.name"
                                >
                                    {{ role.name === 'admin' ? 'Admin' : role.name === 'member' ? 'Member' : role.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p v-if="form.errors.role" class="text-xs text-destructive mt-1">
                            {{ form.errors.role }}
                        </p>
                    </div>
                </div>
            </fieldset>

            <!-- Foto Profil Pengguna -->
            <fieldset v-if="!isSuperAdminTarget" class="space-y-4">
                <legend class="text-[11px] font-bold uppercase tracking-[0.14em] text-muted-foreground pb-2 border-b border-border w-full">
                    Foto Profil (Opsional)
                </legend>

                <div class="space-y-1.5">
                    <ImageUploadTab
                        v-model="form.avatar_url"
                        aspect-class="aspect-square"
                        placeholder="https://example.com/foto-profil.jpg"
                        preview-label="Pratinjau Foto Profil"
                    />
                    <p v-if="form.errors.avatar_url" class="text-xs text-destructive mt-1">
                        {{ form.errors.avatar_url }}
                    </p>
                </div>
            </fieldset>

            <!-- Login Information (sama dengan Landing Page Register, tanpa autofill + darkmode konsisten) -->
            <fieldset class="space-y-4">
                <legend class="text-[11px] font-bold uppercase tracking-[0.14em] text-muted-foreground pb-2 border-b border-border w-full">
                    Login Information
                </legend>

                <div class="space-y-1.5">
                    <Label for="user-email" class="text-xs font-medium text-foreground">
                        Email Address <span class="text-red-500">*</span>
                    </Label>
                    <Input
                        id="user-email"
                        v-model="form.email"
                        name="isf_user_email_no_autofill"
                        type="email"
                        autocomplete="off"
                        autocapitalize="none"
                        spellcheck="false"
                        placeholder="Enter Email Address"
                        class="text-xs bg-background text-foreground border-input dark:bg-background dark:text-foreground"
                        :disabled="isSuperAdminTarget"
                        :required="!isSuperAdminTarget"
                        @input="emailBlurError = ''"
                        @blur="validateEmailOnBlur"
                    />
                    <p v-if="form.errors.email" class="text-xs text-destructive mt-1">
                        {{ form.errors.email }}
                    </p>
                    <p v-else-if="emailBlurError" class="text-xs text-destructive mt-1">
                        {{ emailBlurError }}
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <Label for="user-password" class="text-xs font-medium text-foreground">
                            {{ isEdit ? "Password Baru (Opsional)" : "Password" }}
                            <span v-if="!isEdit" class="text-red-500">*</span>
                        </Label>
                        <div class="relative">
                            <Input
                                id="user-password"
                                v-model="form.password"
                                name="isf_user_password_no_autofill"
                                :type="showPassword ? 'text' : 'password'"
                                autocomplete="new-password"
                                :placeholder="isEdit ? 'Kosongkan jika tidak mengubah password' : 'Min. 8 karakter (huruf + angka)'"
                                class="text-xs pr-10 bg-background text-foreground border-input dark:bg-background dark:text-foreground"
                                :required="!isEdit"
                            />
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-muted-foreground hover:text-foreground focus:outline-none"
                                :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                @click="showPassword = !showPassword"
                            >
                                <IconComponent :name="showPassword ? 'EyeOff' : 'Eye'" :size="15" />
                            </button>
                        </div>

                        <div v-if="form.password" class="pt-1">
                            <div class="flex items-center gap-2">
                                <div class="h-1.5 flex-1 rounded-full bg-muted overflow-hidden">
                                    <div
                                        :class="['h-full transition-all duration-300', passwordStrength.color]"
                                        :style="{ width: `${(passwordStrength.score / 4) * 100}%` }"
                                    />
                                </div>
                                <span class="text-[10px] font-medium text-muted-foreground">
                                    {{ passwordStrength.text }}
                                </span>
                            </div>
                        </div>
                        <p v-if="form.errors.password" class="text-xs text-destructive mt-1">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user-password-confirm" class="text-xs font-medium text-foreground">
                            Verify Password
                            <span v-if="!isEdit || Boolean(form.password)" class="text-red-500">*</span>
                        </Label>
                        <div class="relative">
                            <Input
                                id="user-password-confirm"
                                v-model="form.password_confirmation"
                                name="isf_user_password_confirm_no_autofill"
                                :type="showConfirmPassword ? 'text' : 'password'"
                                autocomplete="new-password"
                                :placeholder="isEdit ? 'Ulangi password baru jika diisi' : 'Verify Password'"
                                :class="[
                                    'text-xs pr-10 bg-background text-foreground border-input dark:bg-background dark:text-foreground',
                                    (!passwordsMatch && form.password_confirmation) || form.errors.password_confirmation
                                        ? 'border-destructive focus-visible:ring-destructive'
                                        : ''
                                ]"
                                :required="!isEdit || Boolean(form.password)"
                            />
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-muted-foreground hover:text-foreground focus:outline-none"
                                :aria-label="showConfirmPassword ? 'Sembunyikan konfirmasi password' : 'Tampilkan konfirmasi password'"
                                @click="showConfirmPassword = !showConfirmPassword"
                            >
                                <IconComponent :name="showConfirmPassword ? 'EyeOff' : 'Eye'" :size="15" />
                            </button>
                        </div>
                        <p v-if="!passwordsMatch && form.password_confirmation" class="text-xs text-destructive mt-1">
                            Verifikasi password tidak cocok.
                        </p>
                        <p v-else-if="form.errors.password_confirmation" class="text-xs text-destructive mt-1">
                            {{ form.errors.password_confirmation }}
                        </p>
                    </div>
                </div>
            </fieldset>
        </CardContent>
    </Card>
</template>
