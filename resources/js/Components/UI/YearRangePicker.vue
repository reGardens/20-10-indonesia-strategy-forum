<script setup>
import { ref, computed, watch } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'radix-vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

const MONTH_NAMES = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
]

/**
 * YearRangePicker — Komponen global Shadcn Popover untuk memilih rentang tahun/periode,
 * dengan dukungan opsional bulan dan tanggal (`allowMonthDay`) untuk Linimasa Sosok
 * (mis. "Februari 2023", "15 Februari 2023 - Sekarang", "2020 - 2024").
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, default: '' },
  placeholder: { type: String, default: 'Pilih rentang tahun...' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  allowMonthDay: { type: Boolean, default: false },
  class: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue', 'change'])

const open = ref(false)
const startYear = ref(null)
const startMonth = ref(null)
const startDay = ref(null)
const endYear = ref(null)
const endMonth = ref(null)
const endDay = ref(null)
const isOngoing = ref(false)

const currentRealYear = new Date().getFullYear()
const blockStart = ref(Math.floor(currentRealYear / 12) * 12)

function daysInMonth(month, year) {
  if (!month) return 31
  const y = year || 2024
  return new Date(y, month, 0).getDate()
}

function parsePoint(part) {
  const clean = String(part || '').trim()
  if (!clean) return { year: null, month: null, day: null }

  // "YYYY"
  const yearOnly = clean.match(/^(\d{4})$/)
  if (yearOnly) {
    return { year: Number(yearOnly[1]), month: null, day: null }
  }

  // "[DD] Bulan YYYY"
  const fullMatch = clean.match(/^(?:(\d{1,2})\s+)?([A-Za-z]+)\s+(\d{4})$/)
  if (fullMatch) {
    const dayNum = fullMatch[1] ? Number(fullMatch[1]) : null
    const monthName = fullMatch[2].toLowerCase()
    const mIdx = MONTH_NAMES.findIndex((m) => m.toLowerCase() === monthName)
    const yearNum = Number(fullMatch[3])
    return {
      year: yearNum,
      month: mIdx >= 0 ? mIdx + 1 : null,
      day: dayNum && dayNum >= 1 && dayNum <= 31 ? dayNum : null,
    }
  }

  const anyYear = clean.match(/(\d{4})/)
  if (anyYear) {
    return { year: Number(anyYear[1]), month: null, day: null }
  }
  return { year: null, month: null, day: null }
}

function parseModelValue(val) {
  if (!val || typeof val !== 'string') {
    startYear.value = null
    startMonth.value = null
    startDay.value = null
    endYear.value = null
    endMonth.value = null
    endDay.value = null
    isOngoing.value = false
    return
  }

  const trimmed = val.trim()
  const parts = trimmed.split(/\s*[-–]\s*/)
  if (parts.length >= 2 && /^sekarang$/i.test(parts[1])) {
    const s = parsePoint(parts[0])
    startYear.value = s.year
    startMonth.value = s.month
    startDay.value = s.day
    endYear.value = null
    endMonth.value = null
    endDay.value = null
    isOngoing.value = true
    return
  }

  if (parts.length >= 2) {
    const s = parsePoint(parts[0])
    const e = parsePoint(parts[1])
    startYear.value = s.year
    startMonth.value = s.month
    startDay.value = s.day
    endYear.value = e.year
    endMonth.value = e.month
    endDay.value = e.day
    isOngoing.value = false
    return
  }

  const s = parsePoint(trimmed)
  startYear.value = s.year
  startMonth.value = s.month
  startDay.value = s.day
  endYear.value = null
  endMonth.value = null
  endDay.value = null
  isOngoing.value = false
}

watch(
  () => props.modelValue,
  (val) => parseModelValue(val),
  { immediate: true },
)

watch(open, (isOpen) => {
  if (isOpen) {
    parseModelValue(props.modelValue)
    const anchor = startYear.value || currentRealYear
    blockStart.value = Math.floor(anchor / 12) * 12
  }
})

watch(startMonth, (m) => {
  if (!m) startDay.value = null
  else if (startDay.value && startDay.value > daysInMonth(m, startYear.value)) {
    startDay.value = daysInMonth(m, startYear.value)
  }
})

watch(endMonth, (m) => {
  if (!m) endDay.value = null
  else if (endDay.value && endDay.value > daysInMonth(m, endYear.value)) {
    endDay.value = daysInMonth(m, endYear.value)
  }
})

const yearGrid = computed(() => {
  const list = []
  for (let i = 0; i < 12; i++) {
    list.push(blockStart.value + i)
  }
  return list
})

function formatEndpoint(day, month, year) {
  if (!year) return ''
  if (!props.allowMonthDay || !month) return String(year)
  const monthLabel = MONTH_NAMES[month - 1]
  if (!monthLabel) return String(year)
  if (day) return `${day} ${monthLabel} ${year}`
  return `${monthLabel} ${year}`
}

const formattedPreview = computed(() => {
  const startStr = formatEndpoint(startDay.value, startMonth.value, startYear.value)
  if (!startStr) return ''
  if (isOngoing.value) return `${startStr} - Sekarang`
  const endStr = formatEndpoint(endDay.value, endMonth.value, endYear.value)
  if (endStr && (endStr !== startStr)) {
    return `${startStr} - ${endStr}`
  }
  return startStr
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
    emitValue(formattedPreview.value)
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
  } else if (year === startYear.value && props.allowMonthDay) {
    endYear.value = null
  } else {
    endYear.value = year
  }

  if (!props.allowMonthDay) {
    emitValue(formattedPreview.value)
    open.value = false
  }
}

function toggleOngoing(checked) {
  isOngoing.value = checked
  if (checked) {
    endYear.value = null
    endMonth.value = null
    endDay.value = null
    if (!startYear.value) {
      startYear.value = currentRealYear
    }
    emitValue(formattedPreview.value)
  } else if (startYear.value) {
    emitValue(formattedPreview.value)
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
  startMonth.value = null
  startDay.value = null
  endYear.value = null
  endMonth.value = null
  endDay.value = null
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
        :class="[
          'z-[100] rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-xl outline-none',
          allowMonthDay ? 'w-80' : 'w-64',
        ]"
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

        <!-- Optional Month & Day controls (Item #3: Bulan & Tanggal opsional untuk Linimasa) -->
        <div v-if="allowMonthDay" class="space-y-2 border-t border-border pt-2.5 mb-2">
          <div class="space-y-1">
            <div class="text-[10.5px] font-semibold text-muted-foreground">
              Mulai {{ startYear ? `(${startYear})` : '(pilih tahun di atas)' }} — Bulan &amp; Tgl Opsional
            </div>
            <div class="grid grid-cols-2 gap-1.5">
              <select
                v-model="startMonth"
                aria-label="Bulan mulai"
                class="h-7 rounded-md border border-input bg-background px-2 text-[11px] text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
              >
                <option :value="null">-- Bulan --</option>
                <option v-for="(mName, mIdx) in MONTH_NAMES" :key="mName" :value="mIdx + 1">
                  {{ mName }}
                </option>
              </select>
              <select
                v-model="startDay"
                :disabled="!startMonth"
                aria-label="Tanggal mulai"
                class="h-7 rounded-md border border-input bg-background px-2 text-[11px] text-foreground focus:outline-none focus:ring-1 focus:ring-ring disabled:opacity-40"
              >
                <option :value="null">-- Tgl (Opsional) --</option>
                <option v-for="d in daysInMonth(startMonth, startYear)" :key="d" :value="d">
                  {{ d }}
                </option>
              </select>
            </div>
          </div>

          <div v-if="!isOngoing && endYear" class="space-y-1">
            <div class="text-[10.5px] font-semibold text-muted-foreground">
              Selesai ({{ endYear }}) — Bulan &amp; Tgl Opsional
            </div>
            <div class="grid grid-cols-2 gap-1.5">
              <select
                v-model="endMonth"
                aria-label="Bulan selesai"
                class="h-7 rounded-md border border-input bg-background px-2 text-[11px] text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
              >
                <option :value="null">-- Bulan --</option>
                <option v-for="(mName, mIdx) in MONTH_NAMES" :key="mName" :value="mIdx + 1">
                  {{ mName }}
                </option>
              </select>
              <select
                v-model="endDay"
                :disabled="!endMonth"
                aria-label="Tanggal selesai"
                class="h-7 rounded-md border border-input bg-background px-2 text-[11px] text-foreground focus:outline-none focus:ring-1 focus:ring-ring disabled:opacity-40"
              >
                <option :value="null">-- Tgl (Opsional) --</option>
                <option v-for="d in daysInMonth(endMonth, endYear)" :key="d" :value="d">
                  {{ d }}
                </option>
              </select>
            </div>
          </div>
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
