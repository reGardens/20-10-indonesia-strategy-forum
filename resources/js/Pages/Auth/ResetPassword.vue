<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import { IconEye, IconEyeOff } from "@tabler/icons-vue";
import AuthSplitLayout from "@/Components/Auth/AuthSplitLayout.vue";
import { Button, Input, Label } from "@/Components/UI";
import { useI18n } from "@/Composables/useI18n";

const props = defineProps({
    token: {
        type: String,
        required: true,
    },
    email: {
        type: String,
        default: "",
    },
});

const { locale, t } = useI18n();

const showPassword = ref(false);
const showConfirmPassword = ref(false);

const form = useForm({
    token: props.token,
    email: props.email || "",
    password: "",
    password_confirmation: "",
});

function submit() {
    form.post("/reset-password", {
        onFinish: () => {
            form.reset("password", "password_confirmation");
        },
    });
}
</script>

<template>
    <Head
        :title="
            (locale === 'id' ? 'Atur Ulang Kata Sandi' : 'Reset Password') +
            ' — Indonesia Strategy Forum'
        "
    />

    <AuthSplitLayout>
        <div class="mb-7">
            <h2 class="text-2xl font-bold text-foreground">
                {{
                    locale === "id"
                        ? "Atur Ulang Kata Sandi"
                        : "Reset Password"
                }}
            </h2>
            <p class="text-sm text-muted-foreground mt-1.5 leading-relaxed">
                {{
                    locale === "id"
                        ? "Masukkan kata sandi baru Anda di bawah ini."
                        : "Enter your new password below."
                }}
            </p>
        </div>

        <form @submit.prevent="submit" autocomplete="off" class="space-y-4">
            <div class="space-y-1.5">
                <Label for="reset_email" class="text-sm">
                    {{ t("auth.email") }}
                </Label>
                <Input
                    id="reset_email"
                    v-model="form.email"
                    type="email"
                    placeholder="nama@example.com"
                    required
                    class="h-11"
                />
                <p v-if="form.errors.email" class="text-xs text-destructive">
                    {{ form.errors.email }}
                </p>
            </div>

            <div class="space-y-1.5">
                <Label for="reset_password" class="text-sm">
                    {{ locale === "id" ? "Kata Sandi Baru" : "New Password" }}
                </Label>
                <div class="relative">
                    <Input
                        id="reset_password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        placeholder="••••••••"
                        autocomplete="new-password"
                        required
                        class="h-11 pr-10"
                    />
                    <button
                        type="button"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                        :aria-label="
                            showPassword ? 'Sembunyikan sandi' : 'Lihat sandi'
                        "
                        @click="showPassword = !showPassword"
                    >
                        <IconEyeOff v-if="showPassword" class="w-4 h-4" />
                        <IconEye v-else class="w-4 h-4" />
                    </button>
                </div>
                <p class="text-[11px] text-muted-foreground">
                    {{
                        locale === "id"
                            ? "Minimal 8 karakter dengan kombinasi huruf dan angka."
                            : "Minimum 8 characters containing letters and numbers."
                    }}
                </p>
                <p v-if="form.errors.password" class="text-xs text-destructive">
                    {{ form.errors.password }}
                </p>
            </div>

            <div class="space-y-1.5">
                <Label for="reset_password_confirmation" class="text-sm">
                    {{
                        locale === "id"
                            ? "Konfirmasi Kata Sandi Baru"
                            : "Confirm New Password"
                    }}
                </Label>
                <div class="relative">
                    <Input
                        id="reset_password_confirmation"
                        v-model="form.password_confirmation"
                        :type="showConfirmPassword ? 'text' : 'password'"
                        placeholder="••••••••"
                        autocomplete="new-password"
                        required
                        class="h-11 pr-10"
                    />
                    <button
                        type="button"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                        :aria-label="
                            showConfirmPassword
                                ? 'Sembunyikan konfirmasi sandi'
                                : 'Lihat konfirmasi sandi'
                        "
                        @click="showConfirmPassword = !showConfirmPassword"
                    >
                        <IconEyeOff
                            v-if="showConfirmPassword"
                            class="w-4 h-4"
                        />
                        <IconEye v-else class="w-4 h-4" />
                    </button>
                </div>
                <p
                    v-if="form.errors.password_confirmation"
                    class="text-xs text-destructive"
                >
                    {{ form.errors.password_confirmation }}
                </p>
            </div>

            <Button
                type="submit"
                class="w-full h-11 bg-primary hover:bg-isf-red-dark text-primary-foreground font-semibold mt-2"
                :disabled="form.processing"
            >
                <span v-if="form.processing">{{ t("common.loading") }}</span>
                <span v-else>{{
                    locale === "id"
                        ? "Simpan Kata Sandi Baru"
                        : "Save New Password"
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
