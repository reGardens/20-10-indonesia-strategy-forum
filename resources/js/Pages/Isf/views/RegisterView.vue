<script setup>
import { ref, reactive, computed } from "vue";
import { currentRedirect, withRedirect } from "@/Utils/authRedirect";
import http from "@/api/http";
import { alertSuccess, alertError } from "@/Composables/useAlert";
import { validateEmailAddress } from "@/Utils/emailValidation";
import { blockNonNumericKeydown, handleNumericInput, sanitizeDigitsOnly } from "@/Utils/phoneValidation";
import { Button, Input, Label } from "@/Components/UI";
import { IsfSlidePuzzleCaptcha } from "@/Components/Isf";

// ?redirect=/tokoh/... (dari login → "Daftar di sini"): diteruskan ke halaman login setelah daftar,
// supaya pengguna kembali ke halaman asal (mis. form ulasan Indeks Tokoh). Tanpa parameter: tidak berubah.
const redirectTo = currentRedirect();
const loginHref = withRedirect("/login", redirectTo);
const loginRegisteredHref = withRedirect("/login?registered=true", redirectTo);

const form = reactive({
    first_name: "",
    last_name: "",
    whatsapp: "",
    age_requirement: false,
    email: "",
    password: "",
    password_confirmation: "",
    captcha_answer: "",
});

const errors = ref({});
const loading = ref(false);
const showPassword = ref(false);
const showConfirmPassword = ref(false);

const captchaKey = ref("");
const puzzleRef = ref(null);

const passwordStrength = computed(() => {
    const pwd = form.password;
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
    if (!form.password_confirmation) return true;
    return form.password === form.password_confirmation;
});

function togglePassword() {
    showPassword.value = !showPassword.value;
}

function toggleConfirmPassword() {
    showConfirmPassword.value = !showConfirmPassword.value;
}

function clearError(field) {
    if (errors.value[field]) {
        delete errors.value[field];
    }
}

function validateEmailOnBlur() {
    if (!form.email.trim()) return;
    const emailErr = validateEmailAddress(form.email);
    if (emailErr) {
        errors.value = { ...errors.value, email: [emailErr] };
    } else {
        clearError("email");
    }
}

function onPuzzleVerified({ key, answer }) {
    captchaKey.value = key;
    form.captcha_answer = answer;
    clearError("captcha_answer");
}

function onPuzzleReset() {
    captchaKey.value = "";
    form.captcha_answer = "";
}

async function handleSubmit() {
    errors.value = {};

    // Client-side quick checks
    const newErrors = {};
    if (!form.first_name.trim()) newErrors.first_name = ["Nama depan wajib diisi."];
    if (!form.last_name.trim()) newErrors.last_name = ["Nama belakang wajib diisi."];
    // Nomor WhatsApp Aktif (Issue #42, pengganti kode pos): 08xx / +628xx / 628xx
    const wa = form.whatsapp.replace(/[\s-]/g, "");
    if (!wa) newErrors.whatsapp = ["Nomor WhatsApp wajib diisi."];
    else if (!/^(\+?62|0)8[1-9][0-9]{6,11}$/.test(wa))
        newErrors.whatsapp = ["Gunakan nomor seluler Indonesia aktif, contoh 0812xxxxxxxx."];
    if (!form.age_requirement) newErrors.age_requirement = ["Anda harus menyatakan berusia 18 tahun atau lebih."];
    const emailError = validateEmailAddress(form.email);
    if (emailError) newErrors.email = [emailError];
    if (!form.password) newErrors.password = ["Kata sandi wajib diisi."];
    else if (form.password.length < 8) newErrors.password = ["Kata sandi minimal 8 karakter."];
    else if (!/^(?=.*[a-zA-Z])(?=.*\d)/.test(form.password)) {
        newErrors.password = ["Kata sandi harus mengandung kombinasi huruf dan angka."];
    }
    if (!form.password_confirmation) {
        newErrors.password_confirmation = ["Verifikasi kata sandi wajib diisi."];
    } else if (form.password !== form.password_confirmation) {
        newErrors.password_confirmation = ["Verifikasi kata sandi tidak cocok dengan kata sandi."];
    }
    if (!form.captcha_answer.trim() || !puzzleRef.value?.isValid) {
        newErrors.captcha_answer = ["Silakan selesaikan verifikasi puzzle terlebih dahulu."];
    }

    if (Object.keys(newErrors).length > 0) {
        errors.value = newErrors;
        return;
    }

    loading.value = true;
    try {
        await http.post("/isf/register", {
            first_name: form.first_name.trim(),
            last_name: form.last_name.trim(),
            whatsapp: form.whatsapp.trim(),
            age_requirement: form.age_requirement,
            email: form.email.trim().toLowerCase(),
            password: form.password,
            password_confirmation: form.password_confirmation,
            captcha_key: captchaKey.value || puzzleRef.value?.getKey(),
            captcha_answer: form.captcha_answer.trim(),
            redirect: redirectTo || undefined,
        });

        alertSuccess(
            "Pendaftaran member berhasil!\nEmail verifikasi sudah dikirimkan ke email Anda.",
        );
        window.location.href = loginRegisteredHref;
    } catch (err) {
        // Refresh puzzle on failed attempt
        puzzleRef.value?.refresh();

        if (err.response?.status === 422 && err.response?.data?.errors) {
            errors.value = err.response.data.errors;
            alertError("Silakan periksa kembali data formulir pendaftaran Anda.");
        } else if (err.response?.status === 429) {
            alertError("Terlalu banyak permintaan pendaftaran. Silakan coba kembali dalam beberapa saat.");
        } else {
            alertError(err.response?.data?.message || "Terjadi kesalahan saat memproses pendaftaran.");
        }
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="min-h-[80vh] bg-neutral-50/60 py-10">
        <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
            <!-- Form Card Container -->
 <div class="border border-neutral-300 bg-white p-6 shadow-sm sm:p-10">
                <!-- ============================================================= -->
                <!-- BAGIAN 1: HEADER (Politico Pattern)                           -->
                <!-- ============================================================= -->
                <header class="border-b border-neutral-200 pb-6 text-center sm:text-left">
                    <h1 class="font-editorial text-2xl sm:text-3xl font-bold tracking-tight text-neutral-900">
                        Member Registration
                    </h1>
                    <p class="mt-2 text-sm sm:text-base text-neutral-600">
                        Daftar sekarang untuk mendapatkan akses analisis kebijakan strategis dan wawasan terkurasi dari ISF.
                    </p>

                    <div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-xs sm:text-sm">
                        <span class="text-neutral-500">Sudah memiliki akun anggota?</span>
                        <a
                            :href="loginHref"
                            class="font-semibold text-isf-red hover:text-red-700 underline underline-offset-4 transition-colors"
                        >
                            Masuk di sini
                        </a>
                    </div>
                </header>

                <!-- Registration Form -->
                <form
                    class="mt-8 space-y-8"
                    novalidate
                    @submit.prevent="handleSubmit"
                >
                    <!-- ============================================================= -->
                    <!-- BAGIAN 2: GENERAL INFORMATION (Strict Politico Match)         -->
                    <!-- ============================================================= -->
                    <fieldset class="space-y-4">
                        <legend class="text-xs font-bold uppercase tracking-[0.14em] text-neutral-500 pb-2 border-b border-neutral-200 w-full">
                            General Information
                        </legend>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <!-- First Name -->
                            <div class="space-y-1.5">
                                <Label for="registerFirstName" class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                    First Name <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                    <span class="sr-only">(Required)</span>
                                </Label>
                                <Input
                                    id="registerFirstName"
                                    v-model="form.first_name"
                                    type="text"
                                    placeholder="Enter First Name"
                                    autocomplete="given-name"
                                    :disabled="loading"
                                    :class="errors.first_name ? 'border-red-500 focus-visible:ring-red-500' : ''"
                                    @input="clearError('first_name')"
                                />
                                <p v-if="errors.first_name" class="text-xs text-red-600 font-medium">
                                    {{ errors.first_name[0] }}
                                </p>
                            </div>

                            <!-- Last Name -->
                            <div class="space-y-1.5">
                                <Label for="registerLastName" class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                    Last Name <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                    <span class="sr-only">(Required)</span>
                                </Label>
                                <Input
                                    id="registerLastName"
                                    v-model="form.last_name"
                                    type="text"
                                    placeholder="Enter Last Name"
                                    autocomplete="family-name"
                                    :disabled="loading"
                                    :class="errors.last_name ? 'border-red-500 focus-visible:ring-red-500' : ''"
                                    @input="clearError('last_name')"
                                />
                                <p v-if="errors.last_name" class="text-xs text-red-600 font-medium">
                                    {{ errors.last_name[0] }}
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start pt-1">
                            <!-- Nomor WhatsApp Aktif (Issue #42, pengganti Zip Code) -->
                            <div class="space-y-1.5">
                                <Label for="registerWhatsapp" class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                    Nomor WhatsApp Aktif <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                    <span class="sr-only">(Required)</span>
                                </Label>
                                <Input
                                    id="registerWhatsapp"
                                    :model-value="form.whatsapp"
                                    type="tel"
                                    inputmode="numeric"
                                    pattern="[0-9]*"
                                    maxlength="13"
                                    placeholder="0812xxxxxxxx"
                                    autocomplete="tel"
                                    :disabled="loading"
                                    :aria-invalid="errors.whatsapp ? 'true' : 'false'"
                                    :aria-describedby="errors.whatsapp ? 'registerWhatsappError' : 'registerWhatsappHint'"
                                    :class="errors.whatsapp ? 'border-red-500 focus-visible:ring-red-500' : ''"
                                    @keydown="blockNonNumericKeydown"
                                    @update:model-value="(val) => { form.whatsapp = sanitizeDigitsOnly(val); clearError('whatsapp'); }"
                                    @input="handleNumericInput($event, (val) => { form.whatsapp = val; clearError('whatsapp'); })"
                                />
                                <p v-if="errors.whatsapp" id="registerWhatsappError" class="text-xs text-red-600 font-medium">
                                    {{ errors.whatsapp[0] }}
                                </p>
                                <p v-else id="registerWhatsappHint" class="text-xs text-neutral-500">
                                    Pastikan nomor aktif dan terhubung dengan WhatsApp.
                                </p>
                            </div>

                            <!-- Age Requirement Checkbox (Politico pattern) -->
                            <div class="space-y-1.5 sm:pt-6">
                                <div class="flex items-start gap-2.5">
                                    <input
                                        id="ageRequirement"
                                        v-model="form.age_requirement"
                                        type="checkbox"
                                        :disabled="loading"
                                        class="mt-1 h-4 w-4 rounded border-neutral-300 text-isf-red focus:ring-isf-red accent-red-600 cursor-pointer"
                                        @change="clearError('age_requirement')"
                                    />
                                    <Label for="ageRequirement" class="text-xs sm:text-sm text-neutral-800 font-medium cursor-pointer leading-tight">
                                        I certify that I am 18 or over <span class="text-isf-red font-bold">*</span>
                                    </Label>
                                </div>
                                <p v-if="errors.age_requirement" class="text-xs text-red-600 font-medium pt-1">
                                    {{ errors.age_requirement[0] }}
                                </p>
                            </div>
                        </div>
                    </fieldset>

                    <!-- ============================================================= -->
                    <!-- BAGIAN 3: LOGIN INFORMATION (Strict Politico Match)           -->
                    <!-- ============================================================= -->
                    <fieldset class="space-y-4 pt-2">
                        <legend class="text-xs font-bold uppercase tracking-[0.14em] text-neutral-500 pb-2 border-b border-neutral-200 w-full">
                            Login Information
                        </legend>

                        <!-- Email Address -->
                        <div class="space-y-1.5">
                            <Label for="registerEmail" class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                Email Address <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </Label>
                            <Input
                                id="registerEmail"
                                v-model="form.email"
                                type="email"
                                placeholder="Enter Email Address"
                                autocomplete="email"
                                :disabled="loading"
                                :class="errors.email ? 'border-red-500 focus-visible:ring-red-500' : ''"
                                @input="clearError('email')"
                                @blur="validateEmailOnBlur"
                            />
                            <p v-if="errors.email" class="text-xs text-red-600 font-medium">
                                {{ errors.email[0] }}
                            </p>
                        </div>

                        <!-- Password -->
                        <div class="space-y-1.5">
                            <Label for="registerPassword" class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                Password <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </Label>
                            <div class="relative">
                                <Input
                                    id="registerPassword"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    placeholder="Enter Password"
                                    autocomplete="new-password"
                                    :disabled="loading"
                                    :class="[
                                        'pr-10',
                                        errors.password ? 'border-red-500 focus-visible:ring-red-500' : ''
                                    ]"
                                    @input="clearError('password')"
                                />
                                <button
                                    type="button"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-neutral-400 hover:text-neutral-600 focus:outline-none"
                                    :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                    @click="togglePassword"
                                >
                                    <!-- Eye icon -->
                                    <svg v-if="!showPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <!-- Eye slash icon -->
                                    <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                                    </svg>
                                </button>
                            </div>
                            <!-- Password Strength Indicator -->
                            <div v-if="form.password" class="pt-1.5">
                                <div class="flex items-center gap-2">
 <div class="h-1.5 flex-1 rounded-full bg-neutral-200 overflow-hidden">
                                        <div
                                            :class="['h-full transition-all duration-300', passwordStrength.color]"
                                            :style="{ width: `${(passwordStrength.score / 4) * 100}%` }"
                                        />
                                    </div>
                                    <span class="text-[10px] font-medium text-neutral-600">
                                        {{ passwordStrength.text }}
                                    </span>
                                </div>
                                <p class="text-[10px] text-neutral-500 mt-1">
                                    Minimal 8 karakter dengan kombinasi huruf dan angka.
                                </p>
                            </div>
                            <p v-if="errors.password" class="text-xs text-red-600 font-medium">
                                {{ errors.password[0] }}
                            </p>
                        </div>

                        <!-- Verify Password -->
                        <div class="space-y-1.5">
                            <Label for="registerVerifyPassword" class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                Verify Password <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </Label>
                            <div class="relative">
                                <Input
                                    id="registerVerifyPassword"
                                    v-model="form.password_confirmation"
                                    :type="showConfirmPassword ? 'text' : 'password'"
                                    placeholder="Verify Password"
                                    autocomplete="new-password"
                                    :disabled="loading"
                                    :class="[
                                        'pr-10',
                                        errors.password_confirmation || (!passwordsMatch && form.password_confirmation)
                                            ? 'border-red-500 focus-visible:ring-red-500'
                                            : ''
                                    ]"
                                    @input="clearError('password_confirmation')"
                                />
                                <button
                                    type="button"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-neutral-400 hover:text-neutral-600 focus:outline-none"
                                    :aria-label="showConfirmPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                    @click="toggleConfirmPassword"
                                >
                                    <svg v-if="!showConfirmPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                                    </svg>
                                </button>
                            </div>
                            <p v-if="!passwordsMatch && form.password_confirmation" class="text-xs text-red-600 font-medium">
                                Verifikasi kata sandi tidak cocok.
                            </p>
                            <p v-else-if="errors.password_confirmation" class="text-xs text-red-600 font-medium">
                                {{ errors.password_confirmation[0] }}
                            </p>
                        </div>

                        <!-- ============================================================= -->
                        <!-- SECURITY VERIFICATION: SLIDE PUZZLE CAPTCHA (Issue #74)       -->
                        <!-- ============================================================= -->
                        <div class="space-y-2 pt-2 border-t border-neutral-200">
                            <Label class="text-neutral-800 text-xs sm:text-sm font-semibold">
                                Verifikasi Keamanan <span class="text-isf-red font-bold" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </Label>
                            <IsfSlidePuzzleCaptcha
                                ref="puzzleRef"
                                v-model="form.captcha_answer"
                                :disabled="loading"
                                @verified="onPuzzleVerified"
                                @reset="onPuzzleReset"
                            />
                            <p v-if="errors.captcha_answer" class="text-xs text-red-600 font-medium pt-1">
                                {{ errors.captcha_answer[0] }}
                            </p>
                        </div>
                    </fieldset>

                    <!-- Submit Button -->
                    <div class="pt-4">
                        <Button
                            type="submit"
                            :disabled="loading || registrationSuccess"
                            class="w-full h-11 bg-isf-red hover:bg-red-700 text-white font-ui text-sm font-bold uppercase tracking-[0.08em] shadow-sm transition-colors rounded-md"
                        >
                            <svg
                                v-if="loading"
                                class="animate-spin -ml-1 mr-2 h-4 w-4 text-white"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>{{ loading ? "Memproses Pendaftaran..." : "Register" }}</span>
                        </Button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
