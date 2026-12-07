<script setup>
import { ref, watch, computed } from 'vue'
import {
  PopoverRoot,
  PopoverTrigger,
  PopoverPortal,
  PopoverContent,
} from 'radix-vue'
import { cn } from '@/lib/utils'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

/**
 * TimePicker — Input waktu 24 jam (HH:mm) berbasis Radix Vue / shadcn Popover.
 * Mendukung ketik manual maupun pilih jam & menit lewat popover.
 *
 * v-model: string 'HH:mm' (atau '' jika kosong).
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, default: '' },
  placeholder: { type: String, default: '--:--' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  class: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue'])

const isOpen = ref(false)
const displayText = ref('')

const HOURS = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'))
const MINUTES = Array.from({ length: 60 }, (_, i) => String(i).padStart(2, '0'))

function normalizeTime(val) {
  if (!val) return ''
  const match = String(val).trim().match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/)
  if (!match) return ''
  const h = Number(match[1])
  const m = Number(match[2])
  if (h < 0 || h > 23 || m < 0 || m > 59) return ''
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`
}

watch(
  () => props.modelValue,
  (val) => {
    displayText.value = normalizeTime(val) || (val ? String(val).slice(0, 5) : '')
  },
  { immediate: true },
)

const selectedHour = computed(() => {
  const normalized = normalizeTime(props.modelValue)
  return normalized ? normalized.split(':')[0] : ''
})

const selectedMinute = computed(() => {
  const normalized = normalizeTime(props.modelValue)
  return normalized ? normalized.split(':')[1] : ''
})

function onTextInput(e) {
  let raw = e.target.value.replace(/[^0-9:]/g, '')
  const digits = raw.replace(/:/g, '').slice(0, 4)
  if (digits.length >= 3 && !raw.includes(':')) {
    raw = `${digits.slice(0, 2)}:${digits.slice(2)}`
  } else if (raw.length === 2 && !raw.includes(':') && (e.inputType || '') !== 'deleteContentBackward') {
    raw = `${raw}:`
  } else {
    raw = raw.slice(0, 5)
  }

  displayText.value = raw
  if (!raw) {
    emit('update:modelValue', '')
    return
  }

  const normalized = normalizeTime(raw)
  if (normalized) {
    emit('update:modelValue', normalized)
  }
}

function selectHour(h) {
  if (props.disabled) return
  const m = selectedMinute.value || '00'
  const val = `${h}:${m}`
  displayText.value = val
  emit('update:modelValue', val)
}

function selectMinute(m) {
  if (props.disabled) return
  const h = selectedHour.value || '00'
  const val = `${h}:${m}`
  displayText.value = val
  emit('update:modelValue', val)
}

function clearTime() {
  if (props.disabled) return
  displayText.value = ''
  emit('update:modelValue', '')
  isOpen.value = false
}
</script>

<template>
  <PopoverRoot v-model:open="isOpen">
    <div class="relative w-full">
      <input
        :id="id"
        type="text"
        inputmode="numeric"
        :value="displayText"
        :placeholder="placeholder"
        :disabled="disabled"
        :required="required"
        maxlength="5"
        @input="onTextInput"
        @click="!disabled && (isOpen = true)"
        :class="
          cn(
            'w-full h-9 rounded-md border border-input bg-background pl-3 pr-14 text-xs text-foreground font-mono placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50 transition-colors',
            props.class,
          )
        "
      />

      <div class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-0.5">
        <button
          v-if="displayText && !disabled"
          type="button"
          tabindex="-1"
          data-testid="timepicker-clear"
          title="Hapus jam"
          class="p-0.5 rounded text-muted-foreground/70 hover:text-red-400 transition-colors cursor-pointer focus:outline-none"
          @click.stop="clearTime"
        >
          <IconComponent name="X" :size="12" />
        </button>

        <PopoverTrigger as-child>
          <button
            type="button"
            :disabled="disabled"
            tabindex="-1"
            data-testid="timepicker-trigger"
            title="Pilih jam"
            class="p-0.5 rounded text-muted-foreground/70 hover:text-foreground disabled:opacity-50 disabled:cursor-not-allowed transition-colors cursor-pointer focus:outline-none"
          >
            <IconComponent name="Clock" :size="15" />
          </button>
        </PopoverTrigger>
      </div>
    </div>

    <PopoverPortal>
      <PopoverContent
        align="start"
        :side-offset="4"
        class="z-[80] w-52 rounded-md border border-border bg-popover p-2.5 text-popover-foreground shadow-md outline-none data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95"
      >
        <div class="grid grid-cols-2 gap-2">
          <div>
            <div class="px-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground text-center">
              Jam
            </div>
            <div class="h-44 overflow-y-auto space-y-0.5 pr-1">
              <button
                v-for="h in HOURS"
                :key="h"
                type="button"
                @click="selectHour(h)"
                :class="[
                  'w-full rounded px-2 py-1 text-center font-mono text-xs transition-colors cursor-pointer',
                  selectedHour === h
                    ? 'bg-primary text-primary-foreground font-semibold'
                    : 'hover:bg-accent hover:text-accent-foreground',
                ]"
              >
                {{ h }}
              </button>
            </div>
          </div>

          <div class="border-l border-border pl-2">
            <div class="px-1 pb-1 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground text-center">
              Menit
            </div>
            <div class="h-44 overflow-y-auto space-y-0.5 pr-1">
              <button
                v-for="m in MINUTES"
                :key="m"
                type="button"
                @click="selectMinute(m)"
                :class="[
                  'w-full rounded px-2 py-1 text-center font-mono text-xs transition-colors cursor-pointer',
                  selectedMinute === m
                    ? 'bg-primary text-primary-foreground font-semibold'
                    : 'hover:bg-accent hover:text-accent-foreground',
                ]"
              >
                {{ m }}
              </button>
            </div>
          </div>
        </div>

        <div class="mt-2 pt-2 border-t border-border flex items-center justify-between text-[11px]">
          <button
            type="button"
            class="text-muted-foreground hover:text-red-400 transition-colors cursor-pointer px-1"
            @click="clearTime"
          >
            Kosongkan
          </button>
          <button
            type="button"
            class="px-2.5 py-1 rounded bg-secondary text-secondary-foreground hover:bg-secondary/80 font-medium transition-colors cursor-pointer"
            @click="isOpen = false"
          >
            Selesai
          </button>
        </div>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
