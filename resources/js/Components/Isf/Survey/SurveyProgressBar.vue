<script setup>
import { computed } from 'vue'
import { IconClock, IconCheck, IconCloudCheck } from '@tabler/icons-vue'

const props = defineProps({
  currentStep: {
    type: Number,
    default: 1,
  },
  totalSteps: {
    type: Number,
    default: 2,
  },
  estimatedMinutes: {
    type: Number,
    default: 5,
  },
  progress: {
    type: Number,
    default: 0,
  },
  isSaving: {
    type: Boolean,
    default: false,
  },
  lastSavedAt: {
    type: String,
    default: '',
  },
})

const clampedProgress = computed(() => {
  return Math.min(100, Math.max(0, props.progress))
})
</script>

<template>
  <div class="sticky top-14 sm:top-16 z-30 border border-neutral-300 border-t-2 border-t-isf-red dark:border-neutral-800 bg-white/95 dark:bg-neutral-900/95 backdrop-blur-md p-3.5 sm:p-4 shadow-md transition-all">
    <div class="flex flex-wrap items-center justify-between gap-2.5 text-sm">
      <div class="flex flex-wrap items-center gap-2 sm:gap-3">
        <span class="inline-flex items-center gap-1.5 rounded bg-neutral-100 dark:bg-neutral-800 border border-neutral-200 dark:border-neutral-700 px-2.5 py-1 font-ui text-xs font-semibold text-neutral-800 dark:text-neutral-200">
          <IconClock class="h-3.5 w-3.5 text-isf-red" />
          Estimasi: {{ estimatedMinutes }} Menit
        </span>
        <span class="inline-flex items-center rounded bg-isf-navy text-white px-2.5 py-1 font-ui text-xs font-bold tracking-wide">
          Langkah {{ currentStep }} dari {{ totalSteps }}
        </span>
        <span class="font-ui text-xs font-bold text-neutral-800 dark:text-neutral-200 tabular-nums">
          {{ clampedProgress }}%
        </span>
      </div>

      <!-- Indikator Auto-Save yang Mencolok -->
      <div class="flex items-center text-xs">
        <span
          v-if="isSaving"
          class="inline-flex items-center gap-1.5 rounded-full border border-amber-400 bg-amber-100 dark:bg-amber-950/60 px-3 py-1 font-ui font-bold text-amber-900 dark:text-amber-300 shadow-xs"
        >
          <span class="h-2 w-2 animate-ping rounded-full bg-amber-600"></span>
          Menyimpan otomatis...
        </span>
        <span
          v-else-if="lastSavedAt"
          class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400 bg-emerald-100 dark:bg-emerald-950/60 px-3 py-1 font-ui font-bold text-emerald-900 dark:text-emerald-300 shadow-xs"
        >
          <IconCheck class="h-3.5 w-3.5 text-emerald-700 dark:text-emerald-400 stroke-[2.5]" />
          Draf tersimpan otomatis ({{ lastSavedAt }})
        </span>
        <span
          v-else
          class="inline-flex items-center gap-1.5 rounded-full border border-blue-300 bg-blue-50 dark:bg-blue-950/50 dark:border-blue-800 px-3 py-1 font-ui font-bold text-blue-900 dark:text-blue-300 shadow-xs"
        >
          <IconCloudCheck class="h-3.5 w-3.5 text-blue-700 dark:text-blue-400" />
          Auto-save aktif
        </span>
      </div>
    </div>

    <!-- Progress Bar -->
    <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-neutral-100 dark:bg-neutral-800">
      <div
        class="h-full rounded-full bg-isf-red transition-all duration-300 ease-out"
        :style="{ width: `${clampedProgress}%` }"
      ></div>
    </div>
  </div>
</template>
