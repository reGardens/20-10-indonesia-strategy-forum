<script setup>
import { computed } from "vue";
import { SelectContent, SelectPortal, SelectViewport } from "radix-vue";
import { cn } from "@/lib/utils";

const props = defineProps({
    class: {
        type: String,
        default: "",
    },
    position: {
        type: String,
        default: "popper",
    },
    bodyLock: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["viewport-scroll"]);

const classes = computed(() =>
    cn(
        "relative z-50 max-h-72 min-w-[8rem] overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:-translate-x-1 data-[side=right]:translate-x-1 data-[side=top]:-translate-y-1",
        props.position === "popper" &&
            "data-[side=bottom]:translate-y-1 data-[side=left]:-translate-x-1 data-[side=right]:translate-x-1 data-[side=top]:-translate-y-1",
        props.class,
    ),
);

const viewportClasses = computed(() =>
    cn(
        "p-1 max-h-72 overflow-y-auto",
        props.position === "popper" &&
            "w-full min-w-[var(--radix-select-trigger-width)]",
    ),
);
</script>

<template>
    <SelectPortal>
        <SelectContent :class="classes" :position="position" :body-lock="bodyLock">
            <SelectViewport
                :class="viewportClasses"
                @scroll="emit('viewport-scroll', $event)"
            >
                <slot />
            </SelectViewport>
        </SelectContent>
    </SelectPortal>
</template>
