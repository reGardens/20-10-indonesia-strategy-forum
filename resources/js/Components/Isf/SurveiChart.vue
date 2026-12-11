<script setup>
/**
 * SurveiChart.vue — Komponen Visualisasi Data Survei Interaktif menggunakan Apache ECharts
 * dengan filter segmen (Keseluruhan, Usia, Gender, Wilayah) serta Tabel Data Alternatif Aksesibel.
 */
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import * as echarts from 'echarts/core'
import { BarChart } from 'echarts/charts'
import {
  GridComponent,
  TooltipComponent,
  LegendComponent,
} from 'echarts/components'
import { CanvasRenderer, SVGRenderer } from 'echarts/renderers'
import {
  IconChartBar,
  IconTable,
  IconChevronDown,
  IconChevronUp,
} from '@tabler/icons-vue'
import { buildSurveyEChartsOption, getSegmentItemColor } from '@/Utils/surveyChartOption'

echarts.use([
  BarChart,
  GridComponent,
  TooltipComponent,
  LegendComponent,
  CanvasRenderer,
  SVGRenderer,
])

const props = defineProps({
  chartData: {
    type: Object,
    default: () => ({ segments: [] }),
  },
  surveyTitle: {
    type: String,
    default: 'Survei Opini Publik',
  },
  institution: {
    type: String,
    default: '',
  },
})

const segments = computed(() => props.chartData?.segments || [])
const activeSegmentId = ref('overall')
const showTable = ref(false)
const chartContainerRef = ref(null)
let chartInstance = null
let resizeObserver = null

const activeSegment = computed(() => {
  if (!segments.value || segments.value.length === 0) return null
  const found = segments.value.find((s) => (s.id || s.key) === activeSegmentId.value)
  return found || segments.value[0]
})

const hasChartItems = computed(() => {
  const seg = activeSegment.value
  return Boolean(seg?.items?.length || seg?.groups?.length)
})

const chartHeightPx = computed(() => {
  const seg = activeSegment.value
  if (seg?.items?.length) {
    return Math.max(220, seg.items.length * 52 + 48)
  }
  if (seg?.groups?.length) {
    return 320
  }
  return 240
})

function detectRenderer() {
  try {
    if (typeof document !== 'undefined') {
      const canvas = document.createElement('canvas')
      if (canvas && typeof canvas.getContext === 'function' && canvas.getContext('2d')) {
        return 'canvas'
      }
    }
  } catch {}
  return 'svg'
}

function renderChart() {
  if (!chartContainerRef.value || !activeSegment.value || !hasChartItems.value) {
    if (chartInstance) {
      chartInstance.dispose()
      chartInstance = null
    }
    return
  }

  const el = chartContainerRef.value
  const isDark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark')
  const option = buildSurveyEChartsOption(activeSegment.value, { isDark })
  if (!option) return

  if (!chartInstance) {
    const renderer = detectRenderer()
    const width = el.clientWidth || 640
    const height = chartHeightPx.value
    chartInstance = echarts.init(el, null, {
      renderer,
      width: width > 0 ? width : 640,
      height,
    })
  } else {
    chartInstance.resize({ height: chartHeightPx.value })
  }

  chartInstance.setOption(option, true)
}

watch(
  [activeSegment, chartHeightPx],
  async () => {
    await nextTick()
    renderChart()
  },
  { deep: true }
)

onMounted(async () => {
  await nextTick()
  renderChart()

  if (typeof ResizeObserver !== 'undefined' && chartContainerRef.value) {
    resizeObserver = new ResizeObserver(() => {
      chartInstance?.resize()
    })
    resizeObserver.observe(chartContainerRef.value)
  }
})

onBeforeUnmount(() => {
  if (resizeObserver) {
    resizeObserver.disconnect()
    resizeObserver = null
  }
  if (chartInstance) {
    chartInstance.dispose()
    chartInstance = null
  }
})
</script>

<template>
  <div class="border border-neutral-300 dark:border-neutral-800 bg-white dark:bg-neutral-900 p-5 sm:p-7 shadow-xs">
    <!-- Header: Title & Segment Selector Pills -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-neutral-200 dark:border-neutral-800">
      <div>
        <div class="flex items-center gap-2 text-xs font-ui tabular-nums font-bold tracking-widest text-isf-red uppercase mb-1">
          <IconChartBar class="w-4 h-4 shrink-0" />
          <span>Visualisasi Temuan Riset</span>
        </div>
        <h4 class="font-headline text-lg sm:text-xl font-bold text-neutral-950 dark:text-white">
          {{ activeSegment?.name || activeSegment?.label || 'Distribusi Jawaban Responden' }}
        </h4>
        <p v-if="institution" class="text-xs text-neutral-500 font-ui mt-0.5">
          Sumber Data: {{ institution }}
        </p>
      </div>

      <!-- Segment Filter Pills -->
      <div v-if="segments.length > 1" class="flex items-center gap-1.5 overflow-x-auto overflow-y-hidden isf-no-scrollbar pb-1 max-w-full">
        <button
          v-for="seg in segments"
          :key="seg.id || seg.key"
          type="button"
          @click="activeSegmentId = seg.id || seg.key"
          :class="[
            'px-3 py-1.5 rounded-lg text-xs font-semibold font-ui transition-all whitespace-nowrap cursor-pointer',
            (activeSegment?.id || activeSegment?.key) === (seg.id || seg.key)
              ? 'bg-isf-navy text-white shadow-xs'
              : 'bg-neutral-100 dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 hover:bg-neutral-200 dark:hover:bg-neutral-700'
          ]"
        >
          {{ seg.name || seg.label }}
        </button>
      </div>
    </div>

    <!-- Chart Body (Apache ECharts) -->
    <div class="py-5 space-y-4">
      <template v-if="hasChartItems">
        <div
          ref="chartContainerRef"
          class="echarts-survey-chart w-full select-none"
          :style="{ height: `${chartHeightPx}px` }"
          aria-label="Grafik visualisasi data hasil survei"
        />

        <!-- Ringkasan Angka Aksesibel -->
        <div
          v-if="activeSegment?.items"
          class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 pt-2 border-t border-neutral-100 dark:border-neutral-800 text-xs font-ui"
        >
          <div
            v-for="(item, idx) in activeSegment.items"
            :key="idx"
            class="inline-flex items-center gap-1.5"
          >
            <span
              class="w-2.5 h-2.5 rounded-full shrink-0"
              :style="{ backgroundColor: getSegmentItemColor(idx, item.color) }"
            />
            <span class="text-neutral-700 dark:text-neutral-300 font-medium">{{ item.label }}:</span>
            <span class="font-bold text-neutral-950 dark:text-white tabular-nums">{{ item.value }}%</span>
          </div>
        </div>
      </template>

      <div v-else class="text-center py-8 text-neutral-400 text-xs">
        Data grafik untuk segmen ini belum tersedia.
      </div>
    </div>

    <!-- ═══ ACCESSIBLE DATA TABLE TOGGLE ════════════════════════════════════ -->
    <div class="pt-4 border-t border-neutral-200 dark:border-neutral-800">
      <button
        type="button"
        @click="showTable = !showTable"
        :aria-expanded="showTable"
        aria-controls="isf-survey-accessible-table"
        class="inline-flex items-center gap-2 text-xs font-ui font-semibold text-neutral-600 dark:text-neutral-400 hover:text-neutral-900 dark:hover:text-white transition-colors cursor-pointer py-1"
      >
        <IconTable class="w-4 h-4 text-isf-red shrink-0" />
        <span>{{ showTable ? 'Sembunyikan Tabel Alternatif' : 'Tampilkan Tabel Alternatif (Untuk Aksesibilitas & Pembaca Layar)' }}</span>
        <component :is="showTable ? IconChevronUp : IconChevronDown" class="w-3.5 h-3.5 shrink-0" />
      </button>

      <div
        v-show="showTable"
        id="isf-survey-accessible-table"
        class="mt-3 overflow-x-auto border border-neutral-200 dark:border-neutral-800 bg-[#FBF9F4] dark:bg-neutral-950 p-2"
      >
        <table class="w-full text-left font-ui text-xs border-collapse">
          <caption class="sr-only">
            Tabel rekapitulasi data hasil survei: {{ surveyTitle }} - Segmen {{ activeSegment?.name || activeSegment?.label }}
          </caption>
          <thead>
            <tr class="border-b border-neutral-300 dark:border-neutral-800 text-neutral-600 dark:text-neutral-400 bg-neutral-200/50 dark:bg-neutral-900/50 text-[10px] uppercase tracking-wider">
              <th scope="col" class="py-2.5 px-3 font-semibold">Kategori / Opsi Tanggapan</th>
              <th scope="col" class="py-2.5 px-3 font-semibold text-right">Persentase (%)</th>
              <th scope="col" class="py-2.5 px-3 font-semibold text-center">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800/80">
            <template v-if="activeSegment?.items">
              <tr v-for="(it, idx) in activeSegment.items" :key="idx" class="hover:bg-black/5 dark:hover:bg-white/5">
                <td class="py-2 px-3 font-medium text-neutral-800 dark:text-neutral-200">
                  {{ it.label }}
                </td>
                <td class="py-2 px-3 text-right font-ui tabular-nums font-bold text-neutral-900 dark:text-white">
                  {{ it.value }}%
                </td>
                <td class="py-2 px-3 text-center text-[10px] text-neutral-500 font-ui tabular-nums">
                  Terbit
                </td>
              </tr>
            </template>

            <template v-else-if="activeSegment?.groups">
              <template v-for="(grp, gIdx) in activeSegment.groups" :key="gIdx">
                <tr class="bg-neutral-200/30 dark:bg-neutral-800/40 font-bold text-neutral-900 dark:text-white">
                  <td colspan="3" class="py-2 px-3 uppercase tracking-wider text-[10px]">
                    {{ grp.name }}
                  </td>
                </tr>
                <tr v-for="(it, iIdx) in grp.items" :key="`${gIdx}-${iIdx}`" class="hover:bg-black/5 dark:hover:bg-white/5">
                  <td class="py-1.5 px-3 pl-6 text-neutral-700 dark:text-neutral-300">
                    {{ it.label }}
                  </td>
                  <td class="py-1.5 px-3 text-right font-ui tabular-nums font-bold text-neutral-900 dark:text-white">
                    {{ it.value }}%
                  </td>
                  <td class="py-1.5 px-3 text-center text-[10px] text-neutral-500 font-ui tabular-nums">
                    Terbit
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
