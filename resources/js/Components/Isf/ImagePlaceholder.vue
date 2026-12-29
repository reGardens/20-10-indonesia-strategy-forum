<script setup>
/**
 * ImagePlaceholder — shows the image when `src` is set (alt = label), otherwise a
 * neutral placeholder box exposed to assistive tech as an image with a descriptive label.
 */
import { computed, ref, watch } from "vue";
import { IconPhoto } from "@tabler/icons-vue";
import { cn } from "@/lib/utils";

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    // Optional image URL (CMS field); placeholder is shown when empty
    src: {
        type: String,
        default: "",
    },
    aspect: {
        type: String,
        default: "video",
        validator: (value) =>
            [
                "video",
                "news",
                "square",
                "portrait",
                "photo",
                "card",
                "banner",
                "reel",
            ].includes(value),
    },
    // Bare: icon only (no visible caption), for thumbnails and story images.
    bare: {
        type: Boolean,
        default: false,
    },
    priority: {
        type: Boolean,
        default: false,
    },
    fill: {
        type: Boolean,
        default: false,
    },
    hoverZoom: {
        type: Boolean,
        default: true,
    },
    fit: {
        type: String,
        default: "cover",
        validator: (value) => ["cover", "contain"].includes(value),
    },
    class: {
        type: String,
        default: "",
    },
});

const imageFailed = ref(false);
watch(
    () => props.src,
    () => {
        imageFailed.value = false;
    },
);

const ASPECTS = {
    video: "aspect-video",
    news: "aspect-[16/10]",
    square: "aspect-square",
    portrait: "aspect-[3/4]",
    photo: "aspect-[3/2]",
    card: "aspect-[4/3]",
    banner: "aspect-[21/9]",
    reel: "aspect-[9/16]",
};

const MOTION_CLASS_RE = /(?:^|:)(?:scale-|transition|duration-|ease-)/;

const splitClasses = computed(() => {
    const tokens = String(props.class || "")
        .split(/\s+/)
        .filter(Boolean);
    const wrapper = [];
    const img = [];
    for (const token of tokens) {
        if (MOTION_CLASS_RE.test(token)) {
            img.push(token);
        } else {
            wrapper.push(token);
        }
    }
    return {
        wrapper: wrapper.join(" "),
        img: img.join(" "),
    };
});

// Wrapper selalu block + w-full + max-w-full + overflow-hidden + aspect box agar gambar
// mengisi penuh tanpa selisih background dan scale hover selalu ter-klip di dalam parent.
const wrapperClasses = computed(() =>
    cn(
        "isf-image-placeholder relative block w-full max-w-full overflow-hidden",
        props.fill ? "h-full" : ASPECTS[props.aspect] || ASPECTS.video,
        splitClasses.value.wrapper,
    ),
);

const boxClasses = computed(() =>
    cn(
        "flex w-full flex-col items-center justify-center gap-2 bg-neutral-200 text-center text-neutral-500",
        props.bare ? "p-2" : "p-4",
        props.fill ? "h-full" : ASPECTS[props.aspect] || ASPECTS.video,
    ),
);

const imageClasses = computed(() =>
    cn(
        "block h-full w-full max-w-full transition-transform duration-500 ease-out",
        props.fit === "contain" ? "object-contain" : "object-cover",
        props.fill ? "" : ASPECTS[props.aspect] || ASPECTS.video,
        splitClasses.value.img ||
            (props.hoverZoom && props.fit !== "contain"
                ? "group-hover:scale-105"
                : ""),
    ),
);
</script>

<template>
    <div :class="wrapperClasses">
        <img
            v-if="src && !imageFailed"
            :src="src"
            :alt="label"
            :class="imageClasses"
            :loading="priority ? 'eager' : 'lazy'"
            :fetchpriority="priority ? 'high' : 'auto'"
            decoding="async"
            @error="imageFailed = true"
        />
        <div v-else role="img" :aria-label="label" :class="boxClasses">
            <IconPhoto
                :class="bare ? 'h-5 w-5' : 'h-8 w-8'"
                aria-hidden="true"
                stroke-width="1.5"
            />
            <span
                v-if="!bare"
                class="text-xs leading-snug"
                aria-hidden="true"
                >{{ label }}</span
            >
        </div>
    </div>
</template>
