<script setup>
import { ref, watch, computed } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'radix-vue'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

/**
 * DatePicker — Komponen global Shadcn Calendar Popover dengan format tampilan DD/MM/YYYY.
 * Tanpa native <input type="date"> agar tampilan konsisten di semua browser & OS.
 *
 * v-model: string 'YYYY-MM-DD' (kompatibel dengan database dan validasi backend).
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, default: '' },
  placeholder: { type: String, default: 'dd/mm/yyyy' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  min: { type: String, default: '' },
  max: { type: String, default: '' },
  ariaLabel: { type: String, default: '' },
  class: { type: String, default: '' }
})

const emit = defineEmits(['update:modelValue', 'change'])

const open = ref(false)
const displayText = ref('')

const MONTH_NAMES = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
]
const DAY_LABELS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']

function parseIso(isoStr) {
  if (!isoStr || typeof isoStr !== 'string') return null
  const parts = isoStr.slice(0, 10).split('-')
  if (parts.length !== 3) return null
  const y = Number(parts[0])
  const m = Number(parts[1])
  const d = Number(parts[2])
  if (!y || m < 1 || m > 12 || d < 1 || d > 31) return null
  return { year: y, month: m - 1, day: d }
}

function formatIso(year, monthIndex, day) {
  const y = String(year).padStart(4, '0')
  const m = String(monthIndex + 1).padStart(2, '0')
  const d = String(day).padStart(2, '0')
  return `${y}-${m}-${d}`
}

function toDisplay(isoStr) {
  const parsed = parseIso(isoStr)
  if (!parsed) return isoStr || ''
  return `${String(parsed.day).padStart(2, '0')}/${String(parsed.month + 1).padStart(2, '0')}/${String(parsed.year).padStart(4, '0')}`
}

function toIso(dispStr) {
  if (!dispStr) return ''
  const parts = dispStr.split('/')
  if (parts.length !== 3 || parts[2].length !== 4) return ''
  const d = Number(parts[0])
  const m = Number(parts[1])
  const y = Number(parts[2])
  if (!y || m < 1 || m > 12 || d < 1 || d > 31) return ''
  const dt = new Date(y, m - 1, d)
  if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d) return ''
  return formatIso(y, m - 1, d)
}

const now = new Date()
const viewYear = ref(now.getFullYear())
const viewMonth = ref(now.getMonth())

function syncCalendarView(isoStr) {
  const parsed = parseIso(isoStr)
  if (parsed) {
    viewYear.value = parsed.year
    viewMonth.value = parsed.month
  }
}

watch(
  () => props.modelValue,
  (val) => {
    displayText.value = toDisplay(val)
    syncCalendarView(val)
  },
  { immediate: true }
)

watch(open, (isOpen) => {
  if (isOpen) {
    syncCalendarView(props.modelValue)
  }
})

const yearOptions = computed(() => {
  const current = new Date().getFullYear()
  const years = []
  for (let y = current - 30; y <= current + 10; y++) {
    years.push(y)
  }
  if (!years.includes(viewYear.value)) {
    years.push(viewYear.value)
    years.sort((a, b) => a - b)
  }
  return years
})

const todayIso = computed(() => {
  const d = new Date()
  return formatIso(d.getFullYear(), d.getMonth(), d.getDate())
})

const calendarDays = computed(() => {
  const firstDay = new Date(viewYear.value, viewMonth.value, 1).getDay()
  const daysInMonth = new Date(viewYear.value, viewMonth.value + 1, 0).getDate()
  const daysInPrevMonth = new Date(viewYear.value, viewMonth.value, 0).getDate()

  const cells = []
  for (let i = firstDay - 1; i >= 0; i--) {
    const day = daysInPrevMonth - i
    const prevMonth = viewMonth.value === 0 ? 11 : viewMonth.value - 1
    const prevYear = viewMonth.value === 0 ? viewYear.value - 1 : viewYear.value
    cells.push({
      day,
      iso: formatIso(prevYear, prevMonth, day),
      inCurrentMonth: false
    })
  }
  for (let d = 1; d <= daysInMonth; d++) {
    cells.push({
      day: d,
      iso: formatIso(viewYear.value, viewMonth.value, d),
      inCurrentMonth: true
    })
  }
  const remaining = 42 - cells.length
  for (let d = 1; d <= remaining; d++) {
    const nextMonth = viewMonth.value === 11 ? 0 : viewMonth.value + 1
    const nextYear = viewMonth.value === 11 ? viewYear.value + 1 : viewYear.value
    cells.push({
      day: d,
      iso: formatIso(nextYear, nextMonth, d),
      inCurrentMonth: false
    })
  }
  return cells
})

function isDateDisabled(iso) {
  if (props.min && iso < props.min) return true
  if (props.max && iso > props.max) return true
  return false
}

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

function selectIso(iso) {
  if (!iso || isDateDisabled(iso)) return
  displayText.value = toDisplay(iso)
  emit('update:modelValue', iso)
  emit('change', iso)
  open.value = false
}

function clearDate() {
  displayText.value = ''
  emit('update:modelValue', '')
  emit('change', '')
  open.value = false
}

function selectToday() {
  if (!isDateDisabled(todayIso.value)) {
    selectIso(todayIso.value)
  }
}

function onTextInput(e) {
  const raw = e?.target?.value ?? ''
  // Support direct ISO YYYY-MM-DD (e.g. programmatic or test input)
  if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
    const parsed = parseIso(raw)
    if (parsed) {
      const iso = formatIso(parsed.year, parsed.month, parsed.day)
      if (!isDateDisabled(iso)) {
        displayText.value = toDisplay(iso)
        emit('update:modelValue', iso)
        emit('change', iso)
      }
      return
    }
  }

  let val = raw.replace(/[^0-9/]/g, '')
  if (val.length === 2 && !val.includes('/')) {
    val = val + '/'
  } else if (val.length === 5 && val.split('/').length === 2) {
    val = val + '/'
  }
  displayText.value = val

  const iso = toIso(val)
  if (iso && !isDateDisabled(iso)) {
    emit('update:modelValue', iso)
    emit('change', iso)
  } else if (!val) {
    emit('update:modelValue', '')
    emit('change', '')
  }
}
</script>

<template>
  <PopoverRoot v-model:open="open">
    <div class="relative w-full">
      <input
        :id="id"
        type="text"
        :value="displayText"
        @input="onTextInput"
        @change="onTextInput"
        :placeholder="placeholder"
        :disabled="disabled"
        :required="required"
        :aria-label="ariaLabel || undefined"
        maxlength="10"
        :class="[
          'w-full h-9 rounded-md border border-input bg-background pl-3 pr-9 text-xs text-foreground font-mono focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50 transition-colors',
          props.class
        ]"
      />

      <PopoverTrigger as-child>
        <button
          type="button"
          :disabled="disabled"
          class="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground/80 hover:text-foreground transition-colors p-1 rounded focus:outline-none cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
          title="Pilih tanggal dari kalender"
          aria-label="Buka kalender"
        >
          <IconComponent name="Calendar" :size="15" />
        </button>
      </PopoverTrigger>
    </div>

    <PopoverPortal>
      <PopoverContent
        align="start"
        :side-offset="6"
        class="z-[100] w-[328px] max-w-[calc(100vw-2rem)] rounded-xl border border-border bg-popover p-4 text-popover-foreground shadow-xl outline-none"
      >
        <!-- Header Navigasi Bulan & Tahun -->
        <div class="flex items-center justify-between gap-2.5 mb-3">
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

        <!-- Nama Hari -->
        <div class="grid grid-cols-7 gap-1 mb-1">
          <div
            v-for="label in DAY_LABELS"
            :key="label"
            class="text-center text-[10px] font-semibold text-muted-foreground py-1"
          >
            {{ label }}
          </div>
        </div>

        <!-- Grid Tanggal -->
        <div class="grid grid-cols-7 gap-1">
          <button
            v-for="cell in calendarDays"
            :key="cell.iso"
            type="button"
            :disabled="isDateDisabled(cell.iso)"
            @click="selectIso(cell.iso)"
            :class="[
              'h-8 w-full rounded-md text-xs font-medium transition-colors flex items-center justify-center',
              isDateDisabled(cell.iso)
                ? 'opacity-30 cursor-not-allowed text-muted-foreground'
                : 'cursor-pointer',
              cell.iso === modelValue
                ? 'bg-primary text-primary-foreground font-bold shadow-xs'
                : cell.iso === todayIso
                  ? 'border border-primary text-primary font-semibold hover:bg-primary/10'
                  : cell.inCurrentMonth
                    ? 'text-foreground hover:bg-accent hover:text-accent-foreground'
                    : 'text-muted-foreground/50 hover:bg-accent/50'
            ]"
          >
            {{ cell.day }}
          </button>
        </div>

        <!-- Footer Quick Actions -->
        <div class="flex items-center justify-between pt-2.5 mt-2.5 border-t border-border">
          <button
            type="button"
            @click="selectToday"
            :disabled="isDateDisabled(todayIso)"
            class="text-[11px] font-semibold text-primary hover:underline disabled:opacity-40 cursor-pointer"
          >
            Hari Ini
          </button>
          <button
            v-if="modelValue && !required"
            type="button"
            @click="clearDate"
            class="text-[11px] font-medium text-muted-foreground hover:text-foreground cursor-pointer"
          >
            Kosongkan
          </button>
        </div>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
