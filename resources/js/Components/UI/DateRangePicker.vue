<script setup>
import { ref, computed, watch } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'radix-vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

/**
 * DateRangePicker — Komponen global tunggal berbasis Shadcn Popover Calendar untuk memilih rentang tanggal.
 * Mendukung dua mode secara seragam di seluruh CMS:
 * 1) Mode `v-model` string rentang tanggal Indonesia (mis. "10 - 22 Oktober 2026" pada form Survei).
 * 2) Mode `v-model:start-date` & `v-model:end-date` ISO 'YYYY-MM-DD' + `occupiedRanges` (pada form Iklan).
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  startDate: { type: String, default: '' },
  endDate: { type: String, default: '' },
  occupiedRanges: { type: Array, default: () => [] },
  isBody: { type: Boolean, default: false },
  error: { type: String, default: '' },
  id: { type: String, default: '' },
  placeholder: { type: String, default: 'Pilih rentang tanggal...' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  defaultEndMonths: { type: Number, default: 0 },
  class: { type: String, default: '' }
})

const emit = defineEmits(['update:modelValue', 'update:startDate', 'update:endDate', 'change'])

const MONTH_NAMES = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
]
const MONTH_LOOKUP = {
  januari: 0, jan: 0,
  februari: 1, feb: 1, peb: 1,
  maret: 2, mar: 2,
  april: 3, apr: 3,
  mei: 4, may: 4,
  juni: 5, jun: 5,
  juli: 6, jul: 6,
  agustus: 7, agu: 7, agt: 7, aug: 7,
  september: 8, sep: 8, sept: 8,
  oktober: 9, okt: 9, oct: 9,
  november: 10, nov: 10, nop: 10,
  desember: 11, des: 11, dec: 11,
}
const DAY_LABELS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']

const open = ref(false)
const startIso = ref('')
const endIso = ref('')
const activeStep = ref('start')
const awaitingCustomEnd = ref(false)
const now = new Date()
const viewYear = ref(now.getFullYear())
const viewMonth = ref(now.getMonth())

function toIso(year, monthIndex, day) {
  return `${String(year).padStart(4, '0')}-${String(monthIndex + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`
}

function addMonthsEndIso(isoStr, months) {
  const p = parseIsoParts(isoStr)
  if (!p || !months || months <= 0) return ''
  if (p.day === 1) {
    const endMTotal = p.month + months - 1
    const eYear = p.year + Math.floor(endMTotal / 12)
    const eMonth = endMTotal % 12
    const lastDay = new Date(eYear, eMonth + 1, 0).getDate()
    return toIso(eYear, eMonth, lastDay)
  }
  const targetTotal = p.month + months
  const tYear = p.year + Math.floor(targetTotal / 12)
  const tMonth = targetTotal % 12
  const maxDay = new Date(tYear, tMonth + 1, 0).getDate()
  return toIso(tYear, tMonth, Math.min(p.day, maxDay))
}

function parseIsoParts(iso) {
  if (!iso) return null
  const m = String(iso).slice(0, 10).match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (!m) return null
  return { year: Number(m[1]), month: Number(m[2]) - 1, day: Number(m[3]) }
}

function formatDateShort(dateStr) {
  const p = parseIsoParts(dateStr)
  if (!p) return dateStr || '-'
  const d = new Date(p.year, p.month, p.day)
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

function formatIndonesianRange(start, end) {
  const s = parseIsoParts(start)
  if (!s) return ''
  const e = parseIsoParts(end || start)
  if (!e || (s.year === e.year && s.month === e.month && s.day === e.day)) {
    return `${s.day} ${MONTH_NAMES[s.month]} ${s.year}`
  }
  if (s.year === e.year && s.month === e.month) {
    return `${s.day} - ${e.day} ${MONTH_NAMES[s.month]} ${s.year}`
  }
  if (s.year === e.year) {
    return `${s.day} ${MONTH_NAMES[s.month]} - ${e.day} ${MONTH_NAMES[e.month]} ${s.year}`
  }
  return `${s.day} ${MONTH_NAMES[s.month]} ${s.year} - ${e.day} ${MONTH_NAMES[e.month]} ${e.year}`
}

function parseStringRange(val) {
  if (!val || typeof val !== 'string') {
    startIso.value = ''
    endIso.value = ''
    return
  }
  const str = val.trim()

  const isoMatch = str.match(/^(\d{4}-\d{2}-\d{2})\s*[-–]\s*(\d{4}-\d{2}-\d{2})$/)
  if (isoMatch) {
    startIso.value = isoMatch[1]
    endIso.value = isoMatch[2]
    return
  }

  const sameMonth = str.match(/^(\d{1,2})\s*[-–]\s*(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/)
  if (sameMonth) {
    const mIdx = MONTH_LOOKUP[sameMonth[3].toLowerCase()]
    if (mIdx !== undefined) {
      startIso.value = toIso(Number(sameMonth[4]), mIdx, Number(sameMonth[1]))
      endIso.value = toIso(Number(sameMonth[4]), mIdx, Number(sameMonth[2]))
      return
    }
  }

  const sameYear = str.match(/^(\d{1,2})\s+([A-Za-z]+)\s*[-–]\s*(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/)
  if (sameYear) {
    const m1 = MONTH_LOOKUP[sameYear[2].toLowerCase()]
    const m2 = MONTH_LOOKUP[sameYear[4].toLowerCase()]
    if (m1 !== undefined && m2 !== undefined) {
      startIso.value = toIso(Number(sameYear[5]), m1, Number(sameYear[1]))
      endIso.value = toIso(Number(sameYear[5]), m2, Number(sameYear[3]))
      return
    }
  }

  const fullRange = str.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})\s*[-–]\s*(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/)
  if (fullRange) {
    const m1 = MONTH_LOOKUP[fullRange[2].toLowerCase()]
    const m2 = MONTH_LOOKUP[fullRange[5].toLowerCase()]
    if (m1 !== undefined && m2 !== undefined) {
      startIso.value = toIso(Number(fullRange[3]), m1, Number(fullRange[1]))
      endIso.value = toIso(Number(fullRange[6]), m2, Number(fullRange[4]))
      return
    }
  }

  startIso.value = ''
  endIso.value = ''
}

function syncFromProps() {
  if (props.startDate || props.endDate) {
    startIso.value = props.startDate || ''
    endIso.value = props.endDate || ''
  } else if (props.modelValue) {
    parseStringRange(props.modelValue)
  } else {
    startIso.value = ''
    endIso.value = ''
  }
  const p = parseIsoParts(startIso.value)
  if (p) {
    viewYear.value = p.year
    viewMonth.value = p.month
  }
}

watch(
  () => [props.modelValue, props.startDate, props.endDate],
  () => syncFromProps(),
  { immediate: true }
)

watch(open, (isOpen) => {
  if (isOpen) {
    syncFromProps()
    awaitingCustomEnd.value = false
    activeStep.value = startIso.value && !endIso.value ? 'end' : 'start'
  }
})

const displayLabel = computed(() => {
  if (props.startDate && props.endDate) {
    return `${formatDateShort(props.startDate)} – ${formatDateShort(props.endDate)}`
  }
  if (props.startDate) {
    return `${formatDateShort(props.startDate)} – (Pilih Selesai)`
  }
  return props.modelValue || ''
})

const yearOptions = computed(() => {
  const current = new Date().getFullYear()
  const years = []
  for (let y = current - 15; y <= current + 5; y++) {
    years.push(y)
  }
  if (!years.includes(viewYear.value)) {
    years.push(viewYear.value)
    years.sort((a, b) => a - b)
  }
  return years
})

function getOccupyingRange(isoStr) {
  if (!props.isBody || !props.occupiedRanges?.length) return null
  for (const range of props.occupiedRanges) {
    if (!range.start_date) continue
    const s = String(range.start_date).slice(0, 10)
    const e = range.end_date ? String(range.end_date).slice(0, 10) : '2099-12-31'
    if (isoStr >= s && isoStr <= e) {
      return range
    }
  }
  return null
}

const calendarDays = computed(() => {
  const firstDay = new Date(viewYear.value, viewMonth.value, 1).getDay()
  const daysInMonth = new Date(viewYear.value, viewMonth.value + 1, 0).getDate()
  const daysInPrevMonth = new Date(viewYear.value, viewMonth.value, 0).getDate()

  const cells = []
  for (let i = firstDay - 1; i >= 0; i--) {
    const day = daysInPrevMonth - i
    const prevMonth = viewMonth.value === 0 ? 11 : viewMonth.value - 1
    const prevYear = viewMonth.value === 0 ? viewYear.value - 1 : viewYear.value
    const iso = toIso(prevYear, prevMonth, day)
    cells.push({ day, iso, inCurrentMonth: false, occupiedBy: getOccupyingRange(iso) })
  }
  for (let d = 1; d <= daysInMonth; d++) {
    const iso = toIso(viewYear.value, viewMonth.value, d)
    cells.push({ day: d, iso, inCurrentMonth: true, occupiedBy: getOccupyingRange(iso) })
  }
  const remaining = 42 - cells.length
  for (let d = 1; d <= remaining; d++) {
    const nextMonth = viewMonth.value === 11 ? 0 : viewMonth.value + 1
    const nextYear = viewMonth.value === 11 ? viewYear.value + 1 : viewYear.value
    const iso = toIso(nextYear, nextMonth, d)
    cells.push({ day: d, iso, inCurrentMonth: false, occupiedBy: getOccupyingRange(iso) })
  }
  return cells
})

function prevMonth() {
  if (viewMonth.value === 0) {
    viewMonth.value = 11
    viewYear.value -= 1
  } else {
    viewMonth.value -= 1
  }
}

function nextMonth() {
  if (viewMonth.value === 11) {
    viewMonth.value = 0
    viewYear.value += 1
  } else {
    viewMonth.value += 1
  }
}

function emitRange(s, e) {
  emit('update:startDate', s)
  emit('update:endDate', e)
  const formatted = formatIndonesianRange(s, e)
  emit('update:modelValue', formatted)
  emit('change', formatted)
}

function onSelectDay(cell) {
  if (cell.occupiedBy) return
  const iso = cell.iso

  if (activeStep.value === 'start' || !startIso.value || (startIso.value && endIso.value && !awaitingCustomEnd.value)) {
    startIso.value = iso
    if (props.defaultEndMonths > 0) {
      const autoEnd = addMonthsEndIso(iso, props.defaultEndMonths)
      endIso.value = autoEnd
      activeStep.value = 'end'
      awaitingCustomEnd.value = true
      emitRange(iso, autoEnd)
      return
    }
    endIso.value = ''
    activeStep.value = 'end'
    awaitingCustomEnd.value = false
    emit('update:startDate', iso)
    emit('update:endDate', '')
    return
  }

  if (iso < startIso.value) {
    endIso.value = startIso.value
    startIso.value = iso
  } else {
    endIso.value = iso
  }

  awaitingCustomEnd.value = false
  activeStep.value = 'start'
  emitRange(startIso.value, endIso.value)
  open.value = false
}

function clearRange() {
  startIso.value = ''
  endIso.value = ''
  awaitingCustomEnd.value = false
  activeStep.value = 'start'
  emit('update:startDate', '')
  emit('update:endDate', '')
  emit('update:modelValue', '')
  emit('change', '')
  open.value = false
}

function applyPresetMonths(months) {
  let baseStart = startIso.value
  if (!baseStart) {
    const now = new Date()
    baseStart = toIso(now.getFullYear(), now.getMonth(), 1)
  }
  const autoEnd = addMonthsEndIso(baseStart, months)
  startIso.value = baseStart
  endIso.value = autoEnd
  const p = parseIsoParts(baseStart)
  if (p) {
    viewYear.value = p.year
    viewMonth.value = p.month
  }
  awaitingCustomEnd.value = true
  activeStep.value = 'end'
  emitRange(baseStart, autoEnd)
}

function isRangeEdge(iso) {
  return iso === startIso.value || iso === endIso.value
}

function isInRange(iso) {
  if (!startIso.value || !endIso.value) return false
  return iso > startIso.value && iso < endIso.value
}
</script>

<template>
  <div class="w-full space-y-1.5">
    <PopoverRoot v-model:open="open">
      <PopoverTrigger as-child>
        <button
          :id="id || undefined"
          data-testid="date-range-trigger"
          type="button"
          :disabled="disabled"
          :class="[
            'flex h-10 w-full items-center justify-between gap-2 rounded-md border bg-background px-3 py-2 text-xs text-left ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer',
            error ? 'border-destructive' : 'border-input hover:border-foreground/30',
            props.class
          ]"
        >
          <div class="flex items-center gap-2 min-w-0 flex-1">
            <IconComponent name="Calendar" :size="15" class="text-muted-foreground shrink-0" />
            <span :class="displayLabel ? 'text-foreground font-medium truncate' : 'text-muted-foreground truncate'">
              {{ displayLabel || placeholder }}
            </span>
          </div>

          <div class="flex items-center gap-1 shrink-0">
            <span
              v-if="(startIso || endIso || modelValue) && !required && !disabled"
              role="button"
              tabindex="0"
              @click.stop="clearRange"
              @keydown.enter.stop.prevent="clearRange"
              class="p-1 rounded text-muted-foreground hover:text-destructive transition-colors cursor-pointer"
              title="Hapus Rentang Tanggal"
            >
              <IconComponent name="X" :size="13" />
            </span>
            <IconComponent
              name="ChevronDown"
              :size="14"
              :class="['text-muted-foreground transition-transform duration-150', open ? 'rotate-180 text-foreground' : '']"
            />
          </div>
        </button>
      </PopoverTrigger>

      <PopoverPortal>
        <PopoverContent
          align="start"
          :side-offset="6"
          class="z-[100] w-[356px] max-w-[calc(100vw-2rem)] rounded-xl border border-border bg-popover p-4 text-popover-foreground shadow-xl outline-none space-y-3"
        >
          <!-- Status Langkah -->
          <div class="flex items-center justify-between pb-2 border-b border-border text-[11px]">
            <div class="flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-primary animate-pulse"></span>
              <span class="font-semibold text-foreground">
                {{ activeStep === 'start' ? 'Pilih Tanggal Mulai' : 'Pilih Tanggal Selesai' }}
              </span>
            </div>
            <button
              type="button"
              @click="activeStep = activeStep === 'start' ? 'end' : 'start'"
              class="text-[10px] text-primary hover:underline cursor-pointer font-medium"
            >
              {{ activeStep === 'start' ? 'Ubah Selesai' : 'Ubah Mulai' }}
            </button>
          </div>

          <!-- Notice Jadwal Bentrok (Khusus Iklan Body) -->
          <div
            v-if="isBody && occupiedRanges && occupiedRanges.length > 0"
            class="p-2 rounded-md bg-muted/60 border border-border text-[10px] text-muted-foreground space-y-1"
          >
            <span class="font-semibold text-amber-600 dark:text-amber-400 flex items-center gap-1">
              <IconComponent name="Info" :size="12" />
              Jadwal terpakai (tidak dapat dipilih):
            </span>
            <ul class="space-y-0.5 pl-4 list-disc">
              <li v-for="(occ, idx) in occupiedRanges.slice(0, 3)" :key="idx">
                <strong class="text-foreground">{{ occ.title }}</strong>: {{ formatDateShort(occ.start_date) }} – {{ occ.end_date ? formatDateShort(occ.end_date) : 'Terus' }}
              </li>
            </ul>
          </div>

          <!-- Navigasi Bulan & Tahun -->
          <div class="flex items-center justify-between gap-2.5">
            <button
              type="button"
              @click="prevMonth"
              class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-border bg-background hover:bg-accent text-foreground transition-colors cursor-pointer"
              aria-label="Bulan sebelumnya"
            >
              <IconComponent name="ChevronLeft" :size="14" />
            </button>

            <div class="flex items-center justify-center gap-2 min-w-0 flex-1">
              <div class="relative min-w-0 flex-1">
                <select
                  v-model.number="viewMonth"
                  class="appearance-none bg-none h-8 w-full rounded-md border border-input bg-background pl-3 pr-7 text-xs font-semibold text-foreground shadow-2xs focus:outline-none focus:ring-1 focus:ring-ring cursor-pointer"
                  aria-label="Pilih bulan"
                >
                  <option v-for="(name, idx) in MONTH_NAMES" :key="name" :value="idx">
                    {{ name }}
                  </option>
                </select>
                <IconComponent
                  name="ChevronDown"
                  :size="13"
                  class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground"
                />
              </div>

              <div class="relative w-[88px] shrink-0">
                <select
                  v-model.number="viewYear"
                  class="appearance-none bg-none h-8 w-full rounded-md border border-input bg-background pl-3 pr-7 text-xs font-semibold text-foreground shadow-2xs focus:outline-none focus:ring-1 focus:ring-ring cursor-pointer"
                  aria-label="Pilih tahun"
                >
                  <option v-for="y in yearOptions" :key="y" :value="y">
                    {{ y }}
                  </option>
                </select>
                <IconComponent
                  name="ChevronDown"
                  :size="13"
                  class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground"
                />
              </div>
            </div>

            <button
              type="button"
              @click="nextMonth"
              class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-border bg-background hover:bg-accent text-foreground transition-colors cursor-pointer"
              aria-label="Bulan berikutnya"
            >
              <IconComponent name="ChevronRight" :size="14" />
            </button>
          </div>

          <!-- Header Hari -->
          <div class="grid grid-cols-7 gap-1">
            <div
              v-for="label in DAY_LABELS"
              :key="label"
              class="text-center text-[10px] font-semibold text-muted-foreground py-0.5"
            >
              {{ label }}
            </div>
          </div>

          <!-- Grid Kalender -->
          <div class="grid grid-cols-7 gap-1">
            <button
              v-for="cell in calendarDays"
              :key="cell.iso"
              type="button"
              :data-date="cell.iso"
              :disabled="Boolean(cell.occupiedBy)"
              :title="cell.occupiedBy ? `Terpakai oleh: ${cell.occupiedBy.title}` : cell.iso"
              @click="onSelectDay(cell)"
              :class="[
                'h-8 w-full rounded-md text-xs font-medium transition-colors flex items-center justify-center',
                cell.occupiedBy
                  ? 'opacity-35 line-through cursor-not-allowed text-muted-foreground bg-muted/50'
                  : 'cursor-pointer',
                isRangeEdge(cell.iso)
                  ? 'bg-primary text-primary-foreground font-bold shadow-xs'
                  : isInRange(cell.iso)
                    ? 'bg-primary/15 text-primary font-semibold'
                    : cell.inCurrentMonth
                      ? 'text-foreground hover:bg-accent hover:text-accent-foreground'
                      : 'text-muted-foreground/50 hover:bg-accent/50'
              ]"
            >
              {{ cell.day }}
            </button>
          </div>

          <!-- Footer Aksi -->
          <div class="pt-2 border-t border-border space-y-2 text-[11px]">
            <div v-if="defaultEndMonths > 0" class="flex items-center justify-between gap-1.5">
              <span class="text-[10px] text-muted-foreground font-medium">Preset Cepat:</span>
              <div class="flex items-center gap-1">
                <button
                  v-for="m in [1, 3, 6]"
                  :key="m"
                  type="button"
                  :data-testid="`daterange-preset-${m}m`"
                  @click="applyPresetMonths(m)"
                  :class="[
                    'px-2 py-0.5 rounded border text-[10px] font-semibold transition-colors cursor-pointer',
                    m === defaultEndMonths
                      ? 'border-primary/40 bg-primary/10 text-primary hover:bg-primary/20'
                      : 'border-border bg-background text-muted-foreground hover:bg-accent hover:text-foreground'
                  ]"
                >
                  {{ m }} Bln
                </button>
              </div>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-muted-foreground truncate pr-2">
                {{ startIso && !endIso ? 'Pilih tanggal selesai...' : (startIso && endIso ? formatIndonesianRange(startIso, endIso) : 'Pilih tanggal mulai') }}
              </span>
              <button
                v-if="(startIso || endIso || modelValue) && !required"
                type="button"
                @click="clearRange"
                class="font-medium text-muted-foreground hover:text-foreground cursor-pointer shrink-0"
              >
                Kosongkan
              </button>
            </div>
          </div>
        </PopoverContent>
      </PopoverPortal>
    </PopoverRoot>

    <div
      v-if="error"
      class="p-2 rounded-md bg-destructive/10 border border-destructive/30 flex items-start gap-1.5 text-xs text-destructive"
    >
      <IconComponent name="AlertCircle" :size="14" class="shrink-0 mt-0.5" />
      <span>{{ error }}</span>
    </div>
  </div>
</template>
