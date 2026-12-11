<script setup>
import { ref, computed, watch } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'radix-vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

/**
 * YearRangePicker — Komponen global Shadcn Popover untuk memilih rentang tahun / periode
 * (mis. "2020 - 2024" atau "2024 - Sekarang").
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, default: '' },
  placeholder: { type: String, default: 'Pilih rentang tahun...' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  class: { type: String, default: '' }
})

const emit = defineEmits(['update:modelValue', 'change'])

const open = ref(false)
const startYear = ref(null)
const endYear = ref(null)
const isOngoing = ref(false)

const currentRealYear = new Date().getFullYear()
const blockStart = ref(Math.floor(currentRealYear / 12) * 12)

function parseModelValue(val) {
  if (!val || typeof val !== 'string') {
    startYear.value = null
    endYear.value = null
    isOngoing.value = false
    return
  }
  const trimmed = val.trim()
  const ongoingMatch = trimmed.match(/^(\d{4})\s*[-–]\s*sekarang$/i)
  if (ongoingMatch) {
    startYear.value = Number(ongoingMatch[1])
    endYear.value = null
    isOngoing.value = true
    return
  }
  const rangeMatch = trimmed.match(/^(\d{4})\s*[-–]\s*(\d{4})$/)
  if (rangeMatch) {
    const a = Number(rangeMatch[1])
    const b = Number(rangeMatch[2])
    startYear.value = Math.min(a, b)
    endYear.value = Math.max(a, b)
    isOngoing.value = false
    return
  }
  const singleMatch = trimmed.match(/^(\d{4})$/)
  if (singleMatch) {
    startYear.value = Number(singleMatch[1])
    endYear.value = null
    isOngoing.value = false
    return
  }
  startYear.value = null
  endYear.value = null
  isOngoing.value = false
}

watch(
  () => props.modelValue,
  (val) => parseModelValue(val),
  { immediate: true }
)

watch(open, (isOpen) => {
  if (isOpen) {
    parseModelValue(props.modelValue)
    const anchor = startYear.value || currentRealYear
    blockStart.value = Math.floor(anchor / 12) * 12
  }
})

const yearGrid = computed(() => {
  const list = []
  for (let i = 0; i < 12; i++) {
    list.push(blockStart.value + i)
  }
  return list
})

const formattedPreview = computed(() => {
  if (!startYear.value) return ''
  if (isOngoing.value) return `${startYear.value} - Sekarang`
  if (endYear.value && endYear.value !== startYear.value) {
    return `${startYear.value} - ${endYear.value}`
  }
  return String(startYear.value)
})

function prevDecade() {
  blockStart.value -= 12
}

function nextDecade() {
  blockStart.value += 12
}

function emitValue(str) {
  emit('update:modelValue', str)
  emit('change', str)
}

function onSelectYear(year) {
  if (isOngoing.value) {
    startYear.value = year
    emitValue(`${year} - Sekarang`)
    return
  }

  if (!startYear.value || (startYear.value && endYear.value)) {
    startYear.value = year
    endYear.value = null
    return
  }

  if (year < startYear.value) {
    endYear.value = startYear.value
    startYear.value = year
  } else {
    endYear.value = year
  }
  emitValue(formattedPreview.value)
  open.value = false
}

function toggleOngoing(checked) {
  isOngoing.value = checked
  if (checked) {
    endYear.value = null
    if (!startYear.value) {
      startYear.value = currentRealYear
    }
    emitValue(`${startYear.value} - Sekarang`)
  } else if (startYear.value) {
    emitValue(String(startYear.value))
  }
}

function applyCurrentSelection() {
  if (!startYear.value) {
    open.value = false
    return
  }
  emitValue(formattedPreview.value)
  open.value = false
}

function clearSelection() {
  startYear.value = null
  endYear.value = null
  isOngoing.value = false
  emitValue('')
  open.value = false
}

function isInRange(year) {
  if (!startYear.value) return false
  if (isOngoing.value) return year >= startYear.value && year <= currentRealYear
  if (!endYear.value) return false
  return year > startYear.value && year < endYear.value
}
</script>

<template>
  <PopoverRoot v-model:open="open">
    <PopoverTrigger as-child>
      <button
        :id="id || undefined"
        type="button"
        :disabled="disabled"
        :class="[
          'flex h-8 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 text-xs text-left transition-colors focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer',
          props.class
        ]"
      >
        <span :class="modelValue ? 'text-foreground font-medium truncate' : 'text-muted-foreground truncate'">
          {{ modelValue || placeholder }}
        </span>
        <IconComponent name="Calendar" :size="14" class="text-muted-foreground shrink-0" />
      </button>
    </PopoverTrigger>

    <PopoverPortal>
      <PopoverContent
        align="start"
        :side-offset="6"
        class="z-[100] w-64 rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-xl outline-none"
      >
        <div class="flex items-center justify-between gap-1 mb-2.5">
          <button
            type="button"
            @click="prevDecade"
            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-background hover:bg-accent text-foreground transition-colors cursor-pointer"
            aria-label="Periode tahun sebelumnya"
          >
            <IconComponent name="ChevronLeft" :size="14" />
          </button>
          <span class="text-xs font-bold text-foreground tabular-nums">
            {{ blockStart }} – {{ blockStart + 11 }}
          </span>
          <button
            type="button"
            @click="nextDecade"
            class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-border bg-background hover:bg-accent text-foreground transition-colors cursor-pointer"
            aria-label="Periode tahun berikutnya"
          >
            <IconComponent name="ChevronRight" :size="14" />
          </button>
        </div>

        <div class="grid grid-cols-3 gap-1.5 mb-2.5">
          <button
            v-for="yr in yearGrid"
            :key="yr"
            type="button"
            @click="onSelectYear(yr)"
            :class="[
              'h-8 rounded-md text-xs font-medium tabular-nums transition-colors cursor-pointer',
              yr === startYear || yr === endYear
                ? 'bg-primary text-primary-foreground font-bold shadow-xs'
                : isInRange(yr)
                  ? 'bg-primary/15 text-primary font-semibold'
                  : 'text-foreground hover:bg-accent hover:text-accent-foreground'
            ]"
          >
            {{ yr }}
          </button>
        </div>

        <label class="flex items-center gap-2 py-1.5 px-1 rounded hover:bg-accent/50 cursor-pointer text-xs select-none border-t border-border pt-2">
          <input
            type="checkbox"
            :checked="isOngoing"
            @change="toggleOngoing($event.target.checked)"
            class="h-3.5 w-3.5 rounded border-input text-primary focus:ring-ring"
          />
          <span class="text-foreground font-medium">Masih Menjabat (Sekarang)</span>
        </label>

        <div class="flex items-center justify-between gap-2 pt-2 mt-2 border-t border-border">
          <button
            v-if="modelValue && !required"
            type="button"
            @click="clearSelection"
            class="text-[11px] font-medium text-muted-foreground hover:text-foreground cursor-pointer"
          >
            Kosongkan
          </button>
          <span v-else class="text-[11px] text-muted-foreground tabular-nums truncate">
            {{ formattedPreview || 'Pilih tahun mulai & akhir' }}
          </span>
          <button
            type="button"
            @click="applyCurrentSelection"
            class="px-2.5 py-1 rounded-md bg-primary text-primary-foreground text-[11px] font-semibold hover:opacity-90 cursor-pointer"
          >
            Terapkan
          </button>
        </div>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
