import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import { VueQueryPlugin } from "@tanstack/vue-query";
import appRouter from "@/router/index.js";
import InfografikView from "@/Pages/Isf/views/InfografikView.vue";
import MediaView from "@/Pages/Isf/views/MediaView.vue";
import InsightView from "@/Pages/Isf/views/InsightView.vue";
import ArticleDetailView from "@/Pages/Isf/views/ArticleDetailView.vue";
import IsfFullLayerSections from "@/Components/Isf/IsfFullLayerSections.vue";
import IsfInsightSlider from "@/Components/Isf/IsfInsightSlider.vue";

const mockGetInfografik = vi.hoisted(() => vi.fn());
const mockGetMediaSorotan = vi.hoisted(() => vi.fn());
const mockGetInsight = vi.hoisted(() => vi.fn());
const mockGetArtikel = vi.hoisted(() => vi.fn());

vi.mock("@/api/services/isfPublicService", async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        getInfografik: (...args) => mockGetInfografik(...args),
        getMediaSorotan: (...args) => mockGetMediaSorotan(...args),
        getInsight: (...args) => mockGetInsight(...args),
        getArtikel: (...args) => mockGetArtikel(...args),
    };
});

let app;
let root;

async function mountView(Component, props = {}, initialPath = "/beranda") {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: appRouter.options.routes,
    });
    await router.push(initialPath);
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(Component, props),
    });
    app.use(router);
    app.use(VueQueryPlugin);
    app.mount(root);
    for (let i = 0; i < 4; i++) {
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
    }
    return { root, router };
}

beforeEach(() => {
    document.body.innerHTML = "";
    vi.clearAllMocks();
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

describe("Revisi Infografik, Multimedia, dan ISF Insight", () => {
    it("InfografikView menggunakan layout penuh seperti rubrik artikel, tab kategori dinamis dari data, filter search & tanggal di kanan, dan pagination", async () => {
        const items = Array.from({ length: 14 }, (_, idx) => ({
            id: idx + 1,
            slug: `apbn-2026-${idx + 1}`,
            to: `/infografik/apbn-2026-${idx + 1}`,
            title: `Postur APBN 2026 #${idx + 1}`,
            category: idx % 2 === 0 ? "kebijakan" : "hukum",
            categoryLabel: idx % 2 === 0 ? "Kebijakan Publik" : "Hukum",
            creditTeam: "Tim Editorial ISF",
            publishedAt: "2026-12-22",
            imageUrl: "https://example.test/1.png",
            thumbnailUrl: "https://example.test/1.png",
        }));
        mockGetInfografik.mockResolvedValue({
            data: items,
        });

        await mountView(InfografikView, {}, "/infografik");
        const header = root.querySelector("header");
        expect(header.classList.contains("bg-isf-navy")).toBe(true);
        expect(root.querySelector("h1.isf-rubrik-hero-title")?.textContent.trim()).toBe("INFOGRAFIK");
        expect(root.querySelector('select[aria-label="Filter Isu dan Sektor Terkait"]')).toBeNull();
        expect(root.querySelector('select[aria-label="Filter Tipe Visual"]')).toBeNull();

        // Tab kategori dinamis berdasarkan data yang tersedia (Semua, Kebijakan Publik, Hukum)
        const tablist = root.querySelector('[role="tablist"]');
        expect(tablist).not.toBeNull();
        const tabLabels = Array.from(tablist.querySelectorAll("button")).map((b) => b.textContent.trim());
        expect(tabLabels).toEqual(["Semua", "Kebijakan Publik", "Hukum"]);

        // Search & DatePicker di sebelah kanan
        expect(root.querySelector('input[aria-label="Cari judul infografik"]')).not.toBeNull();
        expect(root.querySelector('input[aria-label="Filter tanggal publikasi infografik"]')).not.toBeNull();

        expect(root.textContent).not.toContain("Menampilkan");
        expect(root.textContent).not.toContain("Lihat detail");
        expect(root.textContent).toContain("Tim Editorial ISF");
        expect(root.querySelectorAll("article").length).toBe(12);
        expect(root.querySelector('nav[aria-label="pagination"]')).not.toBeNull();
    });

    it("Multimedia & Video Investigatif memakai label 'Lihat semua' merah identitas menuju /media, 7 item beranda tanpa icon play merah, dan MediaView berlayout seragam", async () => {
        await mountView(IsfFullLayerSections, { sections: {}, mediaSorotan: [] }, "/beranda");
        const videoSection = root.querySelector('section[aria-labelledby="section-video"]');
        const actionLink = videoSection.querySelector("a");
        expect(actionLink.textContent.trim()).toBe("Lihat semua");
        expect(actionLink.className).toContain("text-isf-red");
        expect(actionLink.getAttribute("href")).toBe("/media");
        // 1 featured + 6 playlist = 7 article
        expect(videoSection.querySelectorAll("article").length).toBe(7);

        app.unmount();
        document.body.innerHTML = "";

        const mediaItems = Array.from({ length: 13 }, (_, idx) => {
            const category = idx === 1 ? "Instagram" : idx === 2 ? "TikTok" : "YouTube";
            return {
                id: idx + 1,
                title: `Liputan Investigasi Tata Kelola Sawit ${idx + 1}`,
                category,
                duration: "14:20",
                summary: "Ringkasan video tidak boleh tampil pada kartu.",
                author: "Tim Investigasi ISF",
                publishedAt: "2026-12-22",
                imageUrl: `https://example.test/media-${idx + 1}.jpg`,
                to: `/media/${idx + 1}`,
            };
        });
        mockGetMediaSorotan.mockResolvedValue({ data: mediaItems });

        await mountView(MediaView, {}, "/media");
        expect(root.querySelector("header.bg-isf-navy")).not.toBeNull();
        expect(root.textContent).toContain("MULTIMEDIA & VIDEO INVESTIGATIF");
        expect(root.textContent).toContain("Liputan Investigasi Tata Kelola Sawit 1");
        expect(root.textContent).not.toContain("Semua Media");
        expect(root.textContent).not.toContain("Menampilkan");
        expect(root.textContent).not.toContain("Ringkasan video tidak boleh tampil");
        expect(root.textContent).not.toContain("Muat Lebih Banyak");
        expect(root.querySelector('input[aria-label="Cari judul video atau topik diskusi"]')).not.toBeNull();
        expect(root.querySelector('input[aria-label="Filter tanggal publikasi media"]')).not.toBeNull();
        expect(root.querySelector(".xl\\:grid-cols-4")).not.toBeNull();
        expect(root.querySelectorAll("article").length).toBe(12);
        // Hanya 1 label YouTube pada thumbnail (tidak ganda di atas judul)
        const firstCard = root.querySelector("article");
        expect(firstCard.querySelector("h2")?.previousElementSibling).toBeNull();
        // Instagram & TikTok (kartu ke-2 & ke-3) pakai object-contain tanpa zoom hover; YouTube pakai object-cover
        const cardImgs = Array.from(root.querySelectorAll("article img"));
        expect(cardImgs[0].className).toContain("object-cover");
        expect(cardImgs[1].className).toContain("object-contain");
        expect(cardImgs[1].className).not.toContain("group-hover:scale-105");
        expect(cardImgs[2].className).toContain("object-contain");
        expect(cardImgs[2].className).not.toContain("group-hover:scale-105");
    });

    it("IsfInsightSlider menampilkan badge Sintesis ISF / Data Eksternal, inisial 2 huruf, dan tombol More Insight rata kanan tanpa border", async () => {
        await mountView(
            IsfInsightSlider,
            {
                insights: [
                    {
                        id: "1",
                        title: "Insight Internal 1",
                        sourceType: "internal",
                        readMoreUrl: "/artikel/kebijakan/uji",
                        author: { name: "Johan Prasetia", role: "Analis", avatar: "" },
                        unit: "%",
                        data: [{ label: "Setuju", value: 72 }],
                    },
                    {
                        id: "2",
                        title: "Insight Eksternal 2",
                        sourceType: "eksternal",
                        sourceUrl: "https://bps.go.id/data",
                        author: { name: "Dewi Lestari", role: "Peneliti", avatar: "" },
                        unit: "%",
                        data: [{ label: "Rilis", value: 55 }],
                    },
                ],
                showMoreButton: true,
            },
            "/beranda",
        );

        expect(root.querySelector('[data-testid="insight-counter"]')?.textContent.trim()).toBe("1/2");
        expect(root.querySelector('[data-testid="insight-source-badge"]')?.textContent.trim()).toBe("Sintesis ISF");
        expect(root.textContent).toContain("JP");
        const moreBtn = root.querySelector('[data-testid="more-insight-btn"]');
        expect(moreBtn).not.toBeNull();
        expect(moreBtn.textContent.trim()).toBe("More Insight");
        expect(moreBtn.getAttribute("href")).toBe("/insight");
        expect(moreBtn.parentElement?.className).toContain("justify-end");
        expect(moreBtn.className).not.toContain("border-neutral-300");

        // Judul pada Beranda / Insight dapat diklik menuju artikel tertaut
        const titleLink = root.querySelector("figcaption h3 a");
        expect(titleLink).not.toBeNull();
        expect(titleLink.getAttribute("href")).toBe("/artikel/kebijakan/uji");

        // Geser ke slide ke-2 (Eksternal)
        root.querySelector('button[aria-label="Insight berikutnya"]').click();
        await nextTick();
        expect(root.querySelector('[data-testid="insight-source-badge"]')?.textContent.trim()).toBe("Data Eksternal");

        // Preview mode hideTopStat menyembunyikan statistik atas chart
        app.unmount();
        document.body.innerHTML = "";
        await mountView(
            IsfInsightSlider,
            {
                insights: [
                    {
                        id: "1",
                        title: "Preview Insight",
                        sourceType: "internal",
                        unit: "%",
                        data: [{ label: "Keuangan", value: 64 }],
                    },
                ],
                hideTopStat: true,
            },
            "/beranda",
        );
        expect(root.querySelector('[data-testid="insight-top-stat"]')).toBeNull();
    });

    it("ArticleDetailView menyembunyikan link baca selengkapnya & footer link di bawah ISF Insight, dan InsightView berlayout seragam dengan pagination", async () => {
        mockGetArtikel.mockResolvedValue({
            data: {
                id: 55,
                slug: "artikel-dengan-insight",
                title: "Artikel Dengan Insight Terkait",
                category: "Kebijakan Publik",
                categorySlug: "kebijakan",
                path: "/artikel/kebijakan/artikel-dengan-insight",
                publishedAt: "2026-12-22",
                author: { name: "Analis ISF", role: "Peneliti Kebijakan" },
                body: "<p>Isi utama artikel.</p>",
                tags: [{ id: 1, name: "Regulasi", slug: "regulasi" }],
                insight: {
                    id: "99",
                    title: "Grafik Pendukung Artikel",
                    description: "Ringkasan grafik.",
                    sourceType: "internal",
                    sourceTitle: "Judul Artikel Rujukan Tidak Tampil",
                    readMoreUrl: "/artikel/kebijakan/artikel-dengan-insight",
                    unit: "%",
                    data: [{ label: "Mendukung", value: 64 }],
                },
            },
            related: [],
            recentArticles: [],
        });

        await mountView(ArticleDetailView, {}, "/artikel/kebijakan/artikel-dengan-insight");
        const insightEl = root.querySelector('[data-testid="artikel-insight"]');
        const tagsEl = root.querySelector('[data-testid="artikel-tags"]');
        expect(insightEl).not.toBeNull();
        expect(tagsEl).not.toBeNull();
        expect(insightEl.textContent).toContain("Grafik Pendukung Artikel");
        expect(insightEl.textContent).not.toContain("Baca selengkapnya");
        expect(insightEl.textContent).not.toContain("Judul Artikel Rujukan Tidak Tampil");
        // Pastikan posisi insight sebelum tags di DOM
        expect(Boolean(insightEl.compareDocumentPosition(tagsEl) & Node.DOCUMENT_POSITION_FOLLOWING)).toBe(true);

        app.unmount();
        document.body.innerHTML = "";

        mockGetInsight.mockResolvedValue({
            data: [
                {
                    id: "99",
                    title: "Arsip Insight Kebijakan",
                    description: "Deskripsi arsip insight tetap tampil tanpa tautan baca selengkapnya.",
                    sourceType: "internal",
                    sourceTitle: "Judul Artikel Tertaut Harus Tersembunyi",
                    readMoreUrl: "/artikel/kebijakan/arsip",
                    unit: "%",
                    data: [{ label: "Poin", value: 80 }],
                },
            ],
            meta: { currentPage: 1, lastPage: 2, perPage: 9, total: 12 },
            sectors: ["kebijakan"],
        });

        await mountView(InsightView, {}, "/insight");
        const header = root.querySelector("header.bg-isf-navy");
        expect(header).not.toBeNull();
        expect(header.querySelector("p.text-neutral-300")).toBeNull();
        expect(root.querySelector('select[aria-label="Filter Topik Kebijakan"]')).toBeNull();
        expect(root.textContent).toContain("Arsip Insight Kebijakan");
        expect(root.textContent).not.toContain("Baca selengkapnya");
        expect(root.textContent).not.toContain("Judul Artikel Tertaut Harus Tersembunyi");
        expect(root.querySelector("figcaption h3 a")?.getAttribute("href")).toBe("/artikel/kebijakan/arsip");
        expect(root.textContent).not.toContain("Muat Lebih Banyak");
        expect(root.querySelector('input[aria-label="Filter tanggal publikasi insight"]')).not.toBeNull();
        expect(root.querySelector('nav[aria-label="pagination"]')).not.toBeNull();
    });
});
