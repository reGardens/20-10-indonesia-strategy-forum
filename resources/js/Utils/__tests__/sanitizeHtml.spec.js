import { describe, it, expect } from 'vitest'
import { sanitizeHtml, safeHref, isSafeLinkUrl } from '@/Utils/sanitizeHtml'

describe('sanitizeHtml & safeHref', () => {
  it('removes script tags, svg, iframe, and inline event handlers', () => {
    const dirty =
      '<p onclick="alert(1)">Halo <strong>Dunia</strong></p>' +
      '<script>alert(1)</script>' +
      '<svg onload="alert(2)"><circle /></svg>' +
      '<iframe src="https://evil.test"></iframe>' +
      '<img src="x" onerror="alert(3)" alt="foto">'

    const clean = sanitizeHtml(dirty)

    expect(clean).toContain('<p>Halo <strong>Dunia</strong></p>')
    expect(clean).not.toContain('<script')
    expect(clean).not.toContain('<svg')
    expect(clean).not.toContain('<iframe')
    expect(clean).not.toContain('onclick')
    expect(clean).not.toContain('onerror')
    expect(clean).not.toContain('onload')
  })

  it('preserves TipTap safe formatting including font-family DINish & Georgia and enforces safe href/src schemes', () => {
    const html =
      '<p><span style="font-family: DINish, Helvetica Neue, sans-serif; font-size: 16px; color: #111827" data-weight="bold" class="font-bold">Teks</span> ' +
      '<span style="font-family: Georgia, serif">Teks Serif</span> ' +
      '<a href="https://indonesiastrategyforum.id/artikel" target="_blank">Baca</a> ' +
      '<a href="javascript:alert(1)">Bad Link</a> ' +
      '<img src="data:image/svg+xml;base64,PHN2Zz4=" alt="bad"></p>' +
      '<div data-baca-juga="true" class="isf-baca-juga-marker">Marker</div>'

    const clean = sanitizeHtml(html)

    expect(clean).toContain('font-family: DINish, Helvetica Neue, sans-serif')
    expect(clean).toContain('font-family: Georgia, serif')
    expect(clean).toContain('font-size: 16px')
    expect(clean).toContain('data-baca-juga="true"')
    expect(clean).toContain('href="https://indonesiastrategyforum.id/artikel"')
    expect(clean).toContain('rel="noopener noreferrer"')
    expect(clean).not.toContain('javascript:')
    expect(clean).not.toContain('data:image/svg+xml')
  })

  it('validates safeHref and rejects protocol-relative or javascript links', () => {
    expect(isSafeLinkUrl('https://example.com')).toBe(true)
    expect(isSafeLinkUrl('/artikel/hukum/test')).toBe(true)
    expect(isSafeLinkUrl('//evil.com')).toBe(false)
    expect(isSafeLinkUrl('javascript:alert(1)')).toBe(false)
    expect(safeHref('javascript:alert(1)')).toBe('#')
    expect(safeHref('/artikel/hukum/test')).toBe('/artikel/hukum/test')
  })
})
