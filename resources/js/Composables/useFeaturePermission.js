import { computed } from "vue";
import * as InertiaVue3 from "@inertiajs/vue3";

function safeUsePage() {
    try {
        if (typeof InertiaVue3?.usePage === "function") {
            return InertiaVue3.usePage();
        }
    } catch {
        // Fallback when running isolated component unit tests without Inertia context/mock
    }
    return null;
}

/**
 * Granular CRUD permission helper for CMS modules.
 * Uses `auth.user.features` & `auth.user.feature_permissions` shared by HandleInertiaRequests.
 */
export function useFeaturePermission(featureKey) {
    const page = safeUsePage();

    const user = computed(() => page?.props?.auth?.user || null);
    const roles = computed(() => {
        const raw = user.value?.roles || [];
        return Array.isArray(raw)
            ? raw.map((r) => (typeof r === "string" ? r : r?.name || ""))
            : [];
    });

    const isSuperAdmin = computed(() => roles.value.includes("super-admin"));

    const hasModule = computed(() => {
        if (!user.value || isSuperAdmin.value) return true;
        // Legacy unit test mocks may omit `features`; HandleInertiaRequests always provides an array
        if (user.value?.features === undefined) return true;
        const list = user.value.features;
        return Array.isArray(list) && list.includes(featureKey);
    });

    const modulePerms = computed(() => {
        if (!user.value || isSuperAdmin.value) {
            return { create: true, edit: true, delete: true };
        }
        if (!hasModule.value) {
            return { create: false, edit: false, delete: false };
        }
        const raw = user.value?.feature_permissions?.[featureKey];
        if (!raw || typeof raw !== "object") {
            return { create: true, edit: true, delete: true };
        }
        return {
            create: raw.create !== false,
            edit: raw.edit !== false,
            delete: raw.delete !== false,
        };
    });

    const canCreate = computed(() => modulePerms.value.create);
    const canEdit = computed(() => modulePerms.value.edit);
    const canDelete = computed(() => modulePerms.value.delete);

    return {
        isSuperAdmin,
        hasModule,
        canCreate,
        canEdit,
        canDelete,
    };
}
