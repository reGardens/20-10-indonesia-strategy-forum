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
