/**
 * Builder opsi Apache ECharts & palet warna otomatis untuk grafik Survei Opini Publik ISF.
 * Dipakai bersama oleh komponen tampilan web (SurveiChart.vue) dan generator PDF (surveyPdfGenerator.js).
 */

export const SURVEY_CHART_PALETTE = [
  '#16A34A',
  '#E10600',
  '#2563EB',
  '#F59E0B',
  '#7C3AED',
  '#0D9488',
  '#0B1220',
  '#64748B',
]

export function getSegmentItemColor(index, explicitColor) {
  if (explicitColor && typeof explicitColor === 'string' && explicitColor.trim() !== '') {
    return explicitColor
  }
  return SURVEY_CHART_PALETTE[index % SURVEY_CHART_PALETTE.length]
}

export function buildSurveyEChartsOption(segment, { isDark = false } = {}) {
  const textColor = isDark ? '#E5E7EB' : '#1F2937'
  const mutedTextColor = isDark ? '#9CA3AF' : '#6B7280'
  const splitLineColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.07)'

  if (Array.isArray(segment?.items) && segment.items.length > 0) {
    const itemsReversed = [...segment.items].reverse()
    const total = itemsReversed.length

    return {
      animationDuration: 500,
      tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
        formatter: (params) => {
          const p = Array.isArray(params) ? params[0] : params
          if (!p) return ''
          return `<strong>${p.name}</strong><br/>Persentase: <b>${p.value}%</b>`
        },
      },
      grid: {
        left: 16,
        right: 54,
        top: 16,
        bottom: 16,
        containLabel: true,
      },
      xAxis: {
        type: 'value',
        min: 0,
        max: 100,
        axisLabel: {
          color: mutedTextColor,
          fontSize: 11,
          formatter: '{value}%',
        },
        splitLine: {
          lineStyle: { color: splitLineColor },
        },
      },
      yAxis: {
        type: 'category',
        data: itemsReversed.map((it) => it.label || 'Pilihan'),
        axisLabel: {
          color: textColor,
          fontSize: 12,
          fontWeight: 600,
          width: 150,
          overflow: 'truncate',
        },
        axisLine: {
          lineStyle: { color: splitLineColor },
        },
        axisTick: { show: false },
      },
      series: [
        {
          type: 'bar',
          barMaxWidth: 28,
          data: itemsReversed.map((it, revIdx) => {
            const origIdx = total - 1 - revIdx
            return {
              value: Number(it.value) || 0,
              itemStyle: {
                color: getSegmentItemColor(origIdx, it.color),
                borderRadius: [0, 6, 6, 0],
              },
            }
          }),
          label: {
            show: true,
            position: 'right',
            formatter: '{c}%',
            color: textColor,
            fontWeight: 700,
            fontSize: 12,
          },
        },
      ],
    }
  }

  if (Array.isArray(segment?.groups) && segment.groups.length > 0) {
    const groupNames = segment.groups.map((g) => g.name || 'Kelompok')
    const seriesLabels = []
    const labelColorMap = {}

    segment.groups.forEach((grp) => {
      (grp.items || []).forEach((it, idx) => {
        const lbl = it.label || `Opsi ${idx + 1}`
        if (!seriesLabels.includes(lbl)) {
          seriesLabels.push(lbl)
          labelColorMap[lbl] = getSegmentItemColor(seriesLabels.length - 1, it.color)
        }
      })
    })

    return {
      animationDuration: 500,
      tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
        valueFormatter: (val) => `${val}%`,
      },
      legend: {
        top: 0,
        textStyle: { color: textColor, fontSize: 11 },
      },
      grid: {
        left: 16,
        right: 16,
        top: 40,
        bottom: 24,
        containLabel: true,
      },
      xAxis: {
        type: 'category',
        data: groupNames,
        axisLabel: {
          color: textColor,
          fontSize: 11,
          fontWeight: 600,
          interval: 0,
          rotate: groupNames.length > 4 ? 15 : 0,
        },
        axisLine: { lineStyle: { color: splitLineColor } },
      },
      yAxis: {
        type: 'value',
        min: 0,
        max: 100,
        axisLabel: {
          color: mutedTextColor,
          fontSize: 11,
          formatter: '{value}%',
        },
        splitLine: { lineStyle: { color: splitLineColor } },
      },
      series: seriesLabels.map((lbl, sIdx) => ({
        name: lbl,
        type: 'bar',
        barMaxWidth: 28,
        itemStyle: {
          color: labelColorMap[lbl] || getSegmentItemColor(sIdx),
          borderRadius: [4, 4, 0, 0],
        },
        label: {
          show: true,
          position: 'top',
          formatter: '{c}%',
          color: textColor,
          fontSize: 10,
          fontWeight: 600,
        },
        data: segment.groups.map((grp) => {
          const found = (grp.items || []).find((it, idx) => (it.label || `Opsi ${idx + 1}`) === lbl)
          return found ? Number(found.value) || 0 : 0
        }),
      })),
    }
  }

  return null
}
