<script setup>
/**
 * PolicyBriefCard.vue — Kartu Ringkasan Risalah Kebijakan & Dokumen Publik.
 *
 * Dibuat simpel terinspirasi standar peraturan.bpk.go.id:
 * - Title (Judul Risalah Kebijakan / Regulasi)
 * - Sub Title / Kicker Kategori (Ekonomi, Kesehatan, dsb)
 * - Tanggal publikasi / penetapan
 * - Baris bawah sejajar (between):
 *   - Kiri: Sumber / Afiliasi Lembaga
 *   - Kanan: CTA Unduh Dokumen (Tautan Google Drive PDF)
 */
import { computed } from 'vue'
import {
  IconDownload,
  IconBuilding,
  IconCalendar,
} from '@tabler/icons-vue'

const props = defineProps({
  brief: {
    type: Object,
    required: true,
  },
  isDark: {
    type: Boolean,
    default: false,
  },
  compact: {
    type: Boolean,
    default: false,
  },
})

const sectorLabels = {
  ekonomi: { name: 'Ekonomi & Fiskal', bg: 'bg-blue-600/10 text-blue-700 border-blue-200' },
  kesehatan: { name: 'Kesehatan', bg: 'bg-emerald-600/10 text-emerald-700 border-emerald-200' },
  pendidikan: { name: 'Pendidikan', bg: 'bg-amber-600/10 text-amber-700 border-amber-200' },
  pertahanan: { name: 'Pertahanan', bg: 'bg-slate-600/10 text-slate-700 border-slate-200' },
  lingkungan: { name: 'Lingkungan & Energi', bg: 'bg-teal-600/10 text-teal-700 border-teal-200' },
}

const sectorBadge = computed(() => {
  const key = props.brief.sector?.toLowerCase()
  return sectorLabels[key] || { name: props.brief.sector || 'Kebijakan Publik', bg: 'bg-neutral-100 text-neutral-700 border-neutral-200' }
})
</script>

<template>
  <article
    :class="[
      'transition-all duration-200 flex flex-col justify-between',
      compact
        ? 'py-3 px-0 lg:p-4 lg:rounded-lg lg:border'
        : 'rounded-xl border p-5 sm:p-6 shadow-2xs hover:shadow-md',
      isDark
        ? 'bg-neutral-900/90 border-neutral-800 text-neutral-100'
        : compact
          ? 'bg-white lg:border-neutral-200/90 text-neutral-900 lg:hover:border-neutral-300'
          : 'bg-white border-neutral-200/90 text-neutral-900 hover:border-neutral-300'
    ]"
  >
    <!-- Content Card: Title, Subtitle/Penulis, Tanggal -->
    <div :class="compact ? 'flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between lg:block' : ''">
      <div class="min-w-0 flex-1">
        <!-- Title -->
        <h3
          :class="[
            'font-headline font-bold tracking-tight leading-snug line-clamp-2 group-hover:text-isf-red transition-colors',
            compact ? 'text-sm sm:text-[15px]' : 'text-base sm:text-lg',
            isDark ? 'text-white' : 'text-neutral-900'
          ]"
        >
          {{ brief.title }}
        </h3>

        <!-- Meta ringkas saat compact: Penyusun · Tanggal · Sumber -->
        <div
          v-if="compact"
          class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-neutral-500 font-space-grotesk"
        >
          <span v-if="brief.author" class="truncate max-w-full">
            Penyusun: <strong :class="isDark ? 'text-neutral-300' : 'text-neutral-700'">{{ brief.author }}</strong>
          </span>
          <span v-if="brief.author" class="text-neutral-300">•</span>
          <span class="inline-flex items-center gap-1 font-mono text-[10px] sm:text-[11px] shrink-0">
            <IconCalendar class="w-3 h-3 text-neutral-400 shrink-0" />
            <span>{{ brief.published_at_formatted || brief.published_at || '2026' }}</span>
          </span>
          <span class="text-neutral-300 hidden sm:inline">•</span>
          <span class="truncate text-[10px] sm:text-[11px] lg:hidden" :title="brief.institution || 'Sekretariat Riset ISF'">
            Sumber: {{ brief.institution || 'Sekretariat Riset ISF' }}
          </span>
        </div>

        <!-- Default (non-compact) metadata -->
        <template v-else>
          <p v-if="brief.author" class="text-xs text-neutral-500 font-space-grotesk mt-1 line-clamp-1">
            Penyusun: <strong :class="isDark ? 'text-neutral-300' : 'text-neutral-700'">{{ brief.author }}</strong>
          </p>
          <div class="mt-2.5 flex items-center gap-1.5 text-xs text-neutral-500 font-mono">
            <IconCalendar class="w-3.5 h-3.5 text-neutral-400 shrink-0" />
            <span>{{ brief.published_at_formatted || brief.published_at || '2026' }}</span>
          </div>
        </template>
      </div>

      <!-- Compact mobile/tablet action inline -->
      <a
        v-if="compact"
        :href="brief.pdf_path || '#'"
        target="_blank"
        rel="noopener noreferrer"
        class="lg:hidden inline-flex items-center gap-1 px-2.5 py-1.5 rounded text-[11px] font-space-grotesk font-bold text-white bg-isf-red hover:bg-[#b50500] transition-colors shrink-0 self-start sm:self-center cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red"
      >
        <IconDownload class="w-3 h-3" />
        <span>Unduh PDF</span>
      </a>
    </div>

    <!-- Bottom Row: Sumber (Kiri) Between CTA Unduh Dokumen (Kanan) -->
    <div
      :class="[
        compact ? 'hidden lg:flex mt-3 pt-2.5 border-t items-center justify-between gap-2 text-xs' : 'mt-4 pt-3.5 border-t flex items-center justify-between gap-3 text-xs',
        isDark ? 'border-neutral-800' : 'border-neutral-100'
      ]"
    >
      <!-- Sumber di Kiri -->
      <div class="flex items-center gap-1.5 min-w-0 flex-1 text-neutral-500">
        <IconBuilding class="w-3.5 h-3.5 shrink-0 opacity-70" />
        <span class="truncate text-[11px]" :title="brief.institution || 'Sekretariat Riset ISF'">
          Sumber: {{ brief.institution || 'Sekretariat Riset ISF' }}
        </span>
      </div>

      <!-- CTA Unduh Dokumen (Tautan Google Drive PDF) di Kanan -->
      <a
        :href="brief.pdf_path || '#'"
        target="_blank"
        rel="noopener noreferrer"
        :class="[
          'inline-flex items-center gap-1.5 rounded-lg font-space-grotesk font-bold text-white bg-isf-red hover:bg-[#b50500] transition-colors shrink-0 shadow-2xs cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red',
          compact ? 'px-2.5 py-1 text-[11px]' : 'px-3 py-1.5 text-xs'
        ]"
      >
        <IconDownload class="w-3.5 h-3.5" />
        <span>Unduh PDF</span>
      </a>
    </div>
  </article>
</template>
