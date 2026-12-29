import { jsPDF } from 'jspdf'

const PAGE_WIDTH = 210
const PAGE_HEIGHT = 297
const MARGIN = 16
const CONTENT_WIDTH = PAGE_WIDTH - MARGIN * 2

function ensureSpace(doc, y, needed = 16) {
  if (y + needed > PAGE_HEIGHT - 18) {
    doc.addPage()
    return MARGIN + 4
  }
  return y
}

/**
 * Buat & unduh Laporan PDF Survei Sosok Politik ISF (pemisahan mutlak Skor Member vs Skor AI).
 */
export function generateTokohSurveyPdf(candidate, parameters = [], methodology = {}) {
  if (!candidate) return
  const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' })
  let y = MARGIN

  // Header blok dokumen dengan padding seimbang
  const nameText = String(candidate.name || 'Profil Sosok')
  const nameLines = doc.splitTextToSize(nameText, CONTENT_WIDTH)
  const extraNameHeight = Math.max(0, (nameLines.length - 1) * 6.5)
  const headerHeight = 44 + extraNameHeight

  doc.setFillColor(11, 18, 32)
  doc.rect(0, 0, PAGE_WIDTH, headerHeight, 'F')
  doc.setFillColor(225, 6, 0)
  doc.rect(0, headerHeight, PAGE_WIDTH, 1.5, 'F')

  doc.setTextColor(255, 255, 255)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(8.5)
  doc.text('INDONESIA STRATEGY FORUM · SURVEI SOSOK POLITIK ISF', MARGIN, 14)
  doc.setFontSize(15)
  doc.text(nameLines, MARGIN, 24)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(9)
  doc.setTextColor(209, 213, 219)
  doc.text(
    `${candidate.role_label || ''} · Periode: ${candidate.period_label || '-'}`,
    MARGIN,
    33 + extraNameHeight,
  )

  y = headerHeight + 11

  // Ringkasan Dual-Track (Terpisah, Skala 0-100)
  const memberAvg = candidate.member_track?.average != null ? `${(Number(candidate.member_track.average) * 10).toFixed(1)} / 100` : 'Belum tersedia'
  const aiAvg = candidate.ai_track?.average != null ? `${(Number(candidate.ai_track.average) * 10).toFixed(1)} / 100` : 'Data Belum Cukup'
  const nCount = candidate.member_track?.count ?? 0

  doc.setFillColor(251, 249, 244)
  doc.setDrawColor(212, 212, 216)
  doc.rect(MARGIN, y, CONTENT_WIDTH, 22, 'FD')

  doc.setFont('helvetica', 'bold')
  doc.setFontSize(9)
  doc.setTextColor(11, 18, 32)
  doc.text(`Skor Member Login (Netizen): ${memberAvg} (${nCount} suara)`, MARGIN + 4, y + 8.5)
  doc.text(`Skor Analisis AI (Berbasis Bukti): ${aiAvg}`, MARGIN + 4, y + 16.5)
  y += 28

  // Tabel 7 Parameter Seragam
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(11)
  doc.setTextColor(11, 18, 32)
  doc.text('Perbandingan 7 Parameter Seragam (Skala 0–100)', MARGIN, y)
  y += 7

  doc.setFillColor(243, 244, 246)
  doc.rect(MARGIN, y, CONTENT_WIDTH, 11, 'F')
  doc.setFontSize(8.5)
  doc.text('Parameter Evaluasi', MARGIN + 4, y + 7)
  doc.text('Skor Member (0-100)', MARGIN + 92, y + 7)
  doc.text('Skor Analisis AI (0-100)', MARGIN + 136, y + 7)
  y += 11

  doc.setFont('helvetica', 'normal')
  for (const param of parameters) {
    y = ensureSpace(doc, y, 9)
    const mScore = candidate.member_track?.scores?.[param.key]
    const aScore = candidate.ai_track?.scores?.[param.key]
    const mText = mScore != null ? `${Math.round(Number(mScore) * 10)} / 100` : '-'
    const aText = aScore != null ? `${Math.round(Number(aScore) * 10)} / 100` : 'Data Belum Cukup'

    doc.setDrawColor(229, 231, 235)
    doc.line(MARGIN, y + 8.5, MARGIN + CONTENT_WIDTH, y + 8.5)
    doc.setTextColor(23, 23, 23)
    doc.text(param.label, MARGIN + 4, y + 6)
    doc.text(mText, MARGIN + 92, y + 6)
    doc.text(aText, MARGIN + 136, y + 6)
    y += 9
  }

  // Jejak Sitasi AI
  const citations = Array.isArray(candidate.ai_track?.citations) ? candidate.ai_track.citations : []
  if (citations.length > 0) {
    y = ensureSpace(doc, y + 6, 18)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(11)
    doc.setTextColor(11, 18, 32)
    doc.text('Jejak Sitasi & Bukti Terverifikasi (Fase 1)', MARGIN, y)
    y += 6

    doc.setFont('helvetica', 'normal')
    doc.setFontSize(8.5)
    for (const c of citations) {
      const lines = doc.splitTextToSize(`• [${c.source} · ${c.date}] ${c.title}`, CONTENT_WIDTH)
      y = ensureSpace(doc, y, lines.length * 4.5 + 2)
      doc.setTextColor(55, 65, 81)
      doc.text(lines, MARGIN, y)
      y += lines.length * 4.5 + 1.5
    }
  }

  // Catatan Metodologi
  y = ensureSpace(doc, y + 6, 18)
  doc.setFont('helvetica', 'italic')
  doc.setFontSize(8)
  doc.setTextColor(107, 114, 128)
  const note = methodology.excluded_sources ||
    'Catatan Metodologi: Skor Member dan Skor AI tidak digabungkan. Artikel opini dan transkrip podcast internal ISF tidak digunakan sebagai sumber skor AI.'
  const noteLines = doc.splitTextToSize(note, CONTENT_WIDTH)
  doc.text(noteLines, MARGIN, y)

  const slug = candidate.slug || 'sosok-politik'
  doc.save(`laporan-survei-sosok-${slug}.pdf`)
}
