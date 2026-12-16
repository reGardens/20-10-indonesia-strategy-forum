<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import CmsFormHeader from "@/Pages/Cms/components/shared/CmsFormHeader.vue";
import UserFormFields from "@/Pages/Cms/Users/UserFormFields.vue";
import { useI18n } from "@/Composables/useI18n";
import { alertError, confirmSave } from "@/Composables/useAlert";
import { Button } from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

defineOptions({ layout: CmsLayout });
const { t } = useI18n();

const props = defineProps({
    roles: { type: Array, required: true },
});

const form = useForm({
    first_name: "",
    last_name: "",
    whatsapp: "",
    avatar_url: "",
    email: "",
    password: "",
    password_confirmation: "",
    role: "",
});

async function submit() {
    if (!form.role) {
        alertError("Silakan pilih peran pengguna terlebih dahulu.");
        return;
    }
    if (form.password !== form.password_confirmation) {
        alertError("Verifikasi password tidak cocok dengan password.");
        return;
    }
    const confirmed = await confirmSave();
    if (!confirmed) return;
    form.post("/cms/users");
}
</script>

<template>
    <Head :title="t('users.add_user')" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <CmsFormHeader
            back-href="/cms/users"
            :title="t('users.add_user')"
            subtitle="Tambahkan akun pengguna baru dengan format registrasi standar dan tentukan peran akses."
        >
            <template #actions>
                <Link href="/cms/users">
                    <Button type="button" variant="outline" size="sm" class="h-8 px-2.5 text-xs sm:h-9 sm:px-3">
                        {{ t("common.cancel") }}
                    </Button>
                </Link>
                <Button
                    type="button"
                    @click="submit"
                    :disabled="form.processing"
                    class="h-8 px-3 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm inline-flex items-center gap-1.5"
                >
                    <IconComponent v-if="form.processing" name="Refresh" :size="14" class="animate-spin" />
                    <IconComponent v-else name="Check" :size="14" />
                    {{ t("common.save") }}
                </Button>
            </template>
        </CmsFormHeader>

        <form autocomplete="off" @submit.prevent="submit" class="space-y-6">
            <UserFormFields
                :form="form"
                :roles="roles"
                :is-edit="false"
                subtitle="Identitas pengguna, kontak WhatsApp, peran otorisasi, dan kredensial login."
            />
        </form>
    </div>
</template>
