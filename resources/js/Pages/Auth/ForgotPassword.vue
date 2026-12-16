<script setup>
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import AuthSplitLayout from "@/Components/Auth/AuthSplitLayout.vue";
import { Button, Input, Label } from "@/Components/UI";
import { useI18n } from "@/Composables/useI18n";

const { locale, t } = useI18n();
const page = usePage();

const flashSuccess = computed(() => page.props.flash?.success);

const form = useForm({
    email: "",
});

const autofillUnlocked = ref(false);
function unlockInputs() {
    autofillUnlocked.value = true;
}

function submit() {
    form.post("/forgot-password");
}
</script>

<template>
    <Head
        :title="
            (locale === 'id' ? 'Lupa Kata Sandi' : 'Forgot Password') +
            ' — Indonesia Strategy Forum'
        "
    />

    <AuthSplitLayout>
        <div class="mb-7">
            <h2 class="text-2xl font-bold text-foreground">
                {{ locale === "id" ? "Lupa Kata Sandi" : "Forgot Password" }}
            </h2>
            <p class="text-sm text-muted-foreground mt-1.5 leading-relaxed">
                {{
                    locale === "id"
                        ? "Masukkan alamat email akun Anda. Kami akan mengirimkan tautan untuk mengatur ulang kata sandi."
                        : "Enter your account email address. We will send you a link to reset your password."
                }}
            </p>
        </div>

        <div
            v-if="flashSuccess"
            class="mb-5 rounded-lg border border-emerald-500/50 bg-emerald-500/10 p-3.5 text-sm text-emerald-700 dark:text-emerald-400 flex items-start gap-2"
            role="status"
        >
            <svg
                class="h-4 w-4 shrink-0 mt-0.5 text-emerald-600 dark:text-emerald-400"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M5 13l4 4L19 7"
                />
            </svg>
            <span class="leading-relaxed">{{ flashSuccess }}</span>
        </div>

        <form @submit.prevent="submit" autocomplete="off" class="space-y-5">
            <div class="space-y-1.5">
                <Label for="forgot_email" class="text-sm">
                    {{ t("auth.email") }}
                </Label>
                <Input
                    id="forgot_email"
                    name="isf_forgot_email"
                    v-model="form.email"
                    type="email"
                    placeholder="nama@example.com"
                    autocomplete="off"
                    :readonly="!autofillUnlocked"
                    @focus="unlockInputs"
                    @pointerdown="unlockInputs"
                    required
                    class="h-11"
                />
                <p v-if="form.errors.email" class="text-xs text-destructive">
                    {{ form.errors.email }}
                </p>
            </div>

            <Button
                type="submit"
                class="w-full h-11 bg-primary hover:bg-isf-red-dark text-primary-foreground font-semibold"
                :disabled="form.processing"
            >
                <span v-if="form.processing">{{ t("common.loading") }}</span>
                <span v-else>{{
                    locale === "id"
                        ? "Kirim Tautan Reset"
                        : "Send Reset Link"
                }}</span>
            </Button>

            <div class="text-center text-sm text-muted-foreground pt-4 border-t border-border">
                <Link
                    href="/login"
                    class="font-semibold text-isf-red hover:underline underline-offset-4 transition-colors"
                >
                    {{
                        locale === "id"
                            ? "← Kembali ke Halaman Masuk"
                            : "← Back to Sign In"
                    }}
                </Link>
            </div>
        </form>
    </AuthSplitLayout>
</template>
