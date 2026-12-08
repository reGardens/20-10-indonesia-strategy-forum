import { describe, it, expect, beforeEach, afterEach } from 'vitest'
import { createApp, nextTick, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import CmsFormHeader from '../CmsFormHeader.vue'
import TablePagination from '@/Components/UI/TablePagination.vue'
import IsfArticleListGrid from '@/Components/Isf/IsfArticleListGrid.vue'

describe('CMS & Landing Page Mobile Responsive Helpers', () => {
  let root
  let app

  beforeEach(() => {
    root = document.createElement('div')
    document.body.appendChild(root)
  })

  afterEach(() => {
    app?.unmount()
    app = undefined
    root.remove()
  })

  it('CmsFormHeader menyusun tombol aksi ke baris tersendiri di mobile dan mengecilkan tombol CTA', async () => {
    let saved = false
    app = createApp({
      render: () =>
        h(CmsFormHeader, {
          backHref: '/cms/kategori',
          title: 'Tambah Kategori Baru',
          subtitle: 'Tambahkan kategori baru untuk konten.',
          saveLabel: 'Simpan Kategori',
          onSave: () => {
            saved = true
          }
        })
    })
    app.mount(root)
    await nextTick()

    const container = root.firstElementChild
    expect(container.className).toContain('flex-col')
    expect(container.className).toContain('sm:flex-row')
    expect(root.textContent).toContain('Tambah Kategori Baru')

    const saveBtn = Array.from(root.querySelectorAll('button')).find((b) =>
      b.textContent.includes('Simpan Kategori')
    )
    expect(saveBtn).toBeTruthy()
    expect(saveBtn.className).toContain('h-8')
    saveBtn.click()
    expect(saved).toBe(true)
  })

  it('TablePagination memusatkan navigasi halaman di mobile (self-center justify-center)', async () => {
    app = createApp({
      render: () =>
        h(TablePagination, {
          currentPage: 1,
          perPage: 20,
          total: 38
        })
    })
    app.mount(root)
    await nextTick()

    const prevBtn = root.querySelector('button[aria-label="Previous Page"]')
    expect(prevBtn).not.toBeNull()
    expect(prevBtn.parentElement.className).toContain('self-center')
    expect(prevBtn.parentElement.className).toContain('justify-center')
  })

  it('IsfArticleListGrid menghilangkan deskripsi, menebalkan judul, dan merata-kirikan tanggal di list', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/:pathMatch(.*)*', component: { template: '<div />' } }]
    })
    await router.push('/')
    await router.isReady()

    app = createApp({
      render: () =>
        h(IsfArticleListGrid, {
          items: [
            {
              id: 1,
              title: 'Judul Berita Strategis',
              subcategory: 'Legislatif',
              summary: 'Ringkasan yang seharusnya tidak tampil di kartu list.',
              author: 'Tim Riset ISF',
              publishedAt: '2026-11-25',
              to: '/artikel/uji'
            }
          ]
        })
    })
    app.use(router)
    app.mount(root)
    await nextTick()

    expect(root.textContent).toContain('Judul Berita Strategis')
    expect(root.textContent).not.toContain('Ringkasan yang seharusnya tidak tampil')
    const headline = root.querySelector('h3.isf-headline')
    expect(headline).not.toBeNull()
    expect(headline.className).toContain('isf-headline--bold')
    const byline = root.querySelector('.isf-byline')
    expect(byline.className).toContain('isf-byline--compact')
    expect(byline.className).toContain('flex')
    expect(byline.className).toContain('justify-between')
  })
})
