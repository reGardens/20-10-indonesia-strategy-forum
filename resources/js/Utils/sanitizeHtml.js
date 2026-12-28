/**
 * Global frontend HTML & URL sanitizer untuk mencegah XSS pada binding v-html dan href dinamis.
 * Mempertahankan formatting aman dari TipTap RichTextEditor sembari membuang script, iframe, svg,
 * event handler (on*), dan skema URL berbahaya (javascript:, vbscript:, data:image/svg+xml).
 */

const ALLOWED_TAGS = new Set([
  'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins',
  'sub', 'sup', 'mark', 'small',
  'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
  'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr',
  'a', 'img', 'span', 'div', 'figure', 'figcaption',
  'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
])

const DROP_CONTENT_TAGS = new Set([
  'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
  'applet', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select',
  'option', 'meta', 'link', 'base', 'noscript', 'template',
])

const GLOBAL_ATTRS = new Set(['class', 'style'])
const TAG_ATTRS = {
  a: new Set(['href', 'target', 'rel', 'title']),
  img: new Set(['src', 'alt', 'title', 'width', 'height']),
  span: new Set(['data-weight']),
  div: new Set(['data-baca-juga']),
  mark: new Set(['data-color']),
  td: new Set(['colspan', 'rowspan']),
  th: new Set(['colspan', 'rowspan']),
}

const ALLOWED_CSS_PROPS = new Set([
  'color',
  'background-color',
  'font-family',
  'font-size',
  'font-weight',
  'font-style',
  'text-align',
  'text-decoration',
])

function stripControlAndDecode(value) {
  return String(value ?? '').replace(/[\u0000-\u0020\u007F]+/g, '').trim()
}

export function isSafeLinkUrl(url) {
  if (typeof url !== 'string') return false
  const clean = stripControlAndDecode(url)
  if (!clean || clean.startsWith('//')) return false
  if (clean.startsWith('/') || clean.startsWith('#')) {
    return !clean.startsWith('/\\')
  }
  const m = clean.match(/^([a-z][a-z0-9+\-.]*):/i)
  if (!m) return false
  return ['http', 'https', 'mailto', 'tel'].includes(m[1].toLowerCase())
}

export function safeHref(url) {
  return isSafeLinkUrl(url) ? String(url).trim() : '#'
}

function isSafeImageUrl(url) {
  if (typeof url !== 'string') return false
  const clean = stripControlAndDecode(url)
  if (!clean || clean.startsWith('//')) return false
  if (clean.startsWith('/')) return !clean.startsWith('/\\')
  if (/^data:image\/(png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/=]+$/i.test(clean)) {
    return true
  }
  const m = clean.match(/^([a-z][a-z0-9+\-.]*):/i)
  if (!m) return false
  return ['http', 'https'].includes(m[1].toLowerCase())
}

function sanitizeStyle(style) {
  const lower = String(style || '').toLowerCase()
  if (
    lower.includes('expression') ||
    lower.includes('javascript') ||
    lower.includes('vbscript') ||
    lower.includes('url(') ||
    lower.includes('/*')
  ) {
    return ''
  }

  const out = []
  for (const decl of String(style || '').split(';')) {
    const colonIdx = decl.indexOf(':')
    if (colonIdx === -1) continue
    const prop = decl.slice(0, colonIdx).trim().toLowerCase()
    const val = decl.slice(colonIdx + 1).trim()
    if (!ALLOWED_CSS_PROPS.has(prop)) continue
    if (prop === 'font-family') {
      if (/^[a-zA-Z0-9,\s'"\-]+$/.test(val)) {
        out.push(`${prop}: ${val}`)
      }
      continue
    }
    if (/^[#a-zA-Z0-9.,()% \-_]+$/.test(val)) {
      out.push(`${prop}: ${val}`)
    }
  }
  return out.join('; ')
}

function sanitizeNodeChildren(parent) {
  const children = Array.from(parent.childNodes)
  for (const node of children) {
    if (node.nodeType === 8) {
      // Comment node
      parent.removeChild(node)
      continue
    }
    if (node.nodeType !== 1) {
      continue
    }

    const tag = node.tagName.toLowerCase()
    if (DROP_CONTENT_TAGS.has(tag)) {
      parent.removeChild(node)
      continue
    }

    sanitizeNodeChildren(node)

    if (!ALLOWED_TAGS.has(tag)) {
      while (node.firstChild) {
        parent.insertBefore(node.firstChild, node)
      }
      parent.removeChild(node)
      continue
    }

    const tagAllowed = TAG_ATTRS[tag]
    for (const attr of Array.from(node.attributes)) {
      const name = attr.name.toLowerCase()
      const val = attr.value

      if (name.startsWith('on') || (!GLOBAL_ATTRS.has(name) && !tagAllowed?.has(name))) {
        node.removeAttribute(attr.name)
        continue
      }

      if (name === 'href') {
        if (!isSafeLinkUrl(val)) {
          node.removeAttribute(attr.name)
        }
        continue
      }

      if (name === 'src') {
        if (!isSafeImageUrl(val)) {
          node.removeAttribute(attr.name)
        }
        continue
      }

      if (name === 'target' && val !== '_blank' && val !== '_self') {
        node.removeAttribute(attr.name)
        continue
      }

      if (name === 'style') {
        const cleaned = sanitizeStyle(val)
        if (cleaned) {
          node.setAttribute('style', cleaned)
        } else {
          node.removeAttribute('style')
        }
        continue
      }

      if ((name === 'colspan' || name === 'rowspan' || name === 'width' || name === 'height') && !/^\d{1,4}$/.test(val.trim())) {
        node.removeAttribute(attr.name)
      }
    }

    if (tag === 'a' && node.getAttribute('target') === '_blank') {
      node.setAttribute('rel', 'noopener noreferrer')
    }
  }
}

export function sanitizeHtml(dirtyHtml) {
  if (dirtyHtml === null || dirtyHtml === undefined) return ''
  const raw = String(dirtyHtml)
  if (!raw.trim()) return ''
  if (!raw.includes('<') && !raw.includes('>')) return raw

  if (typeof DOMParser !== 'undefined') {
    const doc = new DOMParser().parseFromString(raw, 'text/html')
    if (doc?.body) {
      sanitizeNodeChildren(doc.body)
      return doc.body.innerHTML
    }
  }

  // Fallback untuk non-DOM environment (SSR)
  return raw
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
}
