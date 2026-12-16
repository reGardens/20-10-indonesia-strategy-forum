<script setup>
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import AuthSplitLayout from "@/Components/Auth/AuthSplitLayout.vue";
import { Button, Input, Label } from "@/Components/UI";
import { useI18n } from "@/Composables/useI18n";
import { currentRedirect, withRedirect } from "@/Utils/authRedirect";

const { t, locale } = useI18n();

const page = usePage();
const flashError = computed(() => page.props.flash?.error);
const flashSuccess = computed(() => page.props.flash?.success);

const isJustRegistered = computed(() => {
    if (typeof window !== "undefined") {
        const params = new URLSearchParams(window.location.search);
        return params.get("registered") === "true";
    }
    return false;
});

const isPasswordReset = computed(() => {
    if (typeof window !== "undefined") {
        const params = new URLSearchParams(window.location.search);
        return params.get("reset") === "success";
    }
    return false;
});

// ?redirect=/tokoh/... (dari form ulasan Indeks Tokoh): diteruskan ke server (divalidasi ulang di sana)
// dan ikut ke link "Daftar di sini". Tanpa parameter ini perilaku login tidak berubah.
const redirectTo = currentRedirect();
const registerHref = withRedirect("/register", redirectTo);

const form = useForm({
    email: "",
    password: "",
    remember: false,
    ...(redirectTo ? { redirect: redirectTo } : {}),
});

// Cegah autofill browser saat halaman dimuat; aktifkan input saat user fokus/klik.
const autofillUnlocked = ref(false);
function unlockInputs() {
    autofillUnlocked.value = true;
}

function submit() {
    form.post("/login", {
        onFinish: () => {
            form.reset("password");
        },
    });
}
</script>

<template>
    <Head :title="t('auth.login')" />

    <AuthSplitLayout>
                <!-- Heading -->
                <div class="mb-8">
                    <h2 class="text-2xl font-bold text-foreground">
                        {{ locale === "id" ? "Selamat datang" : "Welcome" }}
                    </h2>
                    <p class="text-sm text-muted-foreground mt-1">
                        {{ t("auth.login_subtitle") }}
                    </p>
                </div>

                <!-- Flash Error -->
                <div
                    v-if="flashError"
                    class="mb-4 rounded-lg border border-destructive/50 bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ flashError }}
                </div>

                <!-- Registration Success Banner -->
                <div
                    v-if="isJustRegistered"
                    class="mb-4 rounded-lg border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-400 flex items-start gap-2"
                >
                    <svg class="h-4 w-4 shrink-0 mt-0.5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span v-if="locale === 'id'" class="leading-relaxed">
                        Pendaftaran member berhasil!<br />Email verifikasi sudah dikirimkan ke email Anda. Silakan masuk dengan akun Anda.
                    </span>
                    <span v-else class="leading-relaxed">
                        Member registration successful!<br />A verification email has been sent to your email. Please sign in with your account.
                    </span>
                </div>

                <!-- Password Reset Success Banner -->
                <div
                    v-if="isPasswordReset || flashSuccess"
                    class="mb-4 rounded-lg border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-400 flex items-start gap-2"
                >
                    <svg class="h-4 w-4 shrink-0 mt-0.5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span class="leading-relaxed">
                        {{
                            flashSuccess ||
                            (locale === "id"
                                ? "Kata sandi Anda berhasil diperbarui. Silakan masuk dengan kata sandi baru."
                                : "Your password has been updated. Please sign in with your new password.")
                        }}
                    </span>
                </div>

                <!-- Form -->
                <form @submit.prevent="submit" autocomplete="off" class="space-y-5">
                    <!-- Email -->
                    <div class="space-y-1.5">
                        <Label for="email" class="text-sm">{{
                            t("auth.email")
                        }}</Label>
                        <Input
                            id="email"
                            name="isf_login_email"
                            v-model="form.email"
                            type="email"
                            placeholder="admin@example.com"
                            autocomplete="off"
                            :readonly="!autofillUnlocked"
                            @focus="unlockInputs"
                            @pointerdown="unlockInputs"
                            required
                            class="h-11"
                        />
                        <p
                            v-if="form.errors.email"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <!-- Password -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <Label for="password" class="text-sm">{{
                                t("auth.password")
                            }}</Label>
                            <Link
                                href="/forgot-password"
                                class="text-xs font-medium text-isf-red hover:underline underline-offset-4 transition-colors"
                            >
                                {{
                                    locale === "id"
                                        ? "Lupa kata sandi?"
                                        : "Forgot password?"
                                }}
                            </Link>
                        </div>
                        <Input
                            id="password"
                            name="isf_login_password"
                            v-model="form.password"
                            type="password"
                            placeholder="••••••••"
                            autocomplete="new-password"
                            :readonly="!autofillUnlocked"
                            @focus="unlockInputs"
                            @pointerdown="unlockInputs"
                            required
                            class="h-11"
                        />
                        <p
                            v-if="form.errors.password"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <!-- Submit -->
                    <Button
                        type="submit"
                        class="w-full h-11 bg-primary hover:bg-isf-red-dark text-primary-foreground font-semibold"
                        :disabled="form.processing"
                    >
                        <span v-if="form.processing">{{
                            t("common.loading")
                        }}</span>
                        <span v-else>{{
                            locale === "id" ? "Masuk" : "Sign In"
                        }}</span>
                    </Button>

                    <!-- Link to Register if user has no account -->
                    <div class="text-center text-sm text-muted-foreground pt-4 border-t border-border">
                        <span>{{ locale === "id" ? "Belum memiliki akun anggota?" : "Don't have a member account?" }}</span>
                        <a
                            :href="registerHref"
                            class="ml-1.5 font-semibold text-isf-red hover:underline underline-offset-4 transition-colors"
                        >
                            {{ locale === "id" ? "Daftar di sini" : "Register here" }}
                        </a>
                    </div>
                </form>
    </AuthSplitLayout>
</template>
