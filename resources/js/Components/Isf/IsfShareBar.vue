<script setup>
/**
 * IsfShareBar — tombol Salin Tautan untuk halaman detail publik ISF.
 * Tautan yang dibagikan = URL halaman saat ini.
 */
import { onBeforeUnmount, ref } from "vue";
import { IconCheck, IconCopy } from "@tabler/icons-vue";

defineProps({
    // Judul konten (dipertahankan untuk kompatibilitas pemanggil).
    title: {
        type: String,
        default: "",
    },
    label: {
        type: String,
        default: "Bagikan",
    },
});

const btnClass =
    "inline-flex min-h-9 items-center gap-1.5 border border-neutral-300 bg-white px-3 py-1.5 font-ui text-[12px] font-bold uppercase tracking-[0.08em] text-neutral-800 transition-colors hover:border-isf-red hover:text-isf-red focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red focus-visible:ring-offset-2 cursor-pointer";

const copied = ref(false);
let timer = null;

function pageUrl() {
    return typeof window !== "undefined" ? window.location.href : "";
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(pageUrl());
        copied.value = true;
        clearTimeout(timer);
        timer = setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        copied.value = false;
    }
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2 sm:flex-nowrap"
        role="group"
        :aria-label="label"
    >
        <button type="button" :class="btnClass" @click="copyLink">
            <IconCheck
                v-if="copied"
                class="h-4 w-4 text-isf-red"
                aria-hidden="true"
            />
            <IconCopy v-else class="h-4 w-4" aria-hidden="true" />
            {{ copied ? "Tersalin" : "Salin Tautan" }}
        </button>
        <span class="sr-only" role="status">{{
            copied ? "Tautan tersalin" : ""
        }}</span>
    </div>
</template>
