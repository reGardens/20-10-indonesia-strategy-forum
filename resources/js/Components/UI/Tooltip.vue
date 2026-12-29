<script setup>
import { ref, nextTick, onBeforeUnmount } from "vue";

/**
 * Tooltip global berbasis Teleport agar tidak terpotong oleh overflow-x-auto, kolom sticky tabel, atau tepi layar.
 */
const props = defineProps({
    content: { type: String, default: "" },
    side: { type: String, default: "top" },
});

const triggerRef = ref(null);
const tooltipRef = ref(null);
const visible = ref(false);
const pos = ref({ top: 0, left: 0, placedBottom: false });

function updatePosition() {
    const el = triggerRef.value;
    if (!el || typeof el.getBoundingClientRect !== "function") return;
    const rect = el.getBoundingClientRect();
    const tipRect = tooltipRef.value?.getBoundingClientRect?.();
    const tipWidth = tipRect?.width || 0;
    const tipHeight = tipRect?.height || 0;
    const viewportW = typeof window !== "undefined" ? window.innerWidth : 1280;
    const viewportH = typeof window !== "undefined" ? window.innerHeight : 720;
    const pad = 12;

    let leftPx = rect.left + rect.width / 2 - tipWidth / 2;
    if (tipWidth > 0) {
        leftPx = Math.max(pad, Math.min(leftPx, viewportW - tipWidth - pad));
    }

    let placedBottom = props.side === "bottom";
    if (!placedBottom && tipHeight > 0 && rect.top - tipHeight - 8 < pad && rect.bottom + tipHeight + 8 <= viewportH - pad) {
        placedBottom = true;
    }

    const topPx = placedBottom
        ? rect.bottom + 8
        : (tipHeight > 0 ? Math.max(pad, rect.top - tipHeight - 8) : rect.top - 8);

    pos.value = { top: topPx, left: leftPx, placedBottom, hasMeasuredHeight: tipHeight > 0 };
}

async function show() {
    if (!props.content) return;
    visible.value = true;
    await nextTick();
    updatePosition();
}

function hide() {
    visible.value = false;
}

onBeforeUnmount(hide);
</script>

<template>
    <span
        ref="triggerRef"
        class="inline-flex"
        @mouseenter="show"
        @mouseleave="hide"
        @focusin="show"
        @focusout="hide"
    >
        <slot />
    </span>
    <Teleport to="body">
        <div
            v-if="visible && content"
            ref="tooltipRef"
            role="tooltip"
            :style="{
                position: 'fixed',
                top: `${pos.top}px`,
                left: `${pos.left}px`,
                transform: !pos.placedBottom && !pos.hasMeasuredHeight ? 'translateY(-100%)' : 'none',
                zIndex: 9999,
            }"
            class="pointer-events-none select-none max-w-[min(20rem,calc(100vw-1.5rem))] whitespace-normal break-words text-left leading-snug rounded-md bg-popover px-2.5 py-1.5 text-[11px] font-medium text-popover-foreground border border-border shadow-md"
        >
            {{ content }}
        </div>
    </Teleport>
</template>
