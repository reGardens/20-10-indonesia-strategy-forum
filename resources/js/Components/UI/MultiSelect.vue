<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { IconChevronDown, IconX } from '@tabler/icons-vue'

const props = defineProps({
  modelValue: {
    type: Array,
    default: () => [],
  },
  options: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: 'Pilih opsi...',
  },
  id: {
    type: String,
    default: undefined,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  maxSelected: {
    type: Number,
    default: null,
  },
  selectionRoleLabels: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:modelValue'])

const isOpen = ref(false)
const containerRef = ref(null)

const selectedValues = computed(() =>
  Array.isArray(props.modelValue) ? props.modelValue : [],
)

const isAtLimit = computed(() =>
  Boolean(props.maxSelected && selectedValues.value.length >= props.maxSelected),
)

function roleLabelForValue(val) {
  const idx = selectedValues.value.indexOf(val)
  if (idx < 0 || !Array.isArray(props.selectionRoleLabels)) return ''
  return props.selectionRoleLabels[idx] || ''
}

function roleBadgeClassForValue(val) {
  const idx = selectedValues.value.indexOf(val)
  if (idx === 0) {
    return 'bg-red-500/15 text-red-600 dark:text-red-400 border-red-500/30'
  }
  return 'bg-muted text-muted-foreground border-border'
}

const selectedItems = computed(() =>
  selectedValues.value.map((val) => {
    const found = props.options.find((opt) => opt.value === val)
    return {
      value: val,
      label: found?.label || String(val).replace(/-/g, ' '),
      roleLabel: roleLabelForValue(val),
      roleBadgeClass: roleBadgeClassForValue(val),
    }
  }),
)

function isOptionDisabled(val) {
  if (props.disabled) return true
  if (isAtLimit.value && !selectedValues.value.includes(val)) return true
  return false
}

function toggleDropdown() {
  if (props.disabled) return
  isOpen.value = !isOpen.value
}

function toggleOption(val) {
  if (props.disabled) return
  const next = [...selectedValues.value]
  const idx = next.indexOf(val)
  if (idx > -1) {
    next.splice(idx, 1)
  } else {
    if (props.maxSelected && next.length >= props.maxSelected) {
      return
    }
    next.push(val)
  }
  emit('update:modelValue', next)
}

function removeOption(val) {
  if (props.disabled) return
  emit(
    'update:modelValue',
    selectedValues.value.filter((item) => item !== val),
  )
}

function handleDocumentClick(e) {
  if (containerRef.value && !containerRef.value.contains(e.target)) {
    isOpen.value = false
  }
}

function handleKeydown(e) {
  if (e.key === 'Escape') {
    isOpen.value = false
  }
}

onMounted(() => {
  if (typeof document !== 'undefined') {
    document.addEventListener('click', handleDocumentClick)
  }
})

onBeforeUnmount(() => {
  if (typeof document !== 'undefined') {
    document.removeEventListener('click', handleDocumentClick)
  }
})
</script>

<template>
  <div ref="containerRef" class="relative w-full" @keydown="handleKeydown">
    <button
      :id="id"
      type="button"
      :disabled="disabled"
      :aria-expanded="isOpen ? 'true' : 'false'"
      aria-haspopup="listbox"
      @click="toggleDropdown"
      class="flex min-h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 py-1.5 text-xs ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
    >
      <div class="flex flex-wrap items-center gap-1 min-w-0 flex-1 text-left">
        <span
          v-if="selectedItems.length === 0"
          class="text-muted-foreground"
        >
          {{ placeholder }}
        </span>
        <span
          v-for="item in selectedItems"
          :key="item.value"
          class="inline-flex items-center gap-1 rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-foreground border border-border"
        >
          <span class="truncate max-w-[140px]">{{ item.label }}</span>
          <span
            v-if="item.roleLabel"
            :class="['text-[9px] font-semibold px-1 py-0.2 rounded border leading-none shrink-0', item.roleBadgeClass]"
          >
            {{ item.roleLabel }}
          </span>
          <span
            role="button"
            tabindex="0"
            :aria-label="`Hapus ${item.label}`"
            class="text-muted-foreground hover:text-red-500 cursor-pointer inline-flex items-center"
            @click.stop="removeOption(item.value)"
            @keydown.enter.stop.prevent="removeOption(item.value)"
          >
            <IconX class="w-3 h-3" />
          </span>
        </span>
      </div>
      <IconChevronDown
        class="h-4 w-4 shrink-0 text-muted-foreground transition-transform duration-150"
        :class="isOpen ? 'rotate-180' : ''"
      />
    </button>

    <div
      v-if="isOpen"
      role="listbox"
      aria-multiselectable="true"
      class="absolute left-0 right-0 z-50 mt-1 max-h-60 overflow-y-auto rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md"
    >
      <div
        v-if="options.length === 0"
        class="px-2.5 py-2 text-xs text-muted-foreground text-center"
      >
        Tidak ada pilihan tersedia.
      </div>
      <label
        v-for="opt in options"
        :key="opt.value"
        :class="[
          'flex items-center gap-2 rounded-sm px-2.5 py-1.5 text-xs transition-colors select-none',
          isOptionDisabled(opt.value)
            ? 'opacity-50 cursor-not-allowed'
            : 'cursor-pointer hover:bg-accent hover:text-accent-foreground'
        ]"
      >
        <input
          type="checkbox"
          :checked="selectedValues.includes(opt.value)"
          :disabled="isOptionDisabled(opt.value)"
          @change="toggleOption(opt.value)"
          class="h-3.5 w-3.5 shrink-0 rounded border-input text-red-600 focus:ring-red-500 disabled:cursor-not-allowed"
        />
        <span class="truncate font-medium">{{ opt.label }}</span>
        <span
          v-if="roleLabelForValue(opt.value)"
          data-testid="multiselect-role-label"
          :class="['ml-auto text-[10px] font-semibold px-1.5 py-0.5 rounded border leading-none shrink-0', roleBadgeClassForValue(opt.value)]"
        >
          {{ roleLabelForValue(opt.value) }}
        </span>
      </label>
      <div
        v-if="isAtLimit && selectionRoleLabels.length > 0"
        class="border-t border-border/60 mt-1 px-2.5 py-1.5 text-[10px] text-muted-foreground"
      >
        Maksimal {{ maxSelected }} kategori dipilih ({{ selectionRoleLabels.join(' & ') }}). Hapus salah satu untuk mengganti.
      </div>
    </div>
  </div>
</template>
