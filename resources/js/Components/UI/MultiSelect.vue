<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { IconChevronDown, IconSearch, IconX } from '@tabler/icons-vue'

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
  searchPlaceholder: {
    type: String,
    default: 'Cari pilihan...',
  },
  searchable: {
    type: Boolean,
    default: false,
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
const searchQuery = ref('')
const visibleCount = ref(10)

const selectedValues = computed(() =>
  Array.isArray(props.modelValue) ? props.modelValue : [],
)

const isAtLimit = computed(() =>
  Boolean(props.maxSelected && selectedValues.value.length >= props.maxSelected),
)

const uniqueOptions = computed(() => {
  if (!Array.isArray(props.options)) return []
  const seen = new Set()
  const out = []
  for (const opt of props.options) {
    if (!opt || typeof opt !== 'object') continue
    const valKey = String(opt.value ?? '')
    if (seen.has(valKey)) continue
    seen.add(valKey)
    out.push(opt)
  }
  return out
})

const filteredOptions = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return uniqueOptions.value
  return uniqueOptions.value.filter((opt) =>
    String(opt.label || '').toLowerCase().includes(q)
    || String(opt.value || '').toLowerCase().includes(q),
  )
})

const displayedOptions = computed(() =>
  props.searchable
    ? filteredOptions.value.slice(0, visibleCount.value)
    : filteredOptions.value,
)

watch(isOpen, (open) => {
  if (open) {
    visibleCount.value = 10
  } else {
    searchQuery.value = ''
  }
})

watch(searchQuery, () => {
  visibleCount.value = 10
})

function onListScroll(e) {
  if (!props.searchable) return
  const el = e?.target
  if (!el) return
  if (el.scrollTop + el.clientHeight >= el.scrollHeight - 24) {
    if (visibleCount.value < filteredOptions.value.length) {
      visibleCount.value += 10
    }
  }
}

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
          <span class="truncate max-w-[180px]">{{ item.label }}</span>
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
      class="absolute left-0 right-0 z-50 mt-1 rounded-md border border-border bg-popover text-popover-foreground shadow-md overflow-hidden"
    >
      <div v-if="searchable" class="p-2 border-b border-border/60 bg-background/60">
        <div class="relative">
          <IconSearch class="h-3.5 w-3.5 text-muted-foreground absolute left-2.5 top-2 pointer-events-none" />
          <input
            v-model="searchQuery"
            type="text"
            :placeholder="searchPlaceholder"
            @click.stop
            class="w-full h-7 rounded border border-input bg-background pl-8 pr-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-ring"
          />
        </div>
      </div>

      <div class="max-h-60 overflow-y-auto p-1" @scroll="onListScroll">
        <div
          v-if="displayedOptions.length === 0"
          class="px-2.5 py-2 text-xs text-muted-foreground text-center"
        >
          Tidak ada pilihan tersedia.
        </div>
        <label
          v-for="opt in displayedOptions"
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
          v-if="searchable && visibleCount < filteredOptions.length"
          class="px-2.5 py-1.5 text-center text-[10.5px] text-muted-foreground border-t border-border/50"
        >
          Gulir ke bawah untuk muat lagi ({{ filteredOptions.length - visibleCount }} tersisa)...
        </div>
        <div
          v-if="isAtLimit"
          class="border-t border-border/60 mt-1 px-2.5 py-1.5 text-[10px] text-muted-foreground"
        >
          {{
            selectionRoleLabels.length > 0
              ? `Maksimal ${maxSelected} kategori dipilih (${selectionRoleLabels.join(' & ')}). Hapus salah satu untuk mengganti.`
              : `Maksimal ${maxSelected} pilihan tercapai. Hapus salah satu untuk mengganti.`
          }}
        </div>
      </div>
    </div>
  </div>
</template>
