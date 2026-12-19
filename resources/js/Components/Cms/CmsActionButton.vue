<script setup>
import { computed } from "vue";
import { Button, Tooltip } from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

const props = defineProps({
    icon: { type: String, required: true },
    label: { type: String, required: true },
    tone: { type: String, default: "neutral" }, // neutral | danger | success | warning | info
    iconSize: { type: Number, default: 14 },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(["click"]);

const toneClasses = computed(() => {
    switch (props.tone) {
        case "danger":
            return "text-red-500 border-red-500/30 hover:bg-red-500/10 hover:text-red-600 hover:border-red-500";
        case "success":
            return "text-emerald-600 border-emerald-500/30 hover:bg-emerald-500/10 hover:text-emerald-700 hover:border-emerald-500";
        case "warning":
            return "text-amber-600 border-amber-500/30 hover:bg-amber-500/10 hover:text-amber-700 hover:border-amber-500";
        case "info":
            return "text-blue-600 border-blue-500/30 hover:bg-blue-500/10 hover:text-blue-700 hover:border-blue-500";
        default:
            return "text-foreground hover:bg-red-500/10 hover:text-red-600 hover:border-red-500";
    }
});
</script>

<template>
    <Tooltip :content="label">
        <Button
            type="button"
            variant="outline"
            size="icon"
            :disabled="disabled || loading"
            :aria-label="label"
            :class="['h-8 w-8 p-0 shrink-0 cursor-pointer transition-colors', toneClasses]"
            @click="emit('click', $event)"
        >
            <IconComponent
                :name="loading ? 'Refresh' : icon"
                :size="iconSize"
                :class="loading ? 'animate-spin' : ''"
            />
        </Button>
    </Tooltip>
</template>
