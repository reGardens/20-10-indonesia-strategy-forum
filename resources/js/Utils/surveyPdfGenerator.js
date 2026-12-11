import { jsPDF } from 'jspdf'
import * as echarts from 'echarts/core'
import { BarChart } from 'echarts/charts'
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components'
import { CanvasRenderer } from 'echarts/renderers'
import { buildSurveyEChartsOption } from '@/Utils/surveyChartOption'

echarts.use([BarChart, GridComponent, LegendComponent, TooltipComponent, CanvasRenderer])

const PAGE_WIDTH = 210
const PAGE_HEIGHT = 297
const MARGIN = 16
const CONTENT_WIDTH = PAGE_WIDTH - MARGIN * 2
const FOOTER_Y = PAGE_HEIGHT - 10

function computeChartPixelHeight(segment) {
  if (Array.isArray(segment?.groups) && segment.groups.length > 0) {
    return Math.max(280, Math.min(540, segment.groups.length * 74 + 90))
  }
  const count = Array.isArray(segment?.items) ? segment.items.length : 1
  return Math.max(220, Math.min(460, count * 48 + 60))
}

function renderSegmentToPng(segment) {
  if (typeof document === 'undefined') return null
  const option = buildSurveyEChartsOption(segment, { isDark: false })
  if (!option) return null

  const widthPx = 760
  const heightPx = computeChartPixelHeight(segment)
  const container = document.createElement('div')
  container.style.position = 'fixed'
  container.style.left = '-9999px'
  container.style.top = '-9999px'
  container.style.width = `${widthPx}px`
  container.style.height = `${heightPx}px`
  container.style.background = '#ffffff'
  document.body.appendChild(container)

  try {
    const instance = echarts.init(container, null, {
      renderer: 'canvas',
      width: widthPx,
      height: heightPx,
    })
    instance.setOption({
      ...option,
      animation: false,
      animationDuration: 0,
    })
    const dataUrl = instance.getDataURL({
      type: 'png',
      pixelRatio: 2,
      backgroundColor: '#ffffff',
    })
    instance.dispose()
    return { dataUrl, widthPx, heightPx }
  } finally {
    if (container.parentNode) {
      container.parentNode.removeChild(container)
    }
  }
}

function ensureSpace(doc, y, neededHeight) {
  if (y + neededHeight > PAGE_HEIGHT - 18) {
    doc.addPage()
    return MARGIN + 4
  }
  return y
}

function addPageFooters(doc) {
  const totalPages = doc.getNumberOfPages()
  for (let i = 1; i <= totalPages; i++) {
    doc.setPage(i)
    doc.setDrawColor(229, 231, 235)
    doc.setLineWidth(0.3)
    doc.line(MARGIN, FOOTER_Y - 4, PAGE_WIDTH - MARGIN, FOOTER_Y - 4)

    doc.setFont('helvetica', 'normal')
    doc.setFontSize(8)
    doc.setTextColor(107, 114, 128)
    doc.text('Indonesia Strategy Forum (ISF) — Laporan Hasil Survei Opini Publik', MARGIN, FOOTER_Y)
    doc.text(`Halaman ${i} dari ${totalPages}`, PAGE_WIDTH - MARGIN, FOOTER_Y, { align: 'right' })
  }
}

function drawSectionTitle(doc, title, y) {
  y = ensureSpace(doc, y, 12)
  doc.setFillColor(225, 6, 0)
  doc.rect(MARGIN, y, 2.5, 5.5, 'F')
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(11)
  doc.setTextColor(11, 18, 32)
  doc.text(title, MARGIN + 5, y + 4.3)
  return y + 9
}

function drawParagraph(doc, text, y, { fontStyle = 'normal', fontSize = 9.5, color = [55, 65, 81] } = {}) {
  if (!text) return y
  doc.setFont('helvetica', fontStyle)
  doc.setFontSize(fontSize)
  doc.setTextColor(...color)
  const lines = doc.splitTextToSize(String(text).trim(), CONTENT_WIDTH)
  const lineHeight = fontSize * 0.45

  for (const line of lines) {
    y = ensureSpace(doc, y, lineHeight + 2)
    doc.text(line, MARGIN, y)
    y += lineHeight
  }
  return y + 3
}

/**
 * Buat & unduh dokumen PDF laporan hasil survei ISF beserta grafik ECharts interaktif.
 *
 * @param {object} survey Data survei dari API ISF
 * @param {object} stats Statistik responden tambahan
 * @returns {Promise<void>}
 */
export async function generateSurveyReportPdf(survey, stats = {}) {
  if (!survey) return

  const doc = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' })

  // Header Banner ISF
  doc.setFillColor(11, 18, 32)
  doc.rect(0, 0, PAGE_WIDTH, 28, 'F')
  doc.setFillColor(225, 6, 0)
  doc.rect(0, 28, PAGE_WIDTH, 2.5, 'F')

  doc.setFont('helvetica', 'bold')
  doc.setFontSize(13)
  doc.setTextColor(255, 255, 255)
  doc.text('INDONESIA STRATEGY FORUM', MARGIN, 12)

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(9)
  doc.setTextColor(209, 213, 219)
  doc.text('LAPORAN HASIL SURVEI OPINI PUBLIK', MARGIN, 19)

  if (survey.institution) {
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(9)
    doc.setTextColor(255, 255, 255)
    doc.text(String(survey.institution), PAGE_WIDTH - MARGIN, 19, { align: 'right' })
  }

  let y = 39

  // Judul Survei
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(15)
  doc.setTextColor(11, 18, 32)
  const titleLines = doc.splitTextToSize(String(survey.title || 'Laporan Survei ISF'), CONTENT_WIDTH)
  for (const line of titleLines) {
    doc.text(line, MARGIN, y)
    y += 6.5
  }
  y += 2

  // Kotak Metadata Metodologi
  const respondentTotal = stats?.total_member_respondents || survey.sample_size || 0
  const metaRows = [
    ['Topik / Isu', String(survey.topic || 'Umum').toUpperCase(), 'Periode Lapangan', survey.survey_period || '-'],
    ['Wilayah', String(survey.region || 'Nasional').toUpperCase(), 'Responden / Sampel', `${respondentTotal} Responden`],
    ['Margin of Error', survey.margin_of_error ? `± ${survey.margin_of_error}%` : '-', 'Tingkat Kepercayaan', survey.confidence_level ? `${survey.confidence_level}%` : '-'],
  ]

  doc.setFillColor(249, 250, 251)
  doc.setDrawColor(229, 231, 235)
  doc.roundedRect(MARGIN, y, CONTENT_WIDTH, 24, 1.5, 1.5, 'FD')

  let metaY = y + 5.5
  for (const [l1, v1, l2, v2] of metaRows) {
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(8)
    doc.setTextColor(107, 114, 128)
    doc.text(`${l1}:`, MARGIN + 4, metaY)
    doc.setFont('helvetica', 'bold')
    doc.setTextColor(17, 24, 39)
    doc.text(String(v1), MARGIN + 34, metaY)

    doc.setFont('helvetica', 'normal')
    doc.setTextColor(107, 114, 128)
    doc.text(`${l2}:`, MARGIN + 94, metaY)
    doc.setFont('helvetica', 'bold')
    doc.setTextColor(17, 24, 39)
    doc.text(String(v2), MARGIN + 128, metaY)
    metaY += 6.5
  }
  y += 30

  // Sorotan Angka Utama (Headline Stat)
  if (survey.headline_stat_value) {
    y = ensureSpace(doc, y, 22)
    doc.setFillColor(254, 242, 242)
    doc.setDrawColor(254, 202, 202)
    doc.roundedRect(MARGIN, y, CONTENT_WIDTH, 18, 1.5, 1.5, 'FD')

    doc.setFont('helvetica', 'bold')
    doc.setFontSize(18)
    doc.setTextColor(225, 6, 0)
    doc.text(String(survey.headline_stat_value), MARGIN + 5, y + 11.5)

    doc.setFont('helvetica', 'bold')
    doc.setFontSize(9.5)
    doc.setTextColor(17, 24, 39)
    const headlineLines = doc.splitTextToSize(String(survey.headline_stat_label || ''), CONTENT_WIDTH - 42)
    doc.text(headlineLines.slice(0, 2), MARGIN + 36, y + 8)
    y += 24
  }

  // Grafik Hasil Survei (ECharts -> PNG)
  const segments = Array.isArray(survey.chart_data?.segments) ? survey.chart_data.segments : []
  if (segments.length > 0) {
    y = drawSectionTitle(doc, 'Visualisasi Data Hasil Survei', y)

    for (let idx = 0; idx < segments.length; idx++) {
      const seg = segments[idx]
      const segLabel = seg.label || `Segmen ${idx + 1}`

      const rendered = renderSegmentToPng(seg)
      const imgHeightMm = rendered ? Math.min(95, (rendered.heightPx / rendered.widthPx) * CONTENT_WIDTH) : 0

      y = ensureSpace(doc, y, imgHeightMm + 16)

      doc.setFont('helvetica', 'bold')
      doc.setFontSize(10)
      doc.setTextColor(31, 41, 55)
      doc.text(`${idx + 1}. ${segLabel}`, MARGIN, y + 4)
      y += 7

      if (rendered?.dataUrl) {
        doc.setDrawColor(229, 231, 235)
        doc.rect(MARGIN, y, CONTENT_WIDTH, imgHeightMm)
        doc.addImage(rendered.dataUrl, 'PNG', MARGIN + 0.5, y + 0.5, CONTENT_WIDTH - 1, imgHeightMm - 1)
        y += imgHeightMm + 4
      }

      // Ringkasan angka tekstual di bawah grafik agar mudah dibaca
      doc.setFont('helvetica', 'normal')
      doc.setFontSize(8.5)
      doc.setTextColor(75, 85, 99)

      if (Array.isArray(seg.items) && seg.items.length > 0) {
        for (const item of seg.items) {
          y = ensureSpace(doc, y, 5)
          doc.text(`• ${item.label}: ${Number(item.value || 0).toFixed(1)}%`, MARGIN + 3, y)
          y += 4.5
        }
      } else if (Array.isArray(seg.groups) && seg.groups.length > 0) {
        for (const grp of seg.groups) {
          const summaryStr = (grp.items || [])
            .map((it) => `${it.label} ${Number(it.value || 0).toFixed(1)}%`)
            .join(' | ')
          const line = `• ${grp.name}: ${summaryStr}`
          const wrapped = doc.splitTextToSize(line, CONTENT_WIDTH - 6)
          for (const wLine of wrapped) {
            y = ensureSpace(doc, y, 5)
            doc.text(wLine, MARGIN + 3, y)
            y += 4.5
          }
        }
      }
      y += 4
    }
  }

  // Ringkasan Eksekutif
  if (survey.summary) {
    y = drawSectionTitle(doc, 'Ringkasan Eksekutif Temuan', y)
    y = drawParagraph(doc, survey.summary, y)
  }

  // Analisis Pakar
  if (survey.expert_analysis) {
    y = drawSectionTitle(doc, 'Analisis Pakar & Implikasi Strategis Kebijakan', y)
    y = drawParagraph(doc, `"${survey.expert_analysis}"`, y, { fontStyle: 'italic' })
  }

  addPageFooters(doc)
  const fileName = `${survey.slug || 'laporan-survei'}-isf.pdf`
  doc.save(fileName)
}
