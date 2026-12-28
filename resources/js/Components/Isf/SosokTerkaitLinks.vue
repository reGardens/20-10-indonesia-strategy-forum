<script setup>
/**
 * SosokTerkaitLinks — Komponen global ringkas untuk menampilkan tautan profil "Sosok Terkait"
 * pada kartu artikel landing page dan halaman detail artikel (/sosok/[slug]).
 *
 * mode="inline" : label + chip nama tokoh langsung (desktop card & detail artikel)
 * mode="icon"   : tombol icon saja yang menampilkan popover/tooltip daftar tokoh saat diklik (mobile card)
 */
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import IsfLink from "./IsfLink.vue";

const props = defineProps({
    items: {
        type: Array,
        default: () => [],
    },
    /** 'card' | 'compact' | 'detail' | 'dark' */
    variant: {
        type: String,
        default: "card",
    },
    /** 'inline' | 'icon' */
    mode: {
        type: String,
        default: "inline",
    },
    maxItems: {
        type: Number,
        default: 2,
    },
    showLabel: {
        type: Boolean,
        default: true,
    },
});

const containerRef = ref(null);
const popoverOpen = ref(false);

const normalizedItems = computed(() => {
    if (!Array.isArray(props.items)) return [];
    return props.items
        .filter((item) => item && (item.slug || item.to) && item.name)
        .map((item) => ({
            id: item.id || item.slug,
            name: String(item.name).trim(),
            slug: item.slug,
            position: item.position || "",
            to: item.to || `/sosok/${item.slug}`,
        }));
});

const visibleItems = computed(() => {
    if (props.maxItems <= 0 || props.variant === "detail") {
        return normalizedItems.value;
    }
    return normalizedItems.value.slice(0, props.maxItems);
});

const remainingCount = computed(() => {
    const shown = visibleItems.value.length;
    const total = normalizedItems.value.length;
    return total > shown ? total - shown : 0;
});

const isDark = computed(() => props.variant === "dark");
const isCompact = computed(() => props.variant === "compact");
const isDetail = computed(() => props.variant === "detail");
const isIconMode = computed(() => props.mode === "icon");

function togglePopover() {
    popoverOpen.value = !popoverOpen.value;
}

function closePopover() {
    popoverOpen.value = false;
}

function onDocumentPointerDown(event) {
    if (!popoverOpen.value) return;
    if (containerRef.value && !containerRef.value.contains(event.target)) {
        popoverOpen.value = false;
    }
}

function onDocumentKeyDown(event) {
    if (event.key === "Escape" && popoverOpen.value) {
        popoverOpen.value = false;
    }
}

onMounted(() => {
    if (typeof document !== "undefined") {
        document.addEventListener("pointerdown", onDocumentPointerDown);
        document.addEventListener("keydown", onDocumentKeyDown);
    }
});

onBeforeUnmount(() => {
    if (typeof document !== "undefined") {
        document.removeEventListener("pointerdown", onDocumentPointerDown);
        document.removeEventListener("keydown", onDocumentKeyDown);
    }
});
</script>

<template>
    <div
        v-if="normalizedItems.length > 0 && isIconMode"
        ref="containerRef"
        class="relative inline-flex items-center font-ui"
        data-testid="sosok-terkait-icon-trigger"
    >
        <button
            type="button"
            @click.prevent.stop="togglePopover"
            :aria-expanded="popoverOpen ? 'true' : 'false'"
            aria-label="Lihat Sosok Terkait"
            title="Sosok Terkait"
            :class="[
                'inline-flex items-center justify-center w-5 h-5 rounded-full border transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red',
                popoverOpen
                    ? 'bg-isf-red border-isf-red text-white'
                    : isDark
                      ? 'bg-white/15 border-white/25 text-white hover:bg-isf-red hover:border-isf-red'
                      : 'bg-neutral-100 border-neutral-200 text-isf-red hover:bg-isf-red/10 hover:border-isf-red/40',
            ]"
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                class="w-2.5 h-2.5"
                aria-hidden="true"
            >
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
            </svg>
        </button>

        <div
            v-if="popoverOpen"
            role="dialog"
            aria-label="Daftar Sosok Terkait"
            data-testid="sosok-terkait-tooltip"
            @click.stop
            class="absolute right-0 bottom-full mb-1.5 z-30 w-56 max-w-[calc(100vw-2rem)] rounded-md border border-neutral-300 bg-white text-neutral-900 shadow-lg p-2 text-left"
        >
            <div class="flex items-center justify-between gap-2 pb-1 mb-1 border-b border-neutral-100">
                <span class="text-[10px] font-bold uppercase tracking-wider text-isf-red">
                    Sosok Terkait ({{ normalizedItems.length }})
                </span>
                <button
                    type="button"
                    @click.prevent.stop="closePopover"
                    aria-label="Tutup daftar sosok terkait"
                    class="text-neutral-400 hover:text-neutral-700 text-xs leading-none px-1 cursor-pointer"
                >
                    ×
                </button>
            </div>
            <ul class="max-h-44 overflow-y-auto divide-y divide-neutral-100">
                <li
                    v-for="tokoh in normalizedItems"
                    :key="tokoh.slug || tokoh.id"
                >
                    <IsfLink
                        :to="tokoh.to"
                        @click="closePopover"
                        class="block py-1.5 px-1 rounded hover:bg-neutral-50 transition-colors group/pop"
                    >
                        <span class="block text-xs font-semibold text-neutral-900 group-hover/pop:text-isf-red truncate">
                            {{ tokoh.name }}
                        </span>
                        <span
                            v-if="tokoh.position"
                            class="block text-[10px] text-neutral-500 truncate"
                        >
                            {{ tokoh.position }}
                        </span>
                    </IsfLink>
                </li>
            </ul>
        </div>
    </div>

    <div
        v-else-if="visibleItems.length > 0"
        data-testid="sosok-terkait-links"
        :class="[
            'flex flex-wrap items-center gap-x-1.5 gap-y-1 font-ui',
            isDetail ? 'gap-x-2 gap-y-1.5 py-2.5 border-b border-neutral-200' : '',
        ]"
    >
        <span
            :class="[
                'font-bold uppercase tracking-wider shrink-0 inline-flex items-center gap-1',
                isCompact
                    ? 'text-[9px] text-neutral-500'
                    : isDark
                      ? 'text-[10px] text-neutral-300'
                      : isDetail
                        ? 'text-[11px] text-neutral-600'
                        : 'text-[10px] text-neutral-500',
            ]"
            :title="!showLabel ? 'Sosok Terkait' : undefined"
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                :class="[isCompact || isDark ? 'w-3 h-3' : 'w-3 h-3', 'text-isf-red shrink-0']"
                aria-hidden="true"
            >
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
            </svg>
            <span v-if="showLabel">Sosok Terkait:</span>
        </span>

        <IsfLink
            v-for="tokoh in visibleItems"
            :key="tokoh.slug || tokoh.id"
            :to="tokoh.to"
            @click.stop
            :title="tokoh.position ? `${tokoh.name} — ${tokoh.position}` : tokoh.name"
            :class="[
                'inline-flex items-center max-w-full transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red',
                isDetail
                    ? 'px-2.5 py-1 rounded border border-neutral-300 bg-neutral-50 hover:bg-isf-red hover:border-isf-red hover:text-white text-xs font-semibold text-neutral-800'
                    : isDark
                      ? 'px-1.5 py-0.5 rounded bg-white/10 hover:bg-isf-red border border-white/15 hover:border-isf-red text-[10px] font-semibold text-white'
                      : isCompact
                        ? 'px-1.5 py-0.5 rounded bg-neutral-100 hover:bg-isf-red/10 border border-neutral-200 hover:border-isf-red/40 text-[10px] font-semibold text-neutral-800 hover:text-isf-red'
                        : 'px-2 py-0.5 rounded bg-neutral-100 hover:bg-isf-red/10 border border-neutral-200 hover:border-isf-red/40 text-[11px] font-semibold text-neutral-800 hover:text-isf-red',
            ]"
        >
            <span class="truncate max-w-[180px]">{{ tokoh.name }}</span>
        </IsfLink>

        <span
            v-if="remainingCount > 0"
            :class="[
                'font-semibold',
                isDark ? 'text-[10px] text-neutral-300' : 'text-[10px] text-neutral-500',
            ]"
        >
            +{{ remainingCount }} lainnya
        </span>
    </div>
</template>
