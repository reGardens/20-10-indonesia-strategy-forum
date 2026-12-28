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
    user: { type: Object, required: true },
    roles: { type: Array, required: true },
    isSuperAdminTarget: { type: Boolean, default: false },
});

const rawName = (props.user.name || "").trim();
const nameParts = rawName ? rawName.split(/\s+/) : [];
const initialFirstName = props.user.first_name || nameParts[0] || "";
const initialLastName = props.user.last_name || (nameParts.length > 1 ? nameParts.slice(1).join(" ") : "");
const initialRole = props.isSuperAdminTarget
    ? "super-admin"
    : props.user.roles?.[0]?.name === "admin"
      ? "admin"
      : "member";

const form = useForm({
    first_name: initialFirstName,
    last_name: initialLastName,
    whatsapp: props.user.whatsapp || "",
    avatar_url: props.user.avatar_url || "",
    email: props.user.email || "",
    password: "",
    password_confirmation: "",
    role: initialRole,
});

async function submit() {
    if (form.password && form.password !== form.password_confirmation) {
        alertError("Verifikasi password tidak cocok dengan password baru.");
        return;
    }
    const confirmed = await confirmSave();
    if (!confirmed) return;
    form.put(`/cms/users/${props.user.id}`);
}
</script>

<template>
    <Head :title="t('users.edit_user')" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <CmsFormHeader
            back-href="/cms/users"
            :title="isSuperAdminTarget ? 'Ubah Password Super Admin' : t('users.edit_user')"
            :subtitle="
                isSuperAdminTarget
                    ? `Pembaruan password akun Super Admin #${props.user.id} (identitas & peran terkunci).`
                    : `Mengubah data akun pengguna #${props.user.id}.`
            "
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
                :is-edit="true"
                :is-super-admin-target="isSuperAdminTarget"
                :subtitle="
                    isSuperAdminTarget
                        ? 'Khusus Super Admin: hanya kolom password baru yang dapat diubah.'
                        : 'Identitas pengguna, kontak WhatsApp, peran otorisasi, dan ubah password (opsional).'
                "
            />
        </form>
    </div>
</template>
