<script setup>
/**
 * TokohSurveyEChart.vue — Visualisasi 7 Parameter Survei Sosok Politik menggunakan Apache ECharts.
 * Konsisten dengan komponen grafik ISF lainnya (SurveiChart.vue), lengkap dengan tooltip standar
 * dan label predikat kualitatif (Sangat Baik, Baik, Biasa Saja, Buruk, Buruk Sekali, Data Belum Cukup).
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import * as echarts from 'echarts/core'
import { BarChart } from 'echarts/charts'
import { GridComponent, TooltipComponent } from 'echarts/components'
import { CanvasRenderer, SVGRenderer } from 'echarts/renderers'
import { IconAlertTriangle, IconInfoCircle } from '@tabler/icons-vue'
import { Badge, Tooltip } from '@/Components/UI'

echarts.use([BarChart, GridComponent, TooltipComponent, CanvasRenderer, SVGRenderer])

const props = defineProps({
  parameters: { type: Array, default: () => [] },
  scores: { type: Object, default: () => ({}) },
  trackLabel: { type: String, default: 'Skor' },
  barColor: { type: String, default: '#0B1220' },
  placeholderScores: { type: Array, default: null },
  emptyMessage: { type: String, default: 'Belum ada data suara / bukti AI untuk periode ini' },
})

const chartRef = ref(null)
let chartInstance = null
let resizeObserver = null

function getPredicateMeta(score100) {
  if (score100 === null || score100 === undefined || Number.isNaN(Number(score100))) {
    return { label: 'Data Belum Cukup', color: '#52525B', bg: '#F4F4F5' }
  }
  if (score100 >= 81) return { label: 'Sangat Baik', color: '#FFFFFF', bg: '#15803D' }
  if (score100 >= 61) return { label: 'Baik', color: '#166534', bg: '#DCFCE7' }
  if (score100 >= 41) return { label: 'Biasa Saja', color: '#92400E', bg: '#FEF3C7' }
  if (score100 >= 21) return { label: 'Buruk', color: '#9A3412', bg: '#FFEDD5' }
  return { label: 'Buruk Sekali', color: '#B91C1C', bg: '#FEE2E2' }
}

const rows = computed(() => {
  return (props.parameters || []).map((param, idx) => {
    let raw = props.scores?.[param.key]
    if ((raw === null || raw === undefined) && Array.isArray(props.placeholderScores)) {
      raw = props.placeholderScores[idx % props.placeholderScores.length]
    }
    const hasScore = raw !== null && raw !== undefined && !Number.isNaN(Number(raw))
    const score100 = hasScore ? Math.round(Number(raw) * 10) : null
    const predicate = getPredicateMeta(score100)

    return {
      index: idx + 1,
      key: param.key,
      label: param.label,
      definition: param.definition || '',
      score100,
      predicate,
    }
  })
})

const chartRows = computed(() => rows.value.filter((r) => r.score100 !== null))
const missingRows = computed(() => rows.value.filter((r) => r.score100 === null))
const isAllEmpty = computed(() => chartRows.value.length === 0 && missingRows.value.length > 0)

const chartHeightPx = computed(() => {
  const count = chartRows.value.length
  if (count === 0) return 0
  return Math.max(210, count * 52 + 24)
})

function wrapAxisLabelMax3Lines(label, maxCharsPerLine = 14) {
  const words = String(label || '').trim().split(/\s+/).filter(Boolean)
  if (words.length === 0) return ''
  const lines = []
  let current = ''
  for (const w of words) {
    const candidate = current ? `${current} ${w}` : w
    if (candidate.length <= maxCharsPerLine) {
      current = candidate
    } else {
      if (current) lines.push(current)
      current = w
    }
  }
  if (current) lines.push(current)

  if (lines.length <= 3) return lines.join('\n')
  const tail = lines[2] || ''
  const truncated = tail.length > maxCharsPerLine - 1
    ? tail.slice(0, Math.max(1, maxCharsPerLine - 1))
    : tail
  return [lines[0], lines[1], `${truncated}…`].join('\n')
}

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
  if (!chartRef.value || chartRows.value.length === 0) {
    if (chartInstance) {
      chartInstance.dispose()
      chartInstance = null
    }
    return
  }

  const el = chartRef.value
  const reversed = [...chartRows.value].reverse()
  const option = {
    animationDuration: 450,
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: '#0B1220',
      borderColor: '#1f3c63',
      borderWidth: 1,
      padding: [10, 14],
      extraCssText: 'box-shadow: 0 10px 25px rgba(11,18,32,0.28); border-radius: 0;',
      textStyle: { color: '#FFFFFF', fontSize: 12 },
      formatter: (params) => {
        const p = Array.isArray(params) ? params[0] : params
        const row = p?.data?.meta
        if (!row) return ''
        const defHtml = row.definition
          ? `<div style="margin-top:4px;max-width:240px;white-space:normal;color:#CBD5E1;font-size:11px;line-height:1.35;">${row.definition}</div>`
          : ''
        return `<strong>${row.label}</strong><br/>${props.trackLabel}: <b>${row.score100}/100 (${row.predicate.label})</b>${defHtml}`
      },
    },
    grid: {
      left: 0,
      right: 112,
      top: 2,
      bottom: 16,
      containLabel: true,
    },
    xAxis: {
      type: 'value',
      min: 0,
      max: 100,
      interval: 25,
      axisLabel: {
        color: '#6B7280',
        fontSize: 10,
      },
      splitLine: {
        lineStyle: { color: 'rgba(0,0,0,0.06)' },
      },
    },
    yAxis: {
      type: 'category',
      data: reversed.map((r) => r.label),
      axisLabel: {
        color: '#171717',
        fontSize: 11.5,
        fontWeight: 600,
        lineHeight: 14,
        formatter: (value) => wrapAxisLabelMax3Lines(value, 14),
      },
      axisLine: {
        lineStyle: { color: 'rgba(0,0,0,0.08)' },
      },
      axisTick: { show: false },
    },
    series: [
      {
        type: 'bar',
        barMaxWidth: 20,
        data: reversed.map((r) => ({
          value: r.score100,
          meta: r,
          itemStyle: {
            color: props.barColor,
            borderRadius: [0, 4, 4, 0],
          },
          label: {
            show: true,
            position: 'right',
            distance: 6,
            formatter: () => `{score|${r.score100}/100} {pred|${r.predicate.label}}`,
            rich: {
              score: {
                color: '#0B1220',
                fontWeight: 700,
                fontSize: 11,
              },
              pred: {
                backgroundColor: r.predicate.bg,
                color: r.predicate.color,
                fontWeight: 700,
                fontSize: 10,
                padding: [2, 5],
                borderRadius: 2,
              },
            },
          },
        })),
      },
    ],
  }

  if (!chartInstance) {
    const renderer = detectRenderer()
    const width = el.clientWidth || 540
    chartInstance = echarts.init(el, null, {
      renderer,
      width: width > 0 ? width : 540,
      height: chartHeightPx.value,
    })
  } else {
    chartInstance.resize({ height: chartHeightPx.value })
  }

  chartInstance.setOption(option, true)
}

watch(
  [rows, () => props.barColor, chartHeightPx],
  async () => {
    await nextTick()
    renderChart()
  },
  { deep: true },
)

onMounted(async () => {
  await nextTick()
  renderChart()

  if (typeof ResizeObserver !== 'undefined' && chartRef.value) {
    resizeObserver = new ResizeObserver(() => {
      chartInstance?.resize()
    })
    resizeObserver.observe(chartRef.value)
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
  <div class="space-y-3">
    <div
      v-if="chartRows.length > 0"
      ref="chartRef"
      class="w-full"
      :style="{ height: `${chartHeightPx}px` }"
    ></div>

    <!-- Semua 7 parameter masih kosong (0 suara / semua bukti AI null): 1 empty state lembut & baris redup tanpa 7 badge oranye berulang -->
    <template v-if="isAllEmpty">
      <div
        data-testid="tokoh-echart-empty-banner"
        class="bg-neutral-50 border border-neutral-200 px-3 py-2.5 flex items-center gap-2 text-xs text-neutral-600"
      >
        <IconInfoCircle class="w-4 h-4 text-neutral-400 shrink-0" />
        <span>{{ emptyMessage }}</span>
      </div>
      <div class="divide-y divide-neutral-100 border border-neutral-200/70 bg-neutral-50/40">
        <div
          v-for="row in missingRows"
          :key="`empty-${row.key}`"
          class="px-3 py-2 flex items-center justify-between gap-2 text-xs text-neutral-400"
        >
          <div class="flex items-center gap-1.5 min-w-0">
            <span class="font-medium text-neutral-500 truncate">{{ row.label }}</span>
            <Tooltip v-if="row.definition" :content="row.definition" side="top">
              <span class="text-neutral-300 hover:text-neutral-500 inline-flex items-center cursor-help">
                <IconInfoCircle class="w-3.5 h-3.5 shrink-0" />
              </span>
            </Tooltip>
          </div>
          <span class="font-mono font-semibold text-neutral-400 tabular-nums shrink-0">—</span>
        </div>
      </div>
    </template>

    <!-- Sebagian parameter tersedia dan sebagian belum cukup bukti: tetap tampilkan Data Belum Cukup pada baris terkait -->
    <div v-else-if="missingRows.length > 0" class="space-y-2">
      <div
        v-for="row in missingRows"
        :key="`missing-${row.key}`"
        class="bg-neutral-50 border border-dashed border-neutral-300 px-3 py-2 flex items-center justify-between gap-2 text-xs"
      >
        <div class="flex items-center gap-1.5 min-w-0">
          <span class="font-semibold text-neutral-800 truncate">{{ row.label }}</span>
          <Tooltip v-if="row.definition" :content="row.definition" side="top">
            <span class="text-neutral-400 hover:text-isf-navy inline-flex items-center cursor-help">
              <IconInfoCircle class="w-3.5 h-3.5 shrink-0" />
            </span>
          </Tooltip>
        </div>
        <Badge variant="outline" class="text-[10px] font-semibold bg-amber-500/10 text-amber-700 border-amber-500/30 gap-1 shrink-0">
          <IconAlertTriangle class="w-3 h-3 shrink-0" />
          <span>Data Belum Cukup</span>
        </Badge>
      </div>
    </div>
  </div>
</template>
