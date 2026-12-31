<script setup>
import { IconSearch, IconX } from '@tabler/icons-vue'
import DatePicker from '@/Components/UI/DatePicker.vue'

defineProps({
  searchQuery: {
    type: String,
    default: '',
  },
  selectedDate: {
    type: String,
    default: '',
  },
  placeholder: {
    type: String,
    default: 'Cari artikel...',
  },
})

const emit = defineEmits(['update:searchQuery', 'update:selectedDate', 'reset'])
</script>

<template>
  <div class="bg-white py-2 sm:py-3.5 border-b border-neutral-200/70 sm:border-b-0">
    <div class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 sm:px-6 md:px-8 xl:px-12">
      <div class="flex flex-col sm:flex-row sm:flex-nowrap items-stretch sm:items-center sm:justify-end gap-2 sm:gap-3">
        <!-- Search Input -->
        <div class="relative w-full sm:w-64 md:w-72">
          <IconSearch
            class="w-3.5 h-3.5 text-neutral-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
          />
          <input
            :value="searchQuery"
            type="text"
            :placeholder="placeholder"
            :aria-label="placeholder"
            @input="emit('update:searchQuery', $event.target.value)"
            class="w-full h-8 pl-8 pr-7 bg-neutral-50 border border-neutral-200 text-xs text-neutral-900 placeholder-neutral-400 outline-none focus:bg-white focus:border-isf-red focus:ring-1 focus:ring-isf-red transition-all"
          />
          <button
            v-if="searchQuery"
            type="button"
            @click="emit('update:searchQuery', '')"
            class="absolute right-2 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-600 p-0.5 cursor-pointer"
            aria-label="Hapus kata kunci"
          >
            <IconX class="w-3.5 h-3.5" />
          </button>
        </div>

        <!-- Date Filter & Reset Button -->
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-1.5 shrink-0">
          <div class="flex items-center justify-between sm:justify-start gap-1.5 text-xs text-neutral-600 bg-neutral-50 h-8 pl-2.5 pr-1 border border-neutral-200 w-full sm:w-auto">
            <span class="font-medium text-[10px] text-neutral-500">Tanggal:</span>
            <DatePicker
              :model-value="selectedDate"
              aria-label="Filter tanggal publikasi"
              placeholder="dd/mm/yyyy"
              @update:model-value="emit('update:selectedDate', $event || '')"
              class="!h-7 !border-0 !bg-transparent !pl-1 !pr-7 !text-xs !font-ui !text-neutral-800 !w-full sm:!w-[126px] flex-1 sm:flex-none !ring-0"
            />
          </div>

          <button
            v-if="searchQuery || selectedDate"
            type="button"
            @click="emit('reset')"
            class="text-xs text-isf-red hover:underline font-medium px-1.5 py-1 cursor-pointer shrink-0 self-end sm:self-auto"
          >
            Reset
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
