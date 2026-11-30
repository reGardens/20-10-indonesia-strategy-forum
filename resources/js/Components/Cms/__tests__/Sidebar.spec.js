import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, reactive } from 'vue'

const pageState = reactive({
  url: '/cms/artikel',
  props: {
    auth: {
      user: {
        roles: ['member'],
        features: ['artikel'],
      },
    },
  },
})

vi.mock('@inertiajs/vue3', () => ({
  Link: {
    name: 'Link',
    props: ['href'],
    render() {
      return h('a', { href: this.href }, this.$slots.default?.())
    },
  },
  usePage: () => pageState,
}))

vi.mock('@/Components/IconComponent/IconComponent.vue', () => ({
  default: {
    name: 'IconComponent',
    props: ['name', 'size', 'stroke'],
    render() {
      return h('span', { 'data-icon': this.name })
    },
  },
}))

vi.mock('@/Composables/useI18n', () => ({
  useI18n: () => ({
    t: (key) => key,
    locale: { value: 'id' },
  }),
}))

import Sidebar from '../Sidebar.vue'

let app
let root

function mountSidebar(roles, features, url = '/cms/artikel') {
  pageState.url = url
  pageState.props.auth.user.roles = roles
  pageState.props.auth.user.features = features

  root = document.createElement('div')
  document.body.appendChild(root)
  app = createApp({
    render() {
      return h(Sidebar)
    },
  })
  app.mount(root)
  return root
}

afterEach(() => {
  app?.unmount()
  app = undefined
  root?.remove()
  root = undefined
  document.body.innerHTML = ''
})

describe('Sidebar.vue ACL visibility for member role', () => {
  it('shows only member default menus when member only has artikel feature', async () => {
    const el = mountSidebar(['member'], ['artikel'])
    await nextTick()

    const text = el.textContent
    expect(text).toContain('Konten Member')
    expect(text).toContain('Artikel')
    expect(text).toContain('Aktifitas')
    expect(text).toContain('Report')
    expect(text).not.toContain('Banner Sorotan')
    expect(text).not.toContain('nav.dashboard')
    expect(text).not.toContain('ACL & Default Role')
  })

  it('shows additional ACL-enabled menus such as Banner Sorotan for member', async () => {
    const el = mountSidebar(['member'], ['artikel', 'banner'], '/cms/banner')
    await nextTick()

    const text = el.textContent
    expect(text).toContain('Konten Member')
    expect(text).toContain('Artikel')
    expect(text).toContain('Beranda & Konten Umum')
    expect(text).toContain('Banner Sorotan')
    expect(text).not.toContain('Test Notifikasi')
    expect(text).not.toContain('Kelola Peran')
    expect(text).not.toContain('ACL & Default Role')
  })
})
