<script setup>
import { computed } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import { useCmsPagination } from "@/Composables/useCmsPagination";
import { useFeaturePermission } from "@/Composables/useFeaturePermission";
import ArtikelTableManager from "@/Components/Cms/Artikel/ArtikelTableManager.vue";

defineOptions({ layout: CmsLayout });

const { canCreate, canEdit, canDelete } = useFeaturePermission("artikel");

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

const page = useCmsPagination("/cms/artikel");
</script>

<template>
    <Head title="Kelola Artikel — Indonesia Strategy Forum" />

    <ArtikelTableManager
        :page="page"
        :is-member="isMember"
        :is-admin-or-super-admin="isAdminOrSuperAdmin"
        :can-create="canCreate"
        :can-edit="canEdit"
        :can-delete="canDelete"
        @update:page="page = $event"
        @create="router.visit('/cms/artikel/create')"
        @edit="(item) => router.visit(`/cms/artikel/${item.id}/edit`)"
        @detail="(item) => router.visit(`/cms/artikel/${item.id}`)"
    />
</template>
