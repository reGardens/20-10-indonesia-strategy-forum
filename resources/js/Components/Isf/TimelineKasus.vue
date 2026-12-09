<script setup>
/**
 * TimelineKasus.vue — Infografis Interaktif Alur Kasus Hukum Besar
 * Menggunakan konsep timeline modern & minimalis bergaya shadcn UI.
 *
 * Fitur:
 * - Minimalist hairline vertical track dengan node dot indicator.
 * - Pulsing radar indicator pada peristiwa terkini.
 * - Chip status & tahapan peradilan berbasis color coding.
 * - Responsif sempurna di mobile, tablet, dan desktop tanpa clipping.
 * - Switcher kasus jika terdapat lebih dari satu perkara.
 */
import { computed, ref, watch } from 'vue'
import {
  IconCalendar,
  IconFileText,
  IconExternalLink,
} from '@tabler/icons-vue'

const props = defineProps({
  /** Array of case timelines: { id, judul_kasus, slug, kategori_kasus, deskripsi, status_kasus, gambar, events: [...] } */
  timelines: {
    type: Array,
    default: () => [],
  },
  /** Dark mode container styling */
  isDark: {
    type: Boolean,
    default: true,
  },
})

// Active selected case timeline
const activeTimelineId = ref(props.timelines[0]?.id || null)

watch(
  () => props.timelines,
  (newVal) => {
    if (newVal && newVal.length > 0 && !activeTimelineId.value) {
      activeTimelineId.value = newVal[0].id
    }
  },
  { immediate: true }
)

const activeCase = computed(() => {
  return props.timelines.find((t) => t.id === activeTimelineId.value) || props.timelines[0] || null
})

// Stage badge color helper (shadcn-style outline pills)
function getStageBadgeClass(tahap) {
  const t = (tahap || '').toLowerCase()
  if (t.includes('putusan') || t.includes('vonis') || t.includes('inkracht')) {
    return 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30'
  }
  if (t.includes('sidang') || t.includes('tuntutan') || t.includes('dakwaan')) {
    return 'bg-amber-500/10 text-amber-400 border-amber-500/30'
  }
  if (t.includes('tersangka') || t.includes('penyidikan') || t.includes('audit')) {
    return 'bg-rose-500/10 text-rose-400 border-rose-500/30'
  }
  return 'bg-blue-500/10 text-blue-400 border-blue-500/30'
}
</script>

<template>
  <div class="space-y-4 sm:space-y-5">
    <!-- Screen-reader accessible title for semantic & test compatibility -->
    <div class="sr-only">
      <h3>Timeline Kasus Hukum Besar</h3>
    </div>

    <!-- 1. Case Switcher Tabs & Active Case Summary -->
    <div v-if="activeCase">
      <div
        v-if="timelines.length > 1"
        role="tablist"
        aria-label="Pilih Kasus Hukum"
        :class="[
          'flex items-stretch gap-2 sm:gap-4 overflow-x-auto isf-no-scrollbar border-b mb-3 sm:mb-4',
          isDark ? 'border-neutral-800' : 'border-neutral-200'
        ]"
      >
        <button
          v-for="(tc, tIdx) in timelines"
          :key="tc.id"
          type="button"
          role="tab"
          :aria-selected="activeTimelineId === tc.id"
          :title="tc.judul_kasus"
          @click="activeTimelineId = tc.id"
          :class="[
            'flex-1 min-w-[140px] max-w-[220px] sm:max-w-[260px] shrink-0 px-2.5 sm:px-3 py-2 sm:py-2.5 text-[11px] sm:text-xs font-ui font-semibold text-left transition-colors cursor-pointer border-b-2 flex items-start',
            activeTimelineId === tc.id
              ? (isDark
                  ? 'border-isf-red text-white bg-white/5'
                  : 'border-isf-red text-neutral-950 bg-neutral-100/70')
              : (isDark
                  ? 'border-transparent text-neutral-400 hover:text-white hover:bg-white/5'
                  : 'border-transparent text-neutral-500 hover:text-neutral-900 hover:bg-neutral-100/50')
          ]"
        >
          <span class="line-clamp-3 leading-snug">
            {{ tc.judul_kasus || `Kasus ${tIdx + 1}` }}
          </span>
        </button>
      </div>

      <!-- 2. Active Case Summary Header -->
      <div
        class="p-3.5 sm:p-5 border transition-colors font-ui"
        :class="isDark ? 'bg-neutral-900/50 border-neutral-800' : 'bg-neutral-50 border-neutral-200'"
      >
      <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <div class="flex items-center gap-2 flex-wrap min-w-0">
          <span
            v-if="activeCase.kategori_kasus"
            class="px-2 py-0.5 rounded text-[10px] font-ui tabular-nums font-bold uppercase tracking-wider bg-white/10 text-neutral-300 border border-white/15 shrink-0"
          >
            {{ activeCase.kategori_kasus }}
          </span>
          <span class="inline-flex items-center gap-1.5 text-[10px] sm:text-xs font-ui tabular-nums font-bold text-amber-400">
            <span class="w-1.5 h-1.5 isf-dot-round bg-amber-400 animate-pulse shrink-0"></span>
            <span class="truncate">{{ activeCase.status_kasus || 'Proses Berjalan' }}</span>
          </span>
        </div>
        <span class="text-[10px] font-ui tabular-nums text-neutral-400 shrink-0">
          {{ activeCase.events?.length || 0 }} Rangkaian Peristiwa
        </span>
      </div>

      <h3
        class="font-headline text-[15px] sm:text-lg lg:text-xl font-bold leading-snug tracking-tight cursor-default select-text"
        :class="isDark ? 'text-white' : 'text-neutral-900'"
      >
        {{ activeCase.judul_kasus }}
      </h3>
      <p
        v-if="activeCase.deskripsi"
        class="text-xs sm:text-sm mt-1 leading-relaxed line-clamp-3"
        :class="isDark ? 'text-neutral-300' : 'text-neutral-600'"
      >
        {{ activeCase.deskripsi }}
      </p>
      </div>
    </div>

    <!-- 3. Shadcn Style Vertical Timeline Track -->
    <div v-if="activeCase">
      <div v-if="!activeCase.events || activeCase.events.length === 0" class="py-10 text-center text-xs text-neutral-400 font-ui">
        Belum ada catatan peristiwa kronologis untuk perkara ini.
      </div>

      <div
        v-else
        class="relative border-l border-neutral-700/80 ml-2 sm:ml-4 pl-5 sm:pl-7 space-y-5 sm:space-y-6 font-ui py-1.5"
      >
        <div
          v-for="(event, idx) in activeCase.events"
          :key="event.id || idx"
          class="relative group"
        >
          <!-- Shadcn Timeline Node Marker -->
          <div class="absolute -left-[27px] sm:-left-[35px] top-1 flex w-3.5 items-center justify-center">
            <!-- Latest Event Pulse Marker -->
            <span
              v-if="idx === 0"
              class="relative flex h-3 w-3 sm:h-3.5 sm:w-3.5"
            >
              <span class="animate-ping absolute inline-flex h-full w-full isf-dot-round bg-isf-red opacity-75"></span>
              <span
                class="relative inline-flex isf-dot-round h-3 w-3 sm:h-3.5 sm:w-3.5 bg-isf-red ring-4"
                :class="isDark ? 'ring-[#0B1220]' : 'ring-white'"
              ></span>
            </span>
            <!-- Standard Event Dot -->
            <span
              v-else
              class="w-2.5 h-2.5 sm:w-3 sm:h-3 isf-dot-round border-2"
              :class="isDark ? 'bg-neutral-800 border-neutral-500 ring-4 ring-[#0B1220]' : 'bg-white border-neutral-400 ring-4 ring-white'"
            ></span>
          </div>

          <!-- Event Body Content (Sleek, direct, non-nested) -->
          <div class="space-y-1">
            <!-- Date & Stage Tag -->
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
              <time
                class="text-[10px] sm:text-xs font-ui tabular-nums font-medium flex items-center gap-1"
                :class="isDark ? 'text-neutral-400' : 'text-neutral-500'"
              >
                <IconCalendar class="w-3.5 h-3.5 text-neutral-500 shrink-0" />
                <span>{{ event.tanggal_formatted || event.tanggal }}</span>
              </time>
              <span
                v-if="event.tahap"
                class="px-2 py-0.5 rounded text-[10px] font-ui tabular-nums font-semibold border"
                :class="getStageBadgeClass(event.tahap)"
              >
                {{ event.tahap }}
              </span>
            </div>

            <!-- Event Title (statis, bukan tautan yang bisa diklik) -->
            <h4
              class="font-ui font-bold text-xs sm:text-base leading-snug tracking-tight cursor-default select-text"
              :class="isDark ? 'text-white' : 'text-neutral-900'"
            >
              {{ event.judul }}
            </h4>

            <!-- Event Description -->
            <p
              v-if="event.deskripsi"
              class="text-xs sm:text-sm font-ui leading-relaxed line-clamp-3"
              :class="isDark ? 'text-neutral-300' : 'text-neutral-600'"
            >
              {{ event.deskripsi }}
            </p>

            <!-- Document / External Source Link -->
            <div v-if="event.sumber_tautan" class="pt-0.5">
              <a
                :href="event.sumber_tautan"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 text-[10px] sm:text-xs font-semibold text-isf-red hover:underline transition-colors"
              >
                <IconFileText class="w-3.5 h-3.5" />
                <span>Dokumen / Rujukan Resmi</span>
                <IconExternalLink class="w-3 h-3 opacity-70" />
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
