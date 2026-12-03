<script setup>
/**
 * SectionHeadingSkeleton — Skeleton placeholder selaras SectionHeading.vue:
 * lingkaran merah berlubang di kiri, bilah judul di sampingnya, dan optional
 * bilah eyebrow di samping (bukan bertumpuk di atas).
 */
defineProps({
    isDark: {
        type: Boolean,
        default: false,
    },
    withEyebrow: {
        type: Boolean,
        default: true,
    },
    titleWidth: {
        type: String,
        default: "w-44 sm:w-56",
    },
    eyebrowWidth: {
        type: String,
        default: "w-24 sm:w-32",
    },
    class: {
        type: String,
        default: "",
    },
});
</script>

<template>
    <div
        :class="[
            'isf-col-head isf-col-head--section justify-between text-left border-b',
            isDark ? 'border-white/10' : 'border-neutral-200',
            $props.class,
        ]"
    >
        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5">
            <div class="flex items-center gap-2.5">
                <div class="isf-dot-outline" aria-hidden="true"></div>
                <div
                    :class="[
                        'h-5 sm:h-6 rounded',
                        titleWidth,
                        isDark ? 'bg-neutral-700' : 'bg-neutral-300',
                    ]"
                ></div>
            </div>
            <div
                v-if="withEyebrow"
                :class="[
                    'h-3 rounded',
                    eyebrowWidth,
                    isDark ? 'bg-neutral-800' : 'bg-neutral-200',
                ]"
            ></div>
        </div>
        <div v-if="$slots.action" class="flex shrink-0 items-center gap-2">
            <slot name="action" />
        </div>
    </div>
</template>
