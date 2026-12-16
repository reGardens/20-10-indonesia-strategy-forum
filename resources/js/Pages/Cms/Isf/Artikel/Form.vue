<script setup>
import { ref, computed } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import CmsFormHeader from "@/Pages/Cms/components/shared/CmsFormHeader.vue";
import ArtikelFormManager from "@/Components/Cms/Artikel/ArtikelFormManager.vue";

defineOptions({ layout: CmsLayout });

const inertiaPage = usePage();
const authUser = computed(() => inertiaPage.props.auth?.user);
const isMember = computed(() => {
    const roles = authUser.value?.roles || [];
    const roleNames = Array.isArray(roles)
        ? roles.map((r) => (typeof r === "string" ? r : r?.name || ""))
        : [];
    const hasMemberRole = roleNames.includes("member");
    const hasStaffRole = roleNames.some((r) =>
        ["admin", "super-admin", "editor"].includes(r),
    );
    return hasMemberRole && !hasStaffRole;
});
const isAdminOrSuperAdmin = computed(() => {
    const roles = authUser.value?.roles || [];
    const roleNames = Array.isArray(roles)
        ? roles.map((r) => (typeof r === "string" ? r : r?.name || ""))
        : [];
    return roleNames.some((r) => ["admin", "super-admin"].includes(r));
});

const props = defineProps({
    id: { type: Number, default: null },
});

const isEdit = computed(() => Boolean(props.id));
const formRef = ref(null);
</script>

<template>
    <Head
        :title="
            (isEdit ? 'Edit Artikel' : 'Tambah Artikel') +
            ' — Indonesia Strategy Forum'
        "
    />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <CmsFormHeader
            back-href="/cms/artikel"
            :title="isEdit ? 'Edit Artikel' : 'Tambah Artikel Baru'"
            :subtitle="
                isEdit
                    ? `Mengubah data artikel #${props.id}`
                    : isMember
                      ? 'Tulis naskah artikel Anda untuk diajukan ke redaksi Indonesia Strategy Forum.'
                      : 'Isi formulir berikut untuk menerbitkan artikel baru.'
            "
            save-label="Simpan Artikel"
            :saving="Boolean(formRef?.saving)"
            @save="formRef?.submitForm()"
        />

        <ArtikelFormManager
            ref="formRef"
            :id="props.id"
            :is-member="isMember"
            :is-admin-or-super-admin="isAdminOrSuperAdmin"
            :auth-user="authUser"
            @saved="router.visit('/cms/artikel')"
        />
    </div>
</template>
