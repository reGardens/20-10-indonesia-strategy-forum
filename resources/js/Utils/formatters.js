/**
 * Formatting helpers using Bahasa Indonesia locale (id-ID).
 * Used throughout the CMS and the ISF public pages for consistent
 * date, time, and currency display.
 */

const LOCALE = 'id-ID'

/**
 * Formats a date in Bahasa Indonesia long format.
 * Example: "25 Desember 2024"
 *
 * @param {string|Date} date - The date to format
 * @returns {string} Formatted date string, or empty string if invalid
 */
export function formatDate(date) {
  if (date === null || date === undefined) {
    return ''
  }
  const d = date instanceof Date ? date : new Date(date)
  if (Number.isNaN(d.getTime())) {
    return ''
  }
  return d.toLocaleDateString(LOCALE, {
    day: 'numeric',
    month: 'long',
    year: 'numeric'
  })
}

const ID_SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des']

/**
 * Formats a date consistently for CMS tables in Bahasa Indonesia short format.
 * Example: "23 Des 2026"
 *
 * @param {string|Date} date - The date to format
 * @returns {string} Formatted short date string, or "-" if missing
 */
export function formatCmsDate(date) {
  if (date === null || date === undefined) return '-'
  const raw = String(date).trim()
  if (!raw || raw === '-') return '-'

  const isoMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})/)
  let d = null
  if (isoMatch) {
    d = new Date(Number(isoMatch[1]), Number(isoMatch[2]) - 1, Number(isoMatch[3]))
  } else {
    const monthMap = {
      januari: 0, jan: 0, january: 0,
      februari: 1, feb: 1, february: 1,
      maret: 2, mar: 2, march: 2,
      april: 3, apr: 3,
      mei: 4, may: 4,
      juni: 5, jun: 5, june: 5,
      juli: 6, jul: 6, july: 6,
      agustus: 7, agt: 7, agu: 7, aug: 7, august: 7,
      september: 8, sep: 8, sept: 8,
      oktober: 9, okt: 9, oct: 9, october: 9,
      november: 10, nov: 10,
      desember: 11, des: 11, dec: 11, december: 11,
    }
    const textMatch = raw.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/)
    if (textMatch) {
      const mIdx = monthMap[textMatch[2].toLowerCase()]
      if (mIdx !== undefined) {
        d = new Date(Number(textMatch[3]), mIdx, Number(textMatch[1]))
      }
    }
    if (!d) {
      d = date instanceof Date ? date : new Date(raw)
    }
  }

  if (!d || Number.isNaN(d.getTime())) return raw
  return `${d.getDate()} ${ID_SHORT_MONTHS[d.getMonth()]} ${d.getFullYear()}`
}

/**
 * Extracts formatted date and HH:mm WIB time parts for CMS tables.
 * Uses time embedded in `date` first, falling back to `fallbackTimeSource` (e.g. created_at).
 *
 * @param {string|Date} date
 * @param {string|Date|null} [fallbackTimeSource=null]
 * @returns {{ date: string, time: string }}
 */
export function formatCmsDateTimeParts(date, fallbackTimeSource = null) {
  const dateLabel = formatCmsDate(date)
  if (!dateLabel || dateLabel === '-') {
    return { date: '-', time: '' }
  }

  const extractTime = (val) => {
    if (!val) return ''
    const raw = String(val).trim()
    if (!raw) return ''
    // Timestamp with timezone / Z -> convert explicitly to WIB (Asia/Jakarta)
    if (/(?:T|\s)\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})$/i.test(raw)) {
      const d = new Date(raw)
      if (!Number.isNaN(d.getTime())) {
        try {
          const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
          }).formatToParts(d)
          const hh = parts.find((p) => p.type === 'hour')?.value
          const mm = parts.find((p) => p.type === 'minute')?.value
          if (hh && mm) {
            return `${hh === '24' ? '00' : hh}:${mm} WIB`
          }
        } catch {
          // Fallback to local clock when Intl timeZone is unavailable
        }
        return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')} WIB`
      }
    }
    // Naive date + time ("YYYY-MM-DD HH:mm" or "YYYY-MM-DDTHH:mm")
    const m = raw.match(/(?:T|\s)(\d{2}):(\d{2})/)
    if (m) {
      return `${m[1]}:${m[2]} WIB`
    }
    return ''
  }

  const timeLabel = extractTime(date) || extractTime(fallbackTimeSource) || '00:00 WIB'
  return { date: dateLabel, time: timeLabel }
}

/**
 * Formats a time string for display.
 * Example: "08:00 WIB"
 *
 * @param {string} time - Time in "HH:mm" format
 * @param {string} [timezone='WIB'] - Timezone label to append
 * @returns {string} Formatted time string, or empty string if invalid
 */
export function formatTime(time, timezone = 'WIB') {
  if (!time || typeof time !== 'string') {
    return ''
  }
  const parts = time.split(':')
  if (parts.length < 2) {
    return ''
  }
  const hours = parts[0].padStart(2, '0')
  const minutes = parts[1].padStart(2, '0')
  return `${hours}:${minutes} ${timezone}`
}

/**
 * Formats a number as Indonesian Rupiah currency.
 * Example: "Rp 500.000"
 *
 * @param {number} amount - The amount to format
 * @returns {string} Formatted currency string, or empty string if invalid
 */
export function formatCurrency(amount) {
  if (typeof amount !== 'number' || Number.isNaN(amount)) {
    return ''
  }
  return new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0
  }).format(amount)
}

/**
 * Formats a date and time range for event display.
 * Example: "25 Desember 2024, 08:00 - 10:00 WIB"
 *
 * @param {string|Date} date - The event date
 * @param {string} startTime - Start time in "HH:mm" format
 * @param {string} [endTime] - End time in "HH:mm" format
 * @param {string} [timezone='WIB'] - Timezone label
 * @returns {string} Formatted date-time range string
 */
export function formatEventDateTime(date, startTime, endTime, timezone = 'WIB') {
  const formattedDate = formatDate(date)
  if (!formattedDate) {
    return ''
  }

  const start = formatTime(startTime, '')
  if (!start) {
    return formattedDate
  }

  if (endTime) {
    const end = formatTime(endTime, '')
    if (end) {
      return `${formattedDate}, ${start} - ${end} ${timezone}`.trim()
    }
  }

  return `${formattedDate}, ${start} ${timezone}`.trim()
}
