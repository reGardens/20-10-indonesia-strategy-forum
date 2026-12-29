import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import IsfFullLayerSections from "../IsfFullLayerSections.vue";
import appRouter from "@/router/index.js";

let app;
let root;

// Tabel rute asli (IsfLink memakai router.resolve untuk memilih <router-link>), tetapi komponen
// halaman diganti stub: push('/beranda') tidak memuat seluruh halaman Beranda + header + footer,
// sehingga test tidak timeout saat suite berjalan paralel.
const RouteStub = { render: () => null };
const stubRoutes = (routes) =>
    routes.map((r) => ({
        ...r,
        ...(r.component ? { component: RouteStub } : {}),
        ...(r.children ? { children: stubRoutes(r.children) } : {}),
    }));

async function renderSections(props = {}) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: stubRoutes(appRouter.options.routes),
    });
    await router.push("/beranda");
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(IsfFullLayerSections, props),
    });
    app.use(router);
    app.mount(root);
    await nextTick();
    return { root, router };
}

beforeEach(() => {
    document.body.innerHTML = "";
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

describe("IsfFullLayerSections", () => {
    it("renders all four EU Reporter editorial pillars correctly with default fallbacks", async () => {
        const { root } = await renderSections({
            sections: {},
            mediaSorotan: [],
        });

        // 1. Pilar Politik
        const secPolitik = root.querySelector("#section-politik");
        expect(secPolitik).not.toBeNull();
        // Judul section = nama kategori / menu navbar.
        expect(root.querySelector("#section-politik").textContent.trim()).toBe("Politik");

        // 2. Pilar Hukum
        const secHukum = root.querySelector("#section-hukum");
        expect(secHukum).not.toBeNull();
        // Judul section = nama kategori / menu navbar.
        expect(root.querySelector("#section-hukum").textContent.trim()).toBe("Hukum");

        // 3. Pilar Kebijakan
        const secKebijakan = root.querySelector("#section-kebijakan");
        expect(secKebijakan).not.toBeNull();
        // Judul section = nama kategori / menu navbar.
        expect(root.querySelector("#section-kebijakan").textContent.trim()).toBe("Kebijakan Publik");

        // 4. Pilar Video
        const secVideo = root.querySelector("#section-video");
        expect(secVideo).not.toBeNull();
        expect(root.textContent).toContain("Multimedia & Video Investigatif");
    });

    it("renders provided custom sections data accurately", async () => {
        const customSections = {
            politik: {
                lead: {
                    title: "Rapat Paripurna DPR Bahas Prioritas Regulasi Sektoral",
                    kicker: "LIPUTAN PARLEMEN",
                    summary: "Paripurna menyepakati daftar 12 RUU prioritas pembahasan tahun berjalan.",
                    publishedAt: "2026-11-10",
                    author: { name: "Bambang Soediro", role: "Wartawan Senior ISF" },
                    readingMinutes: 7,
                    imageUrl: "https://example.com/politik.jpg",
                    to: "/beranda",
                },
                items: [
                    {
                        title: "Komisi XI Sepakati Pengawasan Anggaran Terpadu",
                        kicker: "KOMISI XI",
                        publishedAt: "2026-11-09",
                        summary: "Formula baru transfer ke daerah.",
                        imageUrl: "",
                        to: "/beranda",
                    },
                ],
            },
            hukum: {
                items: [
                    {
                        title: "Putusan MK tentang Batas Usia Capres-Cawapres",
                        kicker: "PUTUSAN MK",
                        publishedAt: "2026-11-10",
                        summary: "Kajian pertimbangan hukum majelis hakim.",
                        imageUrl: "",
                        to: "/beranda",
                    },
                ],
            },
            kebijakan: {
                lead: {
                    title: "Strategi Ketahanan Energi Hijau Nasional 2026",
                    kicker: "STRATEGI ENERGI",
                    summary: "Peningkatan bauran energi baru terbarukan ditopang investasi strategis.",
                    publishedAt: "2026-11-10",
                    author: "Tim Energi ISF",
                    imageUrl: "https://example.com/energi.jpg",
                    to: "/beranda",
                },
                impact: {
                    title: "Dampak Kebijakan Tarif Listrik Industri",
                    kicker: "DAMPAK BIAYA",
                    publishedAt: "2026-11-09",
                    keyPoints: ["Efisiensi beban operasional manufaktur"],
                    to: "/beranda",
                },
                brief: {
                    title: "Catatan Dewan Pakar: Transisi Berkeadilan",
                    kicker: "POLICY BRIEF",
                    publishedAt: "2026-11-08",
                    author: "Dr. Agus Santoso",
                    authorRole: "Pakar Transisi Energi",
                    quote: "Transisi harus menjaga keterjangkauan daya beli rakyat.",
                    to: "/beranda",
                },
            },
            video: {
                featured: {
                    id: 99,
                    title: "Eksklusif: Wawancara Khusus Menkeu Terkait Reformasi Pajak",
                    summary: "Kupas tuntas strategi belanja negara berkeadilan.",
                    category: "Wawancara Utama",
                    duration: "25:30",
                    author: "Redaksi ISF",
                    publishedAt: "2026-11-10",
                    imageUrl: "https://example.com/video.jpg",
                    to: "/media/99",
                },
                playlist: [
                    {
                        id: 100,
                        title: "Bedah Regulasi Fintech & Perlindungan Konsumen",
                        category: "Analisis Kilat",
                        duration: "10:15",
                        author: "Dewan Pakar ISF",
                        publishedAt: "2026-11-09",
                        imageUrl: "",
                        to: "/media/100",
                    },
                ],
            },
        };

        const { root } = await renderSections({
            sections: customSections,
            mediaSorotan: [],
        });

        expect(root.textContent).toContain("Rapat Paripurna DPR Bahas Prioritas Regulasi Sektoral");
        expect(root.textContent).toContain("Putusan MK tentang Batas Usia Capres-Cawapres");
        expect(root.textContent).toContain("Strategi Ketahanan Energi Hijau Nasional 2026");
        expect(root.textContent).toContain("Eksklusif: Wawancara Khusus Menkeu Terkait Reformasi Pajak");
        expect(root.textContent).toContain("25:30");
    });

    it("renders mediaSorotan items with standard /media/:id links even if external url exists", async () => {
        const customMedia = [
            {
                id: 10,
                title: "Sorotan Headline Kustom",
                summary: "Ulasan mendalam target link",
                category: "YouTube",
                duration: "15:00",
                author: "Tim Riset",
                publishedAt: "2026-11-18",
                url: "https://youtube.com/watch?v=ext10",
                to: "/media/10",
            },
            {
                id: 11,
                title: "Video Kedua Eksternal",
                category: "TikTok",
                duration: "03:00",
                author: "Tim Riset",
                publishedAt: "2026-11-17",
                url: "https://tiktok.com/@isf/video/11",
                to: "/media/11",
            },
        ];

        const { root } = await renderSections({
            sections: {},
            mediaSorotan: customMedia,
        });

        const links = root.querySelectorAll(".isf-full-layer-section--video a");
        const hrefs = Array.from(links).map((l) => l.getAttribute("href"));
        expect(hrefs).toContain("/media/10");
        expect(hrefs).toContain("/media/11");
    });

    it("uses mobile list for politik, kebijakan publik, and hukum cards below lead, and omits hukum lead/left descriptions", async () => {
        const { root } = await renderSections({
            sections: {
                hukum: {
                    items: [
                        { id: 1, title: "H1", kicker: "K1", summary: "Desc Kiri 1", imageUrl: "https://example.com/1.jpg", to: "/beranda" },
                        { id: 2, title: "H2", kicker: "K2", summary: "Desc Kiri 2", imageUrl: "https://example.com/2.jpg", to: "/beranda" },
                        { id: 3, title: "H3", kicker: "K3", summary: "Desc Tengah", imageUrl: "https://example.com/3.jpg", to: "/beranda" },
                        { id: 4, title: "H4", kicker: "K4", summary: "Desc Kanan", imageUrl: "https://example.com/4.jpg", to: "/beranda" },
                    ],
                },
            },
            mediaSorotan: [],
        });

        const politikList = root.querySelector('section[aria-labelledby="section-politik"] > div:not(.isf-col-head)');
        expect(politikList?.className).toContain("divide-y");
        expect(politikList?.className).toContain("lg:grid-cols-4");
        expect(politikList?.className).not.toContain("grid-cols-2");

        const kebijakanList = root.querySelector('section[aria-labelledby="section-kebijakan"] > div:not(.isf-col-head)');
        expect(kebijakanList?.className).toContain("divide-y");
        expect(kebijakanList?.className).toContain("lg:grid-cols-4");
        expect(kebijakanList?.className).not.toContain("grid-cols-2");

        const hukumSection = root.querySelector('section[aria-labelledby="section-hukum"]');
        const hukumLists = hukumSection.querySelectorAll(".flex.flex-col");
        expect(hukumLists.length).toBeGreaterThanOrEqual(2);
        expect(hukumSection.querySelectorAll(".grid-cols-2").length).toBe(0);
        expect(hukumSection.textContent).not.toContain("Desc Kiri 1");
        expect(hukumSection.textContent).not.toContain("Desc Tengah");
    });

    it("hides card kickers that duplicate the enclosing section heading", async () => {
        const { root } = await renderSections({
            sections: {
                politik: {
                    lead: {
                        id: 1,
                        title: "Lead Politik",
                        kicker: "POLITIK",
                        category: "Politik",
                        to: "/beranda",
                    },
                    items: [
                        {
                            id: 2,
                            title: "Sub Politik",
                            kicker: "KOMISI II",
                            to: "/beranda",
                        },
                    ],
                },
                hukum: {
                    items: [
                        {
                            id: 10,
                            title: "Hukum Kiri 1",
                            kicker: "HUKUM",
                            publishedAt: "2026-12-07",
                            imageUrl: "https://example.com/h1.jpg",
                            to: "/beranda",
                        },
                        {
                            id: 11,
                            title: "Hukum Kiri 2",
                            kicker: "YURISPRUDENSI",
                            publishedAt: "2026-12-07",
                            to: "/beranda",
                        },
                        {
                            id: 12,
                            title: "Hukum Tengah",
                            kicker: "HUKUM",
                            publishedAt: "2026-12-07",
                            imageUrl: "https://example.com/h3.jpg",
                            to: "/beranda",
                        },
                        {
                            id: 13,
                            title: "Hukum Kanan",
                            kicker: "HUKUM",
                            publishedAt: "2026-12-07",
                            to: "/beranda",
                        },
                    ],
                },
                kebijakan: {
                    items: [
                        {
                            id: 20,
                            title: "Kebijakan 1",
                            kicker: "KEBIJAKAN PUBLIK",
                            category: "Kebijakan",
                            to: "/beranda",
                        },
                        {
                            id: 21,
                            title: "Kebijakan 2",
                            kicker: "",
                            category: "Kebijakan",
                            to: "/beranda",
                        },
                        {
                            id: 22,
                            title: "Kebijakan 3",
                            kicker: "POLICY BRIEF",
                            to: "/beranda",
                        },
                    ],
                },
            },
            mediaSorotan: [],
        });

        const politikKickers = Array.from(
            root.querySelectorAll('section[aria-labelledby="section-politik"] .isf-kicker'),
        ).map((el) => el.textContent.trim());
        expect(politikKickers).not.toContain("POLITIK");
        expect(politikKickers).toContain("KOMISI II");

        const hukumSection = root.querySelector('section[aria-labelledby="section-hukum"]');
        const hukumKickers = Array.from(hukumSection.querySelectorAll(".isf-kicker")).map(
            (el) => el.textContent.trim(),
        );
        expect(hukumKickers).not.toContain("HUKUM");
        expect(hukumKickers).toContain("YURISPRUDENSI");
        // Pastikan tidak ada tanda "/" menggantung tanpa kicker pada overlay Hukum
        const overlayMeta = Array.from(hukumSection.querySelectorAll("p.isf-byline")).map((el) =>
            el.textContent.trim(),
        );
        expect(overlayMeta.some((text) => text.startsWith("/"))).toBe(false);

        const kebijakanKickers = Array.from(
            root.querySelectorAll('section[aria-labelledby="section-kebijakan"] .isf-kicker'),
        ).map((el) => el.textContent.trim());
        expect(kebijakanKickers).not.toContain("KEBIJAKAN PUBLIK");
        expect(kebijakanKickers).not.toContain("Kebijakan");
        expect(kebijakanKickers).toContain("POLICY BRIEF");
    });
});
