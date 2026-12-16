<script setup>
import { useI18n } from "@/Composables/useI18n";
import { useDarkMode } from "@/Composables/useDarkMode";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";
import IsfLogo from "@/Components/Isf/IsfLogo.vue";

const { locale, toggleLocale } = useI18n();
const { isDark, toggleDarkMode } = useDarkMode();
</script>

<template>
    <div class="min-h-screen flex">
        <!-- Left Panel — Branding (ISF navy + logo) -->
        <div
            class="hidden lg:flex lg:w-1/2 bg-isf-navy relative items-center justify-center overflow-hidden"
        >
            <div
                class="absolute top-0 left-0 w-72 h-72 bg-isf-red/10 rounded-full -translate-x-1/2 -translate-y-1/2"
            />
            <div
                class="absolute bottom-0 right-0 w-96 h-96 bg-isf-panel rounded-full translate-x-1/3 translate-y-1/3"
            />

            <div class="relative z-10 text-center text-isf-white px-8">
                <IsfLogo
                    size="xl"
                    class="mb-6 h-40 w-40 rounded-2xl shadow-xl"
                />
                <h1 class="text-3xl font-bold mb-3">
                    Indonesia Strategy Forum
                </h1>
                <p
                    class="text-isf-silver text-sm max-w-xs mx-auto leading-relaxed"
                >
                    Kelola konten publik, portal anggota, dan pengguna dari satu
                    dashboard.
                </p>
            </div>
        </div>

        <!-- Right Panel — Auth Form -->
        <div
            class="w-full lg:w-1/2 flex items-center justify-center bg-background relative px-6 py-12"
        >
            <!-- Top right: language & dark mode toggle -->
            <div class="absolute top-4 right-4 flex items-center gap-2">
                <button
                    type="button"
                    @click="toggleLocale"
                    class="px-3 py-1.5 rounded-lg text-xs font-medium border border-border hover:bg-accent transition-colors uppercase cursor-pointer"
                >
                    {{ locale === "id" ? "EN" : "ID" }}
                </button>
                <button
                    type="button"
                    @click="toggleDarkMode"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-border hover:bg-accent transition-colors cursor-pointer"
                >
                    <IconComponent
                        v-if="isDark"
                        name="Sun"
                        class="h-3.5 w-3.5"
                    />
                    <IconComponent v-else name="Moon" class="h-3.5 w-3.5" />
                    <span>{{ isDark ? "Light Mode" : "Dark Mode" }}</span>
                </button>
            </div>

            <div class="w-full max-w-sm">
                <!-- Mobile logo (shown on small screens) -->
                <div class="lg:hidden text-center mb-8">
                    <IsfLogo size="lg" class="mb-3 shadow-lg" />
                </div>

                <slot />
            </div>
        </div>
    </div>
</template>
