<script setup>
/**
 * CardSaveLikeActions — Tombol CTA Simpan (Save) dan Sukai (Like)
 * pada card Artikel, Sosok, dan Survei khusus untuk pengguna dengan role Member.
 */
import { computed, onMounted, ref } from "vue";
import {
    IconBookmark,
    IconBookmarkFilled,
    IconHeart,
    IconHeartFilled,
} from "@tabler/icons-vue";
import {
    extractSlugFromPath,
    normalizeNumericId,
    useMemberInteractions,
} from "@/Composables/useMemberInteractions";

const props = defineProps({
    itemType: {
        type: String,
        required: true,
        validator: (v) => ["artikel", "sosok", "survei"].includes(v),
    },
    itemId: {
        type: [Number, String],
        default: null,
    },
    itemSlug: {
        type: String,
        default: "",
    },
    itemTo: {
        type: String,
        default: "",
    },
    size: {
        type: String,
        default: "xs", // xs | sm
    },
    variant: {
        type: String,
        default: "light", // light | dark
    },
    showLabels: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["toggled"]);

const { canSaveLike, ensureLoaded, isSaved, isLiked, toggle } =
    useMemberInteractions();

const busyAction = ref("");

const resolvedSlug = computed(() => {
    if (props.itemSlug) return String(props.itemSlug).trim();
    if (props.itemTo && isContentPath(props.itemTo)) {
        return extractSlugFromPath(props.itemTo);
    }
    return "";
});

function isContentPath(path) {
    const clean = String(path || "").trim();
    if (!clean || clean === "#" || clean === "/beranda") return false;
    return (
        clean.startsWith("/artikel/") ||
        clean.startsWith("/sosok/") ||
        clean.startsWith("/survei/")
    );
}

const hasValidTarget = computed(() => {
    const numId = normalizeNumericId(props.itemId);
    if (numId) return true;
    return Boolean(resolvedSlug.value);
});

const canRender = computed(() => canSaveLike.value && hasValidTarget.value);

const saved = computed(() =>
    isSaved(props.itemType, props.itemId, resolvedSlug.value),
);
const liked = computed(() =>
    isLiked(props.itemType, props.itemId, resolvedSlug.value),
);

const iconSizeClass = computed(() =>
    props.size === "sm" ? "w-4 h-4" : "w-3.5 h-3.5",
);

const baseBtnClass = computed(() => {
    const pad = props.showLabels
        ? "px-2 py-1 text-[11px] font-ui font-semibold rounded border"
        : props.size === "sm"
          ? "p-1.5 rounded border"
          : "p-1 rounded border";
    return `inline-flex items-center gap-1 transition-colors cursor-pointer disabled:opacity-60 ${pad}`;
});

async function handleAction(actionType) {
    if (busyAction.value) return;
    busyAction.value = actionType;
    try {
        const res = await toggle({
            itemType: props.itemType,
            actionType,
            itemId: props.itemId,
            itemSlug: resolvedSlug.value,
        });
        emit("toggled", res);
    } catch {
        // Notifikasi error ditangani oleh composable
    } finally {
        busyAction.value = "";
    }
}

onMounted(() => {
    ensureLoaded();
});
</script>

<template>
    <div
        v-if="canRender"
        class="inline-flex items-center gap-1 shrink-0"
        @click.stop
    >
        <button
            type="button"
            :disabled="busyAction !== ''"
            :aria-pressed="liked"
            :title="liked ? 'Batal sukai' : 'Sukai'"
            :aria-label="liked ? 'Batal sukai' : 'Sukai'"
            :class="[
                baseBtnClass,
                liked
                    ? 'bg-red-50 border-red-200 text-isf-red dark:bg-red-950/50 dark:border-red-800'
                    : variant === 'dark'
                      ? 'bg-neutral-900/70 border-neutral-700 text-neutral-300 hover:text-red-400 hover:border-red-500/50'
                      : 'bg-white border-neutral-200 text-neutral-500 hover:text-isf-red hover:border-red-200 dark:bg-neutral-900 dark:border-neutral-700',
            ]"
            @click.stop.prevent="handleAction('like')"
        >
            <IconHeartFilled v-if="liked" :class="iconSizeClass" />
            <IconHeart v-else :class="iconSizeClass" />
            <span v-if="showLabels">{{ liked ? "Disukai" : "Sukai" }}</span>
        </button>

        <button
            type="button"
            :disabled="busyAction !== ''"
            :aria-pressed="saved"
            :title="saved ? 'Hapus dari tersimpan' : 'Simpan'"
            :aria-label="saved ? 'Hapus dari tersimpan' : 'Simpan'"
            :class="[
                baseBtnClass,
                saved
                    ? 'bg-[#0B1220] border-[#0B1220] text-white dark:bg-amber-500/20 dark:border-amber-500/50 dark:text-amber-300'
                    : variant === 'dark'
                      ? 'bg-neutral-900/70 border-neutral-700 text-neutral-300 hover:text-white hover:border-neutral-500'
                      : 'bg-white border-neutral-200 text-neutral-500 hover:text-[#0B1220] hover:border-neutral-400 dark:bg-neutral-900 dark:border-neutral-700 dark:hover:text-white',
            ]"
            @click.stop.prevent="handleAction('save')"
        >
            <IconBookmarkFilled v-if="saved" :class="iconSizeClass" />
            <IconBookmark v-else :class="iconSizeClass" />
            <span v-if="showLabels">{{ saved ? "Tersimpan" : "Simpan" }}</span>
        </button>
    </div>
</template>
