import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import ArticleMultiSelect from '../ArticleMultiSelect.vue'
import YearRangePicker from '@/Components/UI/YearRangePicker.vue'
import DateRangePicker from '@/Components/UI/DateRangePicker.vue'
import MemberSurveyWidget from '@/Components/Isf/Survey/MemberSurveyWidget.vue'
import SosokView from '@/Pages/Isf/views/SosokView.vue'
import Tabs from '@/Components/UI/Tabs.vue'
import { buildSurveyEChartsOption } from '@/Utils/surveyChartOption'
import * as memberSurveyService from '@/api/services/isfMemberSurveyService'
import * as isfPublicService from '@/api/services/isfPublicService'
import { cmsResources } from '@/api/services/isfCmsService'

let app
let root

describe('Issue 125 New Components & Survey Tabs', () => {
  beforeEach(() => {
    root = document.createElement('div')
    document.body.appendChild(root)
  })

  afterEach(() => {
    if (app) {
      app.unmount()
      app = null
    }
    if (root && root.parentNode) {
      root.parentNode.removeChild(root)
    }
    vi.restoreAllMocks()
  })

  it('ArticleMultiSelect loads 10 articles by default, searches, and loads more on scroll', async () => {
    const page1 = Array.from({ length: 10 }, (_, i) => ({
      id: i + 1,
      title: `Artikel Uji ${i + 1}`,
      slug: `artikel-uji-${i + 1}`,
      category: 'politik',
      published_at: '2026-12-01',
    }))
    const page2 = [
      {
        id: 11,
        title: 'Artikel Uji 11',
        slug: 'artikel-uji-11',
        category: 'hukum',
        published_at: '2026-12-02',
      },
    ]

    const listSpy = vi
      .spyOn(cmsResources.artikel, 'list')
      .mockResolvedValueOnce({ data: page1, meta: { current_page: 1, last_page: 2, total: 11 } })
      .mockResolvedValueOnce({ data: page2, meta: { current_page: 2, last_page: 2, total: 11 } })

    const emitted = []
    app = createApp({
      render() {
        return h(ArticleMultiSelect, {
          modelValue: [],
          'onUpdate:modelValue': (v) => emitted.push(v),
        })
      },
    })
    app.mount(root)
    await nextTick()
    await new Promise((r) => setTimeout(r, 20))
    await nextTick()

    expect(listSpy).toHaveBeenCalledWith(expect.objectContaining({ page: 1, per_page: 10, status: 'terbit' }))
    expect(root.querySelectorAll('input[type="checkbox"]').length).toBe(10)

    const firstCb = root.querySelector('input[type="checkbox"]')
    firstCb.click()
    await nextTick()
    expect(emitted.length).toBe(1)
    expect(emitted[0][0]).toEqual(
      expect.objectContaining({
        title: 'Artikel Uji 1',
        to: '/artikel/politik/artikel-uji-1',
        publishedAt: '2026-12-01',
      }),
    )

    const scroller = root.querySelector('.max-h-72')
    Object.defineProperty(scroller, 'scrollHeight', { value: 500, configurable: true })
    Object.defineProperty(scroller, 'clientHeight', { value: 200, configurable: true })
    scroller.scrollTop = 280
    scroller.dispatchEvent(new Event('scroll'))
    await nextTick()
    await new Promise((r) => setTimeout(r, 20))
    await nextTick()

    expect(listSpy).toHaveBeenCalledWith(expect.objectContaining({ page: 2, per_page: 10, status: 'terbit' }))
    expect(root.querySelectorAll('input[type="checkbox"]').length).toBe(11)
  })

  it('YearRangePicker and DateRangePicker render cleanly with existing values', async () => {
    app = createApp({
      render() {
        return h('div', [
          h(YearRangePicker, { modelValue: '2020 - 2024' }),
          h(DateRangePicker, { modelValue: '10 - 22 Oktober 2026' }),
        ])
      },
    })
    app.mount(root)
    await nextTick()

    expect(root.textContent).toContain('2020 - 2024')
    expect(root.textContent).toContain('10 - 22 Oktober 2026')
  })

  it('MemberSurveyWidget renders Belum Diisi, Draft, and Selesai tabs and filters content', async () => {
    vi.spyOn(memberSurveyService, 'getSurveiWidget').mockResolvedValue({
      summary: { waiting_count: 1, draft_count: 1, completed_count: 1 },
      survei_belum_diisi: [{ id: 1, slug: 's-1', title: 'Survei Waiting Satu', estimated_minutes: 5 }],
      survei_draft: [{ id: 2, slug: 's-2', title: 'Survei Draft Dua', estimated_minutes: 4, progress: 50 }],
      survei_selesai: [{ id: 3, slug: 's-3', title: 'Survei Selesai Tiga', estimated_minutes: 6 }],
    })

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/:pathMatch(.*)*', component: { render: () => null } }],
    })

    app = createApp({
      render() {
        return h(MemberSurveyWidget)
      },
    })
    app.use(router)
    app.mount(root)
    await router.isReady()
    await nextTick()
    await new Promise((r) => setTimeout(r, 20))
    await nextTick()

    expect(root.textContent).toContain('Survei Waiting Satu')
    expect(root.textContent).not.toContain('Survei Draft Dua')

    const draftTab = Array.from(root.querySelectorAll('button')).find((b) => b.textContent.includes('Draft (1)'))
    draftTab.click()
    await nextTick()
    expect(root.textContent).toContain('Survei Draft Dua')
    expect(root.textContent).not.toContain('Survei Waiting Satu')

    const selesaiTab = Array.from(root.querySelectorAll('button')).find((b) => b.textContent.includes('Selesai (1)'))
    selesaiTab.click()
    await nextTick()
    expect(root.textContent).toContain('Survei Selesai Tiga')
  })

  it('Tabs uses overflow-y-hidden without -mb-px to prevent vertical scrollbar arrows', async () => {
    app = createApp({
      render() {
        return h(Tabs, {
          tabs: [
            { key: 'a', label: 'Tab A' },
            { key: 'b', label: 'Tab B' },
          ],
          modelValue: 'a',
          variant: 'underline',
        })
      },
    })
    app.mount(root)
    await nextTick()

    const tabContainer = root.querySelector('.isf-no-scrollbar')
    expect(tabContainer).toBeTruthy()
    expect(tabContainer.className).toContain('overflow-y-hidden')
    expect(tabContainer.className).not.toContain('-mb-px')
  })

  it('buildSurveyEChartsOption builds Apache ECharts options for items and groups', () => {
    const singleOpt = buildSurveyEChartsOption({
      label: 'Keseluruhan',
      items: [
        { label: 'Puas', value: 70 },
        { label: 'Tidak Puas', value: 30 },
      ],
    })
    expect(singleOpt.series[0].type).toBe('bar')
    expect(singleOpt.series[0].data[1].itemStyle.color).toBeTruthy()

    const groupOpt = buildSurveyEChartsOption({
      label: 'Berdasarkan Usia',
      groups: [
        {
          name: 'Gen Z',
          items: [
            { label: 'Puas', value: 65 },
            { label: 'Tidak Puas', value: 35 },
          ],
        },
      ],
    })
    expect(groupOpt.legend).toBeTruthy()
    expect(groupOpt.series.map((s) => s.name)).toEqual(['Puas', 'Tidak Puas'])
    expect(groupOpt.series.length).toBe(2)
  })

  it('SosokView renders category CTAs immediately without skeleton and routes dynamic CMS categories safely via query string', async () => {
    let resolveSosok
    const pendingSosok = new Promise((resolve) => {
      resolveSosok = resolve
    })
    vi.spyOn(isfPublicService, 'getSosok').mockImplementation(() => pendingSosok)

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/sosok', component: { render: () => null } },
        { path: '/sosok/:kategori', component: { render: () => null } },
        { path: '/beranda', component: { render: () => null } },
      ],
    })
    await router.push('/sosok')
    await router.isReady()

    app = createApp({
      render() {
        return h(SosokView)
      },
    })
    app.use(router)
    app.mount(root)
    await nextTick()

    // Without skeleton: tablist renders immediately with canonical Sosok fallback CTAs
    const initialTablist = root.querySelector('[role="tablist"]')
    expect(initialTablist).not.toBeNull()
    expect(initialTablist.textContent).toContain('Semua Tokoh')
    expect(initialTablist.textContent).toContain('Politisi')

    resolveSosok({
      rubrik: {
        title: 'Sosok',
        label: 'Sosok',
        description: 'Direktori tokoh',
        kategoriOptions: [
          { slug: 'semua', name: 'Semua Tokoh' },
          { slug: 'legislatif', name: 'Legislatif' },
          { slug: 'politisi', name: 'Politisi' },
        ],
        isuOptions: [{ slug: 'semua', name: 'Semua Isu' }],
      },
      hero: null,
      items: [],
      meta: { currentPage: 1, lastPage: 1, total: 0, perPage: 12 },
    })
    await new Promise((r) => setTimeout(r, 30))
    await nextTick()

    const legBtn = Array.from(root.querySelectorAll('[role="tablist"] button')).find((b) =>
      b.textContent.includes('Legislatif'),
    )
    expect(legBtn).toBeTruthy()
    legBtn.click()
    await new Promise((r) => setTimeout(r, 20))
    await nextTick()
    expect(router.currentRoute.value.fullPath).toBe('/sosok?kategori=legislatif')

    const polBtn = Array.from(root.querySelectorAll('[role="tablist"] button')).find((b) =>
      b.textContent.includes('Politisi'),
    )
    polBtn.click()
    await new Promise((r) => setTimeout(r, 20))
    await nextTick()
    expect(router.currentRoute.value.fullPath).toBe('/sosok/politisi')
  })
})
