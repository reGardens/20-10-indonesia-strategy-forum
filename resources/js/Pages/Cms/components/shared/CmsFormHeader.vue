<script setup>
/**
 * CmsFormHeader — Header standar responsif untuk halaman Create/Edit/Detail CMS.
 * Di layar mobile judul & tombol aksi tersusun vertikal rapi tanpa terjepit.
 */
import { Link } from '@inertiajs/vue3'
import { Button } from '@/Components/UI'
import IconComponent from '@/Components/IconComponent/IconComponent.vue'

defineProps({
  backHref: {
    type: String,
    required: true
  },
  title: {
    type: String,
    required: true
  },
  subtitle: {
    type: String,
    default: ''
  },
  cancelHref: {
    type: String,
    default: ''
  },
  saveLabel: {
    type: String,
    default: ''
  },
  savingLabel: {
    type: String,
    default: 'Menyimpan...'
  },
  saving: {
    type: Boolean,
    default: false
  },
  disabled: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['save'])
</script>

<template>
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4 pb-4 border-b border-border">
    <div class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0">
      <Link :href="backHref" class="shrink-0 mt-0.5 sm:mt-0">
        <Button variant="outline" size="sm" class="h-8 w-8 p-0" aria-label="Kembali">
          <IconComponent name="ChevronLeft" :size="16" />
        </Button>
      </Link>
      <div class="min-w-0">
        <h1 class="text-lg sm:text-2xl font-bold tracking-tight text-foreground leading-tight">
          {{ title }}
        </h1>
        <p v-if="subtitle" class="text-xs text-muted-foreground mt-0.5 leading-relaxed">
          {{ subtitle }}
        </p>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 shrink-0">
      <slot name="actions">
        <Link v-if="cancelHref || backHref" :href="cancelHref || backHref">
          <Button variant="outline" size="sm" class="h-8 px-2.5 text-xs sm:h-9 sm:px-3">
            Batal
          </Button>
        </Link>
        <Button
          v-if="saveLabel"
          type="button"
          @click="emit('save')"
          :disabled="saving || disabled"
          class="h-8 px-3 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm"
        >
          <IconComponent v-if="saving" name="Refresh" :size="14" class="mr-1.5 animate-spin" />
          <IconComponent v-else name="Check" :size="14" class="mr-1.5" />
          {{ saving ? savingLabel : saveLabel }}
        </Button>
      </slot>
    </div>
  </div>
</template>
