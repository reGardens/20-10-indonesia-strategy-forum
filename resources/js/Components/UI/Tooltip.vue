<script setup>
import { ref, nextTick, onBeforeUnmount } from "vue";

/**
 * Tooltip global berbasis Teleport agar tidak terpotong oleh overflow-x-auto atau kolom sticky tabel.
 */
const props = defineProps({
    content: { type: String, default: "" },
    side: { type: String, default: "top" },
});

const triggerRef = ref(null);
const visible = ref(false);
const pos = ref({ top: 0, left: 0 });

function updatePosition() {
    const el = triggerRef.value;
    if (!el || typeof el.getBoundingClientRect !== "function") return;
    const rect = el.getBoundingClientRect();
    const centerX = rect.left + rect.width / 2;
    const topY = props.side === "bottom" ? rect.bottom + 8 : rect.top - 8;
    pos.value = { top: topY, left: centerX };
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
            role="tooltip"
            :style="{
                position: 'fixed',
                top: `${pos.top}px`,
                left: `${pos.left}px`,
                transform: side === 'bottom' ? 'translate(-50%, 0)' : 'translate(-50%, -100%)',
                zIndex: 9999,
            }"
            class="pointer-events-none select-none rounded-md bg-popover px-2.5 py-1 text-[11px] font-medium text-popover-foreground border border-border shadow-md whitespace-nowrap"
        >
            {{ content }}
        </div>
    </Teleport>
</template>
