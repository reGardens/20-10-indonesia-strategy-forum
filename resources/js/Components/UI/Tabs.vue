<script setup>
/**
 * Tabs — reusable tab container (varian underline tunggal di seluruh CMS).
 *
 * Usage:
 *   <Tabs v-model="activeTab" :tabs="[{ key: 'konten', label: 'Konten' }, { key: 'member', label: 'Member' }]" />
 *   <div v-if="activeTab === 'konten'"> ... </div>
 */
defineProps({
  /** Currently active tab key */
  modelValue: { type: String, required: true },
  /**
   * Array of tab definitions: [{ key: string, label: string, badge?: string | number }]
   */
  tabs: { type: Array, required: true },
  /** Dipertahankan opsional untuk kompatibilitas pemanggil lama; seluruh tab selalu menggunakan varian underline */
  variant: { type: String, default: 'underline' }
})

const emit = defineEmits(['update:modelValue'])
</script>

<template>
  <!-- Underline variant (standar tunggal CMS) -->
  <div class="flex items-center border-b border-border gap-0 overflow-x-auto overflow-y-hidden isf-no-scrollbar max-w-full">
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      @click="emit('update:modelValue', tab.key)"
      :class="[
        'flex items-center gap-1.5 px-3 py-2 sm:px-4 text-xs font-semibold transition-colors select-none border-b-2 whitespace-nowrap shrink-0 cursor-pointer',
        modelValue === tab.key
          ? 'border-red-600 text-red-600 dark:text-red-400'
          : 'border-transparent text-muted-foreground hover:text-foreground'
      ]"
    >
      <slot :name="`icon-${tab.key}`" />
      <span>{{ tab.label }}</span>
      <span
        v-if="tab.badge !== undefined && tab.badge !== null"
        :class="[
          'px-1.5 py-0.5 text-[10px] rounded-full font-mono font-bold leading-none',
          modelValue === tab.key
            ? 'bg-red-500/15 text-red-600 dark:text-red-400'
            : 'bg-muted text-muted-foreground',
        ]"
      >
        {{ tab.badge }}
      </span>
    </button>
  </div>

  <!-- Default slot: tab content panels rendered by parent -->
  <slot />
</template>
