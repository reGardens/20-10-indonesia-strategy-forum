<script setup>
import { computed } from "vue";
import Dialog from "./Dialog.vue";
import DialogContent from "./DialogContent.vue";
import DialogHeader from "./DialogHeader.vue";
import DialogTitle from "./DialogTitle.vue";
import DialogDescription from "./DialogDescription.vue";
import DialogFooter from "./DialogFooter.vue";
import { cn } from "@/lib/utils";

/**
 * Komponen Modal global reusable berbasis shadcn Dialog.
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: "" },
    description: { type: String, default: "" },
    contentClass: { type: String, default: "" },
    maxWidth: { type: String, default: "" },
});

const emit = defineEmits(["update:open"]);

const mergedContentClass = computed(() =>
    cn("max-h-[90vh] overflow-y-auto", props.contentClass || props.maxWidth || "sm:max-w-md"),
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="mergedContentClass">
            <DialogHeader v-if="title || description || $slots.header">
                <slot name="header">
                    <DialogTitle v-if="title" class="text-base font-bold">
                        {{ title }}
                    </DialogTitle>
                    <DialogDescription v-if="description" class="text-xs text-muted-foreground">
                        {{ description }}
                    </DialogDescription>
                </slot>
            </DialogHeader>

            <slot />

            <DialogFooter v-if="$slots.footer" class="gap-2 pt-2">
                <slot name="footer" />
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
