<script setup>
import { Badge } from '@/Components/UI'
import { useI18n } from '@/Composables/useI18n'

const { t } = useI18n()

const props = defineProps({
  status: { type: String, default: 'draf' }
})
</script>

<template>
  <Badge
    :class="[
      status === 'terbit'
        ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30'
        : status === 'ditolak'
          ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/30'
          : status === 'hide'
            ? 'bg-amber-500/10 text-amber-700 dark:text-amber-400 border border-amber-500/30'
            : 'bg-slate-500/10 text-slate-600 dark:text-slate-400 border border-slate-500/20'
    ]"
    class="pointer-events-none select-none text-[9px] font-medium px-1.5 py-0.5 rounded-full capitalize"
  >
    <span
      :class="[
        'w-1.5 h-1.5 rounded-full mr-1 inline-block',
        status === 'terbit'
          ? 'bg-emerald-500'
          : status === 'ditolak'
            ? 'bg-rose-500'
            : status === 'hide'
              ? 'bg-amber-500'
              : 'bg-slate-400'
      ]"
    />
    {{ status === 'terbit' ? t('status.terbit') : status === 'ditolak' ? t('status.ditolak') : status === 'hide' ? 'Hide' : t('status.draf') }}
  </Badge>
</template>
