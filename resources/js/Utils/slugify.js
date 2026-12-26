/**
 * Generate a URL-safe lowercase ASCII slug from arbitrary text.
 * Matches backend slug rules (lowercase alphanumeric separated by single hyphens).
 *
 * @param {string} value
 * @returns {string}
 */
export function generateSlug(value) {
  if (!value) return ''
  return String(value)
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/(^-|-$)+/g, '')
}

const TOKOH_PREFIX_TITLES = new Set([
  'prof', 'dr', 'dr-ing', 'dring', 'drg', 'drs', 'dra', 'ir',
  'h', 'hj', 'kh', 'tgk', 'ust', 'ustadz', 'ustadzah',
  'rm', 'ra', 'r', 'dt', 'datuk', 'tengku', 'sultan', 'tuan', 'kyai', 'habib',
  'jenderal', 'letjen', 'mayjen', 'brigjen', 'komjen', 'irjen',
  'laksamana', 'laksdya', 'laksda', 'laksma',
  'marsekal', 'marsdya', 'marsda', 'marsma',
  'kolonel', 'letkol', 'kapten', 'tni', 'pol', 'purn', 'hc',
])

/**
 * Generate a clean URL slug for Direktori Sosok by stripping academic,
 * honorific, and military titles before slugifying.
 *
 * @param {string} value
 * @returns {string}
 */
export function generateTokohSlug(value) {
  if (!value) return ''
  const raw = String(value).trim()
  const beforeComma = raw.split(',')[0]
  const noParens = beforeComma.replace(/\([^)]*\)/g, ' ')
  const tokens = noParens.trim().split(/\s+/).filter(Boolean)

  while (tokens.length > 0) {
    const head = tokens[0].replace(/[.\u00b7]/g, '').toLowerCase()
    if (TOKOH_PREFIX_TITLES.has(head)) {
      tokens.shift()
      continue
    }
    break
  }

  const base = tokens.join(' ').trim()
  return generateSlug(base || raw)
}
