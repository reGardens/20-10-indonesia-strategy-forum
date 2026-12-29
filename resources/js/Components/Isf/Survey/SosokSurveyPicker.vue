<script setup>
/**
 * SosokSurveyPicker.vue — Dropdown Pilih Sosok Politik selaras dengan gaya FilterSelect / Select existing ISF,
 * lengkap dengan pencarian serta dropdown filter Kategori Lembaga (FilterSelect).
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { IconCheck, IconChevronDown, IconSearch, IconUser, IconX } from '@tabler/icons-vue'
import { FilterSelect } from '@/Components/UI'
import { tokohFocalPosition } from '@/Utils/tokohFocal'

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  candidates: {
    type: Array,
    default: () => [],
  },
  categories: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: 'Pilih sosok politik...',
  },
})

const emit = defineEmits(['update:modelValue'])

const rootRef = ref(null)
const isOpen = ref(false)
const searchQuery = ref('')
const selectedCategory = ref('')

const selectedCandidate = computed(() => {
  return (props.candidates || []).find((c) => c.slug === props.modelValue) || null
})

const categoryOptions = computed(() => {
  const map = new Map()
  for (const cat of props.categories || []) {
    const val = String(cat?.value ?? cat?.slug ?? '').toLowerCase()
    const label = String(cat?.label ?? cat?.name ?? '').trim()
    if (val && label && !map.has(val)) {
      map.set(val, { value: val, label })
    }
  }
  for (const cand of props.candidates || []) {
    const rawCats = Array.isArray(cand?.role_categories) ? cand.role_categories : []
    const primary = String(cand?.role_category || '').toLowerCase()
    const allCats = primary ? [primary, ...rawCats] : rawCats
    for (const c of allCats) {
      const val = String(c || '').toLowerCase()
      if (val && !map.has(val)) {
        const label = cand?.role_category_label || val.replace(/-/g, ' ').replace(/\b\w/g, (ch) => ch.toUpperCase())
        map.set(val, { value: val, label })
      }
    }
  }
  return [{ value: '', label: 'Semua Kategori Lembaga' }, ...Array.from(map.values())]
})

const filteredCandidates = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  const cat = selectedCategory.value.trim().toLowerCase()

  return (props.candidates || []).filter((cand) => {
    if (cat) {
      const primary = String(cand?.role_category || '').toLowerCase()
      const multi = Array.isArray(cand?.role_categories) ? cand.role_categories.map((x) => String(x).toLowerCase()) : []
      if (primary !== cat && !multi.includes(cat)) {
        return false
      }
    }
    if (!q) return true
    const haystack = [
      cand?.name,
      cand?.role_label,
      cand?.role_category_label,
      cand?.role_category,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()
    return haystack.includes(q)
  })
})

function toggleDropdown() {
  isOpen.value = !isOpen.value
}

function closeDropdown() {
  isOpen.value = false
}

function selectCandidate(cand) {
  if (!cand?.slug) return
  emit('update:modelValue', cand.slug)
  closeDropdown()
}

function onDocumentClick(e) {
  if (!isOpen.value || !rootRef.value) return
  const target = e.target
  if (rootRef.value.contains(target)) return
  if (target?.closest?.('[role="listbox"]') || target?.closest?.('[data-radix-select-viewport]')) return
  closeDropdown()
}

function onDocumentKeydown(e) {
  if (e.key === 'Escape' && isOpen.value) {
    closeDropdown()
  }
}

onMounted(() => {
  document.addEventListener('mousedown', onDocumentClick)
  document.addEventListener('keydown', onDocumentKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onDocumentClick)
  document.removeEventListener('keydown', onDocumentKeydown)
})
</script>

<template>
  <div ref="rootRef" class="relative w-full">
    <!-- Trigger selaras dengan SelectTrigger / FilterSelect existing -->
    <button
      id="survei-tokoh-dropdown"
      type="button"
      data-testid="tokoh-survey-select"
      :aria-expanded="isOpen"
      @click="toggleDropdown"
      class="flex h-10 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 py-2 text-xs font-medium text-foreground ring-offset-background transition-colors hover:bg-accent/40 focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 cursor-pointer"
    >
      <span v-if="selectedCandidate" class="flex items-center gap-2 min-w-0">
        <span class="w-5 h-6 rounded-sm bg-muted border border-border overflow-hidden shrink-0 flex items-center justify-center">
          <img
            v-if="selectedCandidate.photo_url"
            :src="selectedCandidate.photo_url"
            :alt="selectedCandidate.name"
            :style="{ objectPosition: tokohFocalPosition(selectedCandidate) }"
            class="w-full h-full object-cover"
          />
          <IconUser v-else class="w-3 h-3 text-muted-foreground" />
        </span>
        <span class="truncate">{{ selectedCandidate.name }} — {{ selectedCandidate.role_label }}</span>
      </span>
      <span v-else class="text-muted-foreground font-normal">{{ placeholder }}</span>
      <IconChevronDown
        class="w-4 h-4 opacity-50 shrink-0 transition-transform duration-150"
        :class="{ 'rotate-180 opacity-80': isOpen }"
      />
    </button>

    <!-- Panel dropdown selaras dengan SelectContent + SelectItem existing -->
    <div
      v-if="isOpen"
      data-testid="tokoh-picker-panel"
      class="absolute left-0 right-0 z-50 mt-1 rounded-md border bg-popover text-popover-foreground shadow-md p-2 space-y-2"
    >
      <!-- Pencarian + Dropdown Filter Kategori Lembaga (menggunakan FilterSelect existing) -->
      <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
        <div class="relative sm:col-span-7">
          <IconSearch class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="searchQuery"
            type="text"
            data-testid="tokoh-picker-search"
            placeholder="Cari nama atau jabatan sosok..."
            aria-label="Cari nama atau jabatan sosok"
            class="w-full h-8 pl-8 pr-7 rounded-md bg-neutral-50 border border-neutral-200 text-xs text-neutral-900 placeholder-neutral-400 outline-none focus:bg-white focus:border-isf-red focus:ring-1 focus:ring-isf-red transition-all"
          />
          <button
            v-if="searchQuery"
            type="button"
            @click="searchQuery = ''"
            class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-600 p-0.5 cursor-pointer"
            aria-label="Hapus pencarian sosok"
          >
            <IconX class="w-3.5 h-3.5" />
          </button>
        </div>

        <div class="sm:col-span-5" data-testid="tokoh-picker-category">
          <FilterSelect
            v-model="selectedCategory"
            :options="categoryOptions"
            placeholder="Semua Kategori Lembaga"
            size="sm"
            class="w-full"
            aria-label="Filter kategori lembaga sosok"
          />
        </div>
      </div>

      <!-- Daftar Sosok (hover memakai token SelectItem.vue: hover:bg-accent hover:text-accent-foreground) -->
      <div class="max-h-72 overflow-y-auto p-0.5 space-y-0.5">
        <div v-if="filteredCandidates.length === 0" class="py-6 px-3 text-center text-xs text-muted-foreground">
          Tidak ada sosok yang cocok dengan pencarian atau kategori lembaga.
        </div>

        <button
          v-for="cand in filteredCandidates"
          :key="cand.slug"
          type="button"
          :data-testid="`tokoh-picker-option-${cand.slug}`"
          @click="selectCandidate(cand)"
          :class="[
            'relative flex w-full cursor-pointer select-none items-center gap-2.5 rounded-sm py-2 pl-2.5 pr-8 text-left text-xs outline-none transition-colors hover:bg-accent hover:text-accent-foreground focus:bg-accent focus:text-accent-foreground',
            cand.slug === modelValue ? 'bg-accent/60 text-accent-foreground font-semibold' : '',
          ]"
        >
          <div class="w-8 aspect-[4/5] rounded-sm bg-muted border border-border overflow-hidden shrink-0 flex items-center justify-center">
            <img
              v-if="cand.photo_url"
              :src="cand.photo_url"
              :alt="cand.name"
              :style="{ objectPosition: tokohFocalPosition(cand) }"
              class="w-full h-full object-cover"
              loading="lazy"
            />
            <IconUser v-else class="w-4 h-4 text-muted-foreground" />
          </div>

          <div class="min-w-0 flex-1">
            <div class="text-xs font-semibold leading-snug truncate">
              {{ cand.name }}
            </div>
            <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[11px] text-muted-foreground">
              <span v-if="cand.role_label" class="truncate max-w-full">{{ cand.role_label }}</span>
              <span
                v-if="cand.role_category_label || cand.role_category"
                class="uppercase font-semibold text-isf-red text-[10px]"
              >
                • {{ cand.role_category_label || String(cand.role_category).replace(/-/g, ' ') }}
              </span>
            </div>
          </div>

          <span
            v-if="cand.slug === modelValue"
            class="absolute right-2.5 flex h-3.5 w-3.5 items-center justify-center text-foreground"
          >
            <IconCheck class="h-4 w-4" />
          </span>
        </button>
      </div>

      <div class="flex items-center justify-between pt-1.5 border-t border-border text-[11px] text-muted-foreground px-1">
        <span>Menampilkan {{ filteredCandidates.length }} dari {{ candidates.length }} sosok</span>
        <button
          v-if="searchQuery || selectedCategory"
          type="button"
          @click="searchQuery = ''; selectedCategory = ''"
          class="text-isf-red hover:underline font-medium cursor-pointer"
        >
          Reset filter
        </button>
      </div>
    </div>
  </div>
</template>
