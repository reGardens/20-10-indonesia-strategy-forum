import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import SurveiCard from "@/Components/Isf/SurveiCard.vue";
import SurveiChart from "@/Components/Isf/SurveiChart.vue";
import SurveyProgressBar from "@/Components/Isf/Survey/SurveyProgressBar.vue";
import SurveyQuestionScale from "@/Components/Isf/Survey/SurveyQuestionScale.vue";
import SurveyQuestionCheckbox from "@/Components/Isf/Survey/SurveyQuestionCheckbox.vue";
import SurveyQuestionText from "@/Components/Isf/Survey/SurveyQuestionText.vue";
import SurveiView from "@/Pages/Isf/views/SurveiView.vue";
import SurveiDetailView from "@/Pages/Isf/views/SurveiDetailView.vue";
import appRouter from "@/router/index.js";
import * as isfPublicService from "@/api/services/isfPublicService";

// Sesi login (GET /api/isf/me) dimock: tanpa ini SurveiView menunggu request jaringan sungguhan
// (ensureLoaded) sehingga test bergantung pada kecepatan jaringan/port lokal saat suite paralel.
vi.mock("@/api/services/isfSessionService", () => {
    const getSession = () => Promise.resolve({ authenticated: false, name: null });
    const logout = () => Promise.resolve();
    return { getSession, logout, default: { getSession, logout } };
});

let app;
let root;

const mockSurveiItem = {
    id: 1,
    title: "Survei Evaluasi Kinerja Kabinet & Kebijakan Publik",
    slug: "survei-evaluasi-kinerja-kabinet",
    institution: "ISF Riset Strategis",
    is_isf: true,
    topic: "politik",
    region: "nasional",
    survey_period: "20 - 30 Oktober 2026",
    release_date: "2026-11-05",
    sample_size: 1200,
    margin_of_error: "±2.8%",
    confidence_level: "95%",
    sampling_method: "Multistage Random Sampling",
    interview_method: "Tatap Muka",
    headline_stat_value: "73.5%",
    headline_stat_label: "Tingkat Kepuasan Publik",
    headline_stat_comparison: "+4.2% YoY",
    summary: "Mayoritas responden menyatakan puas terhadap kinerja kabinet.",
    expert_analysis: "Stabilitas ekonomi mendorong sentimen positif publik.",
    chart_data: {
        segments: [
            {
                key: "overall",
                label: "Keseluruhan",
                items: [
                    { label: "Puas", value: 73.5, color: "#16a34a" },
                    { label: "Tidak Puas", value: 22.8, color: "#dc2626" },
                    { label: "TT / Rahasia", value: 3.7, color: "#94a3b8" },
                ],
            },
            {
                key: "usia",
                label: "Berdasarkan Usia",
                groups: [
                    {
                        name: "Gen Z",
                        items: [
                            { label: "Puas", value: 68.0, color: "#16a34a" },
                            { label: "Tidak Puas", value: 28.0, color: "#dc2626" },
                        ],
                    },
                ],
            },
        ],
    },
    pdf_path: "/docs/survei/evaluasi-kabinet.pdf",
    pdf_size: "3.2 MB",
    order: 1,
    is_featured: true,
    status: "terbit",
};

const mockSurveiDashboardData = {
    rubrik: {
        key: "survei",
        title: "Survei",
        label: "Survei",
        description: "Dashboard rilis survei opini publik dan metodologi riset.",
        topics: [
            { slug: "semua", name: "Semua Isu" },
            { slug: "politik", name: "Politik" },
            { slug: "ekonomi", name: "Ekonomi" },
        ],
        regions: [
            { slug: "semua", name: "Semua Wilayah" },
            { slug: "nasional", name: "Nasional" },
            { slug: "jawa", name: "Pulau Jawa" },
        ],
        activeTopic: "semua",
        activeRegion: "semua",
    },
    featuredSurvey: mockSurveiItem,
    surveys: [mockSurveiItem],
    meta: {
        currentPage: 1,
        lastPage: 1,
        total: 1,
        perPage: 9,
    },
};

describe("Survei Opini Publik Components & Views", () => {
    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        if (typeof window !== "undefined") {
            window.scrollTo = vi.fn();
        }
    });

    afterEach(() => {
        if (app) {
            app.unmount();
            app = null;
        }
        if (root && root.parentNode) {
            root.parentNode.removeChild(root);
        }
        vi.restoreAllMocks();
    });

    it("SurveiCard renders survey details, badges, and headline stat", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });

        app = createApp({
            render() {
                return h(SurveiCard, { survey: mockSurveiItem });
            },
        });
        app.use(router);
        app.mount(root);

        await router.isReady();
        await nextTick();

        expect(root.textContent).toContain("Survei Evaluasi Kinerja Kabinet");
        expect(root.textContent).toContain("ISF Riset Strategis");
        expect(root.textContent).toContain("ISF Riset");
        expect(root.textContent).toContain("73.5%");
        expect(root.textContent).toContain("1.200");

        const thumbImg = root.querySelector("img");
        expect(thumbImg).toBeTruthy();
        expect(thumbImg.getAttribute("src")).toBe("/images/survei/survei-politik.jpg");
    });

    it("SurveiChart renders segment data and toggles accessible data table", async () => {
        app = createApp({
            render() {
                return h(SurveiChart, { chartData: mockSurveiItem.chart_data });
            },
        });
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Keseluruhan");
        expect(root.textContent).toContain("Berdasarkan Usia");
        expect(root.textContent).toContain("Puas");
        expect(root.textContent).toContain("73.5%");
        expect(root.querySelector(".echarts-survey-chart")).toBeTruthy();

        // Accessible table toggle button exists
        const toggleBtn = Array.from(root.querySelectorAll("button")).find(
            (b) => b.textContent.includes("Tabel Alternatif")
        );
        expect(toggleBtn).toBeTruthy();

        // Click toggle to show data table
        toggleBtn.click();
        await nextTick();

        const table = root.querySelector("table");
        expect(table).toBeTruthy();
        expect(table.textContent).toContain("Kategori");
        expect(table.textContent).toContain("Persentase (%)");
    });

    it("SurveiView renders hero featured survey and survey grid from API", async () => {
        vi.spyOn(isfPublicService, "getSurvei").mockResolvedValue(mockSurveiDashboardData);

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });

        await router.push("/survei");
        await router.isReady();

        app = createApp({
            render() {
                return h(SurveiView);
            },
        });
        app.use(router);
        app.mount(root);

        // Wait for async load
        await nextTick();
        await new Promise((r) => setTimeout(r, 50));
        await nextTick();

        expect(root.textContent).toContain("Data Survei");
        expect(root.textContent).toContain("Survei Evaluasi Kinerja Kabinet");

        const sections = Array.from(root.querySelectorAll("main > section"));
        expect(sections.length).toBe(2);
        expect(sections[0].textContent).toContain("Data Survei");
        expect(sections[1].getAttribute("aria-label")).toBe("Survei Menunggu Jawaban Anda");
        expect(sections[1].className).toContain("hidden");
        expect(root.querySelector('[data-testid="survei-view-guest-login-cta"]')).toBeFalsy();
        expect(root.textContent).not.toContain("Masuk untuk Mengisi Survei");
    });

    it("SurveiView renders 2-column 3-row (6 cards) grid initially and appends via Load More CTA", async () => {
        const page1Surveys = Array.from({ length: 6 }, (_, idx) => ({
            ...mockSurveiItem,
            id: idx + 1,
            slug: `survei-uji-${idx + 1}`,
            title: `Survei Publik Nomor ${idx + 1}`,
        }));
        const page2Surveys = Array.from({ length: 2 }, (_, idx) => ({
            ...mockSurveiItem,
            id: idx + 7,
            slug: `survei-uji-${idx + 7}`,
            title: `Survei Publik Nomor ${idx + 7}`,
        }));

        const spy = vi.spyOn(isfPublicService, "getSurvei")
            .mockResolvedValueOnce({
                ...mockSurveiDashboardData,
                surveys: page1Surveys,
                meta: { currentPage: 1, lastPage: 2, total: 8, perPage: 6 },
            })
            .mockResolvedValueOnce({
                ...mockSurveiDashboardData,
                surveys: page2Surveys,
                meta: { currentPage: 2, lastPage: 2, total: 8, perPage: 6 },
            });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });

        await router.push("/survei");
        await router.isReady();

        app = createApp({
            render() {
                return h(SurveiView);
            },
        });
        app.use(router);
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 50));
        await nextTick();

        expect(spy).toHaveBeenCalledWith(expect.objectContaining({ page: 1, limit: 6 }));

        const grid = root.querySelector("section .grid");
        expect(grid).toBeTruthy();
        expect(grid.className).toContain("md:grid-cols-2");
        expect(grid.className).not.toContain("lg:grid-cols-3");
        expect(grid.children.length).toBe(6);

        const loadMoreBtn = Array.from(root.querySelectorAll("button")).find(
            (b) => b.textContent.includes("Muat Lebih Banyak")
        );
        expect(loadMoreBtn).toBeTruthy();

        loadMoreBtn.click();
        await nextTick();
        await new Promise((r) => setTimeout(r, 50));
        await nextTick();

        expect(spy).toHaveBeenCalledWith(expect.objectContaining({ page: 2, limit: 6 }));
        expect(grid.children.length).toBe(8);
        expect(root.textContent).toContain("Survei Publik Nomor 8");

        const remainingLoadMoreBtn = Array.from(root.querySelectorAll("button")).find(
            (b) => b.textContent.includes("Muat Lebih Banyak")
        );
        expect(remainingLoadMoreBtn).toBeFalsy();
    });

    it("SurveiDetailView renders full methodology, expert analysis, and PDF card", async () => {
        vi.spyOn(isfPublicService, "getSurveiDetail").mockResolvedValue({
            survey: mockSurveiItem,
            relatedSurveys: [],
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });

        await router.push("/survei/survei-evaluasi-kinerja-kabinet");
        await router.isReady();

        app = createApp({
            render() {
                return h(SurveiDetailView);
            },
        });
        app.use(router);
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 50));
        await nextTick();

        expect(root.textContent).toContain("Survei Evaluasi Kinerja Kabinet");
        expect(root.textContent).toContain("73.5%");
        expect(root.textContent).toContain("Spesifikasi & Metodologi Survei");
        expect(root.textContent).toContain("Multistage Random Sampling");
        expect(root.textContent).toContain("Analisis Pakar & Implikasi Strategis Kebijakan");
        expect(root.textContent).toContain("Unduh Dokumen Laporan (PDF)");
        expect(root.textContent).toContain("Unduh PDF");
    });

    it("SurveiDetailView mode polling member memakai 2 langkah (Lanjut ke Pertanyaan) & menyembunyikan hasil sebelum ditutup", async () => {
        const pollItem = {
            ...mockSurveiItem,
            id: 99,
            is_member_active: true,
            mode_survei: "member_poll",
            result_visibility: "hidden_until_closed",
            is_closed: false,
            region: "jawa",
            region_label: "Pulau Jawa",
            questions: [
                { id: "q1", type: "scale", question: "Bagaimana kepuasan Anda?", required: true },
            ],
        };

        // 1. User sudah selesai mengisi -> statistik & chart disembunyikan
        vi.spyOn(isfPublicService, "getSurveiDetail").mockResolvedValue({
            survey: { ...pollItem, chart_data: { segments: [] } },
            relatedSurveys: [],
            is_completed: true,
            can_view_results: false,
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });

        await router.push(`/survei/${pollItem.slug}/selesai`);
        await router.isReady();

        app = createApp({
            render() {
                return h(SurveiDetailView);
            },
        });
        app.use(router);
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 50));
        await nextTick();

        expect(root.textContent).not.toContain("Jajak Pendapat Anggota ISF (Non-Representatif)");
        expect(root.textContent).toContain("5 Menit");
        expect(root.textContent).not.toContain("Unduh Dokumen Laporan (PDF)");
        expect(root.textContent).not.toContain("Hasil Sementara Disembunyikan Hingga Survei Ditutup");
        expect(root.textContent).not.toContain("1. Data Diri");
        expect(root.textContent).toContain("Masuk Terlebih Dahulu");
    });

    it("SurveiView memposisikan bar filter di atas main (garis merah) dan mengecualikan survei yang sudah selesai dari Data Survei", async () => {
        vi.spyOn(isfPublicService, "getSurvei").mockResolvedValue({
            ...mockSurveiDashboardData,
            surveys: [
                { ...mockSurveiItem, id: 1, title: "Survei Belum Diisi", member_status: "belum_diisi" },
                { ...mockSurveiItem, id: 2, slug: "survei-selesai", title: "Survei Sudah Selesai", member_status: "selesai" },
            ],
            meta: { currentPage: 1, lastPage: 1, total: 2, perPage: 6 },
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/survei");
        await router.isReady();

        app = createApp({ render: () => h(SurveiView) });
        app.use(router);
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 50));
        await nextTick();

        const searchInput = root.querySelector('input[placeholder="Cari survei..."]');
        const mainEl = root.querySelector("main");
        expect(searchInput).toBeTruthy();
        expect(mainEl).toBeTruthy();
        expect(mainEl.contains(searchInput)).toBe(false);
        expect(mainEl.textContent).toContain("Survei Belum Diisi");
        expect(mainEl.textContent).not.toContain("Survei Sudah Selesai");
    });

    it("SurveyProgressBar bersifat sticky, tanpa Kelengkapan Pengisian, dan kartu soal menampilkan tipe soal jelas tanpa teks bantuan di bawah", async () => {
        app = createApp({
            render() {
                return h("div", [
                    h(SurveyProgressBar, { currentStep: 2, totalSteps: 2, estimatedMinutes: 4, progress: 50 }),
                    h(SurveyQuestionScale, { question: { id: "s1", question: "Soal skala?", required: true }, number: 1, modelValue: 7 }),
                    h(SurveyQuestionCheckbox, { question: { id: "c1", question: "Soal ceklis?", options: ["A", "B"] }, number: 2, modelValue: ["A"] }),
                    h(SurveyQuestionText, { question: { id: "t1", question: "Soal esai?" }, number: 3, modelValue: "Uji" }),
                ]);
            },
        });
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("Langkah 2 dari 2");
        expect(root.textContent).toContain("Auto-save aktif");
        expect(root.textContent).not.toContain("Kelengkapan Pengisian");
        expect(root.textContent).toContain("Skala Penilaian");
        expect(root.textContent).toContain("Pilihan Majemuk");
        expect(root.textContent).toContain("Esai / Jawaban Singkat");
        expect(root.textContent).not.toContain("Pilihan Anda:");
        expect(root.textContent).not.toContain("Total terpilih:");
        expect(root.textContent).not.toContain("Format: Teks Bebas");
    });
});
