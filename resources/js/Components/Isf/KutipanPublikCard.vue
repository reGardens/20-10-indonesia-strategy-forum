<script setup>
/**
 * KutipanPublikCard.vue — Komponen kartu kutipan tajam dari tokoh publik atau netizen
 * terkait isu strategis nasional dalam rubrik Opini Publik ISF.
 */
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { IconQuote, IconExternalLink, IconUserCheck, IconMessageCircle2 } from '@tabler/icons-vue'

const props = defineProps({
  quote: {
    type: Object,
    required: true,
  },
  theme: {
    type: String,
    default: 'dark', // 'dark' | 'light'
    validator: (v) => ['dark', 'light'].includes(v),
  },
})

const isTokoh = computed(() => {
  return props.quote?.tokoh_tipe === 'tokoh' || (!props.quote?.tokoh_tipe && props.quote?.tokoh_id)
})

const formattedDate = computed(() => {
  if (!props.quote?.tanggal_kutipan) return ''
  try {
    const d = new Date(props.quote.tanggal_kutipan)
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(d)
  } catch (e) {
    return props.quote.tanggal_kutipan
  }
})

const tokohSlug = computed(() => {
  return props.quote?.tokoh?.slug || null
})

const avatarUrl = computed(() => {
  return props.quote?.tokoh?.foto_url || null
})
</script>

<template>
  <div
    :class="[
      'relative flex flex-col justify-between rounded-lg border p-3.5 sm:p-4 transition-all duration-200',
      theme === 'dark'
        ? 'bg-neutral-900/90 border-neutral-800 hover:border-neutral-700 text-neutral-100'
        : 'bg-white border-neutral-200 hover:border-neutral-300 text-neutral-900 shadow-xs'
    ]"
  >
    <!-- Top Row: Badge & Issue Tag -->
    <div class="flex items-center justify-between gap-2 mb-2">
      <!-- Author Type Badge -->
      <span
        v-if="isTokoh"
        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold tracking-wide uppercase font-space-grotesk bg-amber-500/10 text-amber-600 border border-amber-500/25"
      >
        <IconUserCheck class="w-3 h-3 shrink-0" />
        Tokoh Publik
      </span>
      <span
        v-else
        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold tracking-wide uppercase font-space-grotesk bg-sky-500/10 text-sky-600 border border-sky-500/25"
      >
        <IconMessageCircle2 class="w-3 h-3 shrink-0" />
        Suara Netizen
      </span>

      <!-- Topic Pill -->
      <span
        v-if="quote.isu_terkait"
        class="text-[10px] sm:text-[11px] font-mono text-neutral-500 truncate max-w-[130px] sm:max-w-[170px]"
        :title="quote.isu_terkait"
      >
        #{{ quote.isu_terkait }}
      </span>
    </div>

    <!-- Quote Body (ringkas dengan garis aksen kiri) -->
    <blockquote
      class="font-newsreader italic text-[13px] sm:text-[15px] leading-snug sm:leading-relaxed border-l-2 border-isf-red/70 pl-3 line-clamp-3"
      :class="theme === 'dark' ? 'text-neutral-200' : 'text-neutral-800'"
    >
      "{{ quote.kutipan }}"
    </blockquote>

    <!-- Footer: Author Info & Source Link -->
    <div
      :class="[
        'mt-3 pt-2.5 border-t flex items-center justify-between gap-2.5',
        theme === 'dark' ? 'border-neutral-800/80' : 'border-neutral-100'
      ]"
    >
      <div class="flex items-center gap-2.5 min-w-0">
        <!-- Author Avatar or Placeholder -->
        <component
          :is="tokohSlug ? RouterLink : 'div'"
          :to="tokohSlug ? `/tokoh/${tokohSlug}` : undefined"
          class="shrink-0 group/avatar block"
        >
          <img
            v-if="avatarUrl"
            :src="avatarUrl"
            :alt="quote.tokoh_nama"
            class="w-8 h-8 isf-dot-round object-cover border border-neutral-300 group-hover/avatar:border-isf-red transition-colors"
          />
          <div
            v-else
            :class="[
              'w-8 h-8 isf-dot-round flex items-center justify-center font-bold text-[10px] font-space-grotesk border',
              isTokoh
                ? 'bg-amber-500/15 text-amber-700 border-amber-500/30'
                : 'bg-sky-500/15 text-sky-700 border-sky-500/30'
            ]"
          >
            {{ (quote.tokoh_nama || '?').substring(0, 2).toUpperCase() }}
          </div>
        </component>

        <!-- Author Name and Title -->
        <div class="min-w-0 flex-1">
          <component
            :is="tokohSlug ? RouterLink : 'div'"
            :to="tokohSlug ? `/tokoh/${tokohSlug}` : undefined"
            :class="[
              'block font-space-grotesk font-bold text-xs truncate',
              tokohSlug
                ? 'hover:text-isf-red transition-colors underline-offset-2 hover:underline'
                : '',
              theme === 'dark' ? 'text-white' : 'text-neutral-900'
            ]"
          >
            {{ quote.tokoh_nama }}
          </component>
          <p class="text-[10px] sm:text-[11px] text-neutral-500 font-space-grotesk truncate">
            {{ quote.tokoh_jabatan || (isTokoh ? 'Tokoh Publik' : 'Warga / Netizen') }}
          </p>
        </div>
      </div>

      <!-- Source Link & Date -->
      <div class="text-right shrink-0">
        <a
          v-if="quote.sumber_url"
          :href="quote.sumber_url"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1 text-[11px] font-space-grotesk text-isf-red hover:text-red-400 font-medium transition-colors"
          :title="`Buka sumber: ${quote.sumber_nama || 'Tautan'}`"
        >
          <span class="max-w-[90px] sm:max-w-[120px] truncate">{{ quote.sumber_nama || 'Sumber' }}</span>
          <IconExternalLink class="w-3 h-3 shrink-0" />
        </a>
        <span v-else-if="quote.sumber_nama" class="text-[11px] text-neutral-400 font-space-grotesk block truncate max-w-[110px]">
          {{ quote.sumber_nama }}
        </span>
        <span v-if="formattedDate" class="text-[10px] text-neutral-500 font-mono block mt-0.5">
          {{ formattedDate }}
        </span>
      </div>
    </div>
  </div>
</template>

