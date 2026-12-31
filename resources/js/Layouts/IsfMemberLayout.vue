<script setup>
/** Editorial member portal shell for /anggota. */
import { computed, onBeforeUnmount, onMounted, watch } from "vue";
import { useRoute } from "vue-router";
import IsfHeader from "@/Components/Isf/IsfHeader.vue";
import { IsfFooter } from "@/Components/Isf";
import { useMemberInteractions } from "@/Composables/useMemberInteractions";
import { useIsfSession } from "@/Composables/useIsfSession";

const route = useRoute();
const { isMember, isOnlyUser, isAdminOrSuperAdmin, ensureLoaded } = useMemberInteractions();
const { isLoggedIn } = useIsfSession();
const prioritasQuery = computed(() => route.query.prioritas);
const tabQuery = computed(() => String(route.query.tab || "").trim());

const MENU = computed(() => {
    const items = [
        {
            key: "aktifitas",
            label: "Aktifitas",
            to: { path: "/anggota" },
            isActive: () =>
                !tabQuery.value &&
                (isOnlyUser.value ||
                    (prioritasQuery.value !== "semua" &&
                        prioritasQuery.value !== "merah")),
        },
    ];

    if (!isOnlyUser.value) {
        items.push(
            {
                key: "prioritas-tinggi",
                label: "Prioritas Tinggi",
                to: { path: "/anggota", query: { prioritas: "merah" } },
                isActive: () => !tabQuery.value && prioritasQuery.value === "merah",
                highlight: true,
            },
            {
                key: "alerts",
                label: "Alerts",
                to: { path: "/anggota", query: { prioritas: "semua" } },
                isActive: () => !tabQuery.value && prioritasQuery.value === "semua",
            },
        );
    }

    if (isAdminOrSuperAdmin.value) {
        items.push({
            key: "artikel",
            label: "Buat Artikel",
            to: { path: "/anggota", query: { tab: "artikel" } },
            isActive: () => tabQuery.value === "artikel",
        });
    }

    if (isLoggedIn.value) {
        items.push({
            key: "profil",
            label: "Profile",
            to: { path: "/anggota", query: { tab: "profil" } },
            isActive: () => tabQuery.value === "profil",
        });
    }

    if (isMember.value && !isOnlyUser.value) {
        items.push({
            key: "simpan-suka",
            label: "Daftar Save & Like",
            to: { path: "/anggota", query: { tab: "simpan-suka" } },
            isActive: () => tabQuery.value === "simpan-suka",
        });
    }

    return items;
});
function itemClasses(item) {
    const active = item.isActive && item.isActive();
    return active
        ? "border-b-2 border-isf-red bg-white text-isf-red lg:border-b-0 lg:border-l-2 font-semibold"
        : "border-b-2 border-transparent bg-white text-neutral-800 hover:border-isf-red hover:text-isf-red lg:border-b-0 lg:border-l-2 font-semibold";
}
let previousTitle = "";
onMounted(() => {
    previousTitle = document.title;
    if (route.meta.title) document.title = route.meta.title;
    ensureLoaded();
});
watch(
    () => route.meta.title,
    (title) => {
        if (title && typeof document !== "undefined") document.title = title;
    },
);
onBeforeUnmount(() => {
    if (previousTitle) document.title = previousTitle;
});
</script>

<template>
    <div class="isf-theme flex min-h-screen flex-col bg-white text-neutral-900" style="overflow-anchor: none;">
        <a
            href="#konten-utama"
            class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:bg-isf-red focus:px-4 focus:py-2 focus:text-white"
            >Lewati ke konten utama</a
        >
        <!-- Reusable ISF Header with Edge-to-Edge full width -->
        <IsfHeader />

        <div
            class="isf-mobile-gutter mx-auto flex w-full max-w-[1920px] flex-1 flex-col gap-4 px-4 pt-2 pb-5 sm:gap-6 sm:px-6 sm:py-6 md:px-8 lg:flex-row xl:px-12"
        >
            <nav
                aria-label="Menu anggota"
                class="border-b border-neutral-300 lg:w-56 lg:shrink-0 lg:border-b-0 lg:border-r"
            >
                <ul
                    class="isf-no-scrollbar flex gap-2 overflow-x-auto overflow-y-hidden font-ui text-[14px] font-medium lg:flex-col lg:overflow-visible lg:pr-4"
                >
                    <li v-for="item in MENU" :key="item.key" class="shrink-0">
                        <span
                            v-if="item.disabled"
                            aria-disabled="true"
                            class="flex cursor-not-allowed items-center gap-1 whitespace-nowrap px-3 py-2 text-neutral-500"
                            >{{ item.label }}
                            <span class="text-xs">(segera)</span></span
                        >
                        <router-link
                            v-else
                            :to="item.to"
                            active-class=""
                            exact-active-class=""
                            :aria-current="item.isActive() ? 'page' : undefined"
                            :class="itemClasses(item)"
                            class="flex items-center whitespace-nowrap px-3 py-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2"
                            >{{ item.label }}</router-link
                        >
                    </li>
                </ul>
            </nav>
            <main
                id="konten-utama"
                tabindex="-1"
                class="min-w-0 flex-1 focus:outline-none"
            >
                <router-view />
            </main>
        </div>
        <IsfFooter />
    </div>
</template>
