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
import { setLandingContentVisibility } from "@/Composables/useLandingContentVisibility";
import CmsSurveyIndex from "@/Pages/Cms/Isf/Survey/Index.vue";
import CmsSurveyForm from "@/Pages/Cms/Isf/Survey/Form.vue";
import SelectContent from "@/Components/UI/SelectContent.vue";
import SosokSurveyEvaluasiTab from "@/Components/Isf/Survey/SosokSurveyEvaluasiTab.vue";
import http from "@/api/http";

vi.mock("@inertiajs/vue3", () => ({
    Head: { name: "Head", render: () => null },
    Link: {
        name: "Link",
        props: ["href"],
        render() {
            return h("a", { href: this.href }, this.$slots.default?.());
        },
    },
    router: { visit: vi.fn() },
    usePage: () => ({
        props: { auth: { user: { name: "Super Admin", roles: ["super-admin"], permissions: ["*"] } } },
    }),
}));

vi.mock("@/Layouts/CmsLayout.vue", () => ({
    default: {
        name: "CmsLayout",
        render() {
            return h("div", this.$slots.default?.());
        },
    },
}));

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

    it("SurveiView memposisikan Sosok paling kiri (tanpa Semua Survei) dan kategori Politik/Kebijakan tidak menduplikasi modul Sosok", async () => {
        vi.spyOn(isfPublicService, "getSurvei").mockResolvedValue({
            ...mockSurveiDashboardData,
            rubrik: {
                ...mockSurveiDashboardData.rubrik,
                categories: [
                    { slug: "sosok", name: "Sosok", type: "sosok" },
                    { slug: "politik", name: "Politik", type: "artikel" },
                    { slug: "hukum", name: "Hukum", type: "artikel" },
                    { slug: "kebijakan", name: "Kebijakan Publik", type: "artikel" },
                ],
            },
        });
        vi.spyOn(isfPublicService, "getSurveiTokoh").mockResolvedValue({
            config: { paywall_enabled: true, paywall_locked: true, has_member_access: false },
            parameters: [
                { key: "popularity", label: "Popularitas", definition: "Pengenalan publik" },
                { key: "public_likability", label: "Kesukaan Publik", definition: "Afeksi publik" },
                { key: "public_trust", label: "Kepercayaan Publik", definition: "Keyakinan publik" },
                { key: "electability", label: "Keterpilihan", definition: "Dukungan universal" },
                { key: "honesty", label: "Kejujuran", definition: "Integritas" },
                { key: "character", label: "Karakter / Sifat", definition: "Etika" },
                { key: "leadership", label: "Kepemimpinan", definition: "Visi strategis" },
            ],
            candidates: [
                {
                    id: 1,
                    slug: "budi-santoso",
                    name: "Budi Santoso",
                    role_label: "Eksekutif",
                    bio: "Pejabat eksekutif.",
                    code_id: "BUDI-2026",
                    survey_status: "open",
                    period_label: "Desember 2026",
                    min_respondents_threshold: 0,
                    below_threshold: false,
                    tokoh_url: "/sosok/budi-santoso",
                    policy_matrix_url: "/sosok/budi-santoso/analisis",
                    member_track: { average: 7.6, count: 148, calibrated: true, scores: null },
                    ai_track: { average: 7.3, status: "editor_checked", scores: null, citations: [] },
                    history: [],
                    user_has_voted: false,
                },
            ],
            methodology: { excluded_sources: "Artikel opini & podcast internal ISF dikecualikan." },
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
        await new Promise((r) => setTimeout(r, 60));
        await nextTick();

        // CTA Kategori: "Sosok" paling kiri (Semua Survei sudah di-takeout)
        const ctaButtons = Array.from(root.querySelectorAll('[data-testid^="survei-kategori-cta-"]'));
        expect(ctaButtons.length).toBeGreaterThanOrEqual(4);
        expect(ctaButtons[0].getAttribute("data-testid")).toBe("survei-kategori-cta-sosok");
        expect(ctaButtons[0].textContent.trim()).toBe("Sosok");
        expect(root.querySelector('[data-testid="survei-kategori-cta-semua"]')).toBeFalsy();

        // Konten survei lama (Data Survei) dan judul duplikat di body di-takeout
        const mainEl = root.querySelector("main");
        expect(mainEl).toBeTruthy();
        expect(mainEl.textContent).not.toContain("Data Survei");
        expect(mainEl.textContent).not.toContain("Survei Tokoh Politik ISF");

        // Search bar telah di-takeout dari halaman daftar /survei
        expect(root.querySelector('input[placeholder="Cari sosok survei..."]')).toBeFalsy();

        // Paywall member mengunci 7 parameter & ikon kunci + Ambang Batas (Threshold) tampil + Riwayat header tetap terlihat
        expect(root.querySelector('[data-testid="tokoh-survey-select"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-member-paywall-overlay"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-ai-paywall-overlay"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-history-paywall-overlay"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-vote-lock-overlay"]')).toBeTruthy();
        expect(mainEl.textContent).toContain("Ambang batas (threshold)");
        expect(mainEl.textContent).toContain("Riwayat Tren Lintas Periode");
        expect(mainEl.textContent).not.toContain("Whitelist Fase 1: Dewan Pers");

        // Pindah ke kategori Politik -> tidak menampilkan data Sosok (Budi Santoso)
        const politikBtn = root.querySelector('[data-testid="survei-kategori-cta-politik"]');
        politikBtn.click();
        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();
        expect(root.querySelector('[data-testid="survei-kanal-modular-notice"]')).toBeTruthy();
        expect(mainEl.textContent).not.toContain("Budi Santoso");
    });

    it("SurveiView kategori Sosok menampilkan Policy Matrix Terkait saat ACL kebijakan_policy_brief aktif dan menyembunyikannya saat nonaktif", async () => {
        setLandingContentVisibility({ kebijakan_policy_brief: false });
        vi.spyOn(isfPublicService, "getSurvei").mockResolvedValue(mockSurveiDashboardData);
        vi.spyOn(isfPublicService, "getSurveiTokoh").mockResolvedValue({
            config: { paywall_enabled: false, paywall_locked: false, has_member_access: true },
            parameters: [
                { key: "popularity", label: "Popularitas", definition: "Pengenalan publik" },
                { key: "public_likability", label: "Kesukaan Publik", definition: "Afeksi publik" },
                { key: "public_trust", label: "Kepercayaan Publik", definition: "Keyakinan publik" },
                { key: "electability", label: "Keterpilihan", definition: "Dukungan universal" },
                { key: "honesty", label: "Kejujuran", definition: "Integritas" },
                { key: "character", label: "Karakter / Sifat", definition: "Etika" },
                { key: "leadership", label: "Kepemimpinan", definition: "Visi strategis" },
            ],
            candidates: [
                {
                    id: 1,
                    slug: "budi-santoso",
                    name: "Budi Santoso",
                    role_label: "Eksekutif",
                    bio: "Pejabat eksekutif.",
                    code_id: "BUDI-2026",
                    survey_status: "open",
                    period_label: "Desember 2026",
                    min_respondents_threshold: 0,
                    below_threshold: false,
                    tokoh_url: "/sosok/budi-santoso",
                    policy_matrix_url: "/sosok/budi-santoso/analisis",
                    member_track: {
                        average: 7.6,
                        count: 148,
                        calibrated: true,
                        scores: { popularity: 8.4, public_likability: 7.5, public_trust: 7.4, electability: 7.8, honesty: 7.2, character: 7.3, leadership: 7.9 },
                    },
                    ai_track: {
                        average: 7.3,
                        status: "editor_checked",
                        scores: { popularity: 8.1, public_likability: 6.9, public_trust: 7.0, electability: null, honesty: 6.8, character: 7.2, leadership: 7.5 },
                        citations: [{ source: "Kompas.com", date: "18 Des 2026", title: "Evaluasi kinerja", url: "https://kompas.com" }],
                    },
                    history: [{ period: "Desember 2026", member: "7.6 (n = 148)", ai: "7.3 (6/7 parameter)", status: "Open" }],
                    user_has_voted: false,
                },
            ],
            methodology: { excluded_sources: "Artikel opini & podcast internal ISF dikecualikan." },
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/survei?kategori=sosok");
        await router.isReady();

        app = createApp({ render: () => h(SurveiView) });
        app.use(router);
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 60));
        await nextTick();

        const mainEl = root.querySelector("main");
        const exportBar = root.querySelector('[data-testid="tokoh-survey-export-bar"]');
        expect(exportBar).toBeFalsy();
        expect(mainEl.textContent).not.toContain("Ekspor CSV");
        expect(mainEl.textContent).not.toContain("Laporan PDF");
        expect(mainEl.textContent).toContain("Skor Member Login (Netizen)");
        expect(mainEl.textContent).toContain("Skor Analisis AI (Berbasis Bukti)");
        expect(root.querySelector('[data-testid="tokoh-ai-status-text"]')?.textContent).toContain("Editor Checked");
        expect(root.querySelector('[data-testid="tokoh-ai-status-text"]')?.textContent).not.toContain("editor_checked");
        expect(mainEl.textContent).toContain("Data Belum Cukup");
        expect(mainEl.textContent).toContain("Riwayat Tren Lintas Periode");
        expect(root.querySelector('[data-testid="tokoh-profile-cta"]')).toBeFalsy();
        expect(root.querySelector('[data-testid="tokoh-profile-card-link"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-policy-matrix-cta"]')).toBeFalsy();

        setLandingContentVisibility({ kebijakan_policy_brief: true });
        await nextTick();
        expect(root.querySelector('[data-testid="tokoh-policy-matrix-cta"]')).toBeTruthy();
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

    it("SelectContent menonaktifkan bodyLock secara default agar scrollbar halaman Sosok tidak hilang", () => {
        expect(SelectContent.props.bodyLock.default).toBe(false);
    });

    it("CMS Survei Sosok Politik menampilkan 2 card KPI non-clickable, kolom Threshold, suara real, serta hanya tombol Edit (tanpa Create & Delete)", async () => {
        vi.spyOn(http, "get").mockResolvedValue({
            data: {
                data: [
                    {
                        id: 10,
                        tokoh_id: 5,
                        name: "Dr. Ir. H. Andi Amran Sulaiman, M.P.",
                        position: "Menteri Pertanian RI",
                        role_category: "eksekutif-birokrat",
                        role_category_label: "Eksekutif & Birokrat",
                        member_average: 8.2,
                        member_count: 18740,
                        effective_threshold: 10,
                        ai_average: 8.3,
                        ai_citations_count: 284,
                        gap: 0.1,
                        survey_status: "open",
                        is_incomplete: false,
                    },
                    {
                        id: 11,
                        tokoh_id: 6,
                        name: "Tokoh Input Cepat",
                        position: "Pengamat",
                        role_category: "akademisi-pakar",
                        role_category_label: "Akademisi & Pakar",
                        member_average: null,
                        member_count: 0,
                        effective_threshold: 10,
                        ai_average: null,
                        ai_citations_count: 0,
                        gap: null,
                        survey_status: "hidden",
                        is_incomplete: true,
                        incomplete_reasons: ["Input Cepat Artikel"],
                    },
                ],
                stats: {
                    total_tokoh: 2,
                    total_tokoh_aktif: 1,
                    total_suara_member: 18740,
                    sosok_belum_lengkap: 1,
                    top_surveyed: {
                        name: "Dr. Ir. H. Andi Amran Sulaiman, M.P.",
                        count: 18740,
                    },
                },
                categories: [
                    { value: "eksekutif-birokrat", label: "Eksekutif & Birokrat" },
                ],
            },
        });

        app = createApp({ render: () => h(CmsSurveyIndex) });
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        expect(root.querySelector('[data-testid="kpi-total-sosok"]')?.textContent).toContain("2");
        expect(root.querySelector('[data-testid="kpi-total-sosok"]')?.textContent).toContain("Informasi sosok belum lengkap: 1");
        expect(root.querySelector('[data-testid="kpi-suara-member"]')?.textContent).toContain("18.740");
        expect(root.querySelector('[data-testid="kpi-suara-member"]')?.textContent).toContain("Andi Amran");
        expect(root.querySelector('[data-testid="kpi-sosok-belum-lengkap"]')).toBeFalsy();
        expect(root.querySelector('input[placeholder="Cari nama sosok atau jabatan..."]')).toBeTruthy();
        expect(root.textContent).toContain("Skor Member (Netizen)");
        expect(root.textContent).toContain("82.0 / 100");
        expect(root.textContent).toContain("18.740 suara");
        expect(root.textContent).toContain("Threshold");
        expect(root.textContent).toContain("18.740 / 10");
        expect(root.textContent).toContain("Sangat Baik");
        expect(root.textContent).toContain("— / 100");
        expect(root.textContent).not.toContain("Data Belum Cukup");
        expect(root.textContent).toContain("Skor AI (Jejak Media)");
        expect(root.textContent).toContain("Selisih (Gap)");
        expect(root.textContent).toContain("284 Bukti");
        expect(root.textContent).toContain("Belum Lengkap");
        expect(root.textContent).not.toContain("Tambah Survei Baru");
        expect(root.textContent).not.toContain("Pengaturan Paywall & Ambang Batas");
        expect(root.textContent).not.toContain("Hapus");
        const editLinks = Array.from(root.querySelectorAll('a[href*="/cms/survei/"]'));
        expect(editLinks.length).toBe(2);
        expect(editLinks[0].getAttribute("href")).toBe("/cms/survei/10/edit");
    });

    it("SosokSurveyEvaluasiTab merender dual-track 0-100, predikat Brief Teknis Final (2), jejak sitasi, dan disclaimer", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/sosok/andi-amran/survei");
        await router.isReady();

        const cand = {
            slug: "andi-amran",
            name: "Andi Amran",
            period_label: "Desember 2026",
            min_respondents_threshold: 10,
            member_track: {
                average: 8.15,
                count: 18740,
                calibrated: true,
                scores: { popularity: 8.9, public_likability: 8.3, public_trust: 8.1, electability: 7.8, honesty: 8.0, character: 8.2, leadership: 8.4 },
            },
            ai_track: {
                average: 8.32,
                confidence: 0.91,
                scores: { popularity: 9.1, public_likability: 8.2, public_trust: 8.3, electability: 8.0, honesty: 8.1, character: 8.4, leadership: 8.6 },
                citations: [
                    { source: "Kompas", date: "19 Des", title: "Penilaian publik strategis", url: "https://kompas.com", is_featured_snippet: true },
                    { source: "Setkab RI", date: "22 Des", title: "Koordinasi eksekutif nasional", url: "https://setkab.go.id", is_featured_snippet: true },
                    { source: "LKBN Antara", date: "25 Des", title: "Kepuasan kepemimpinan", url: "https://antaranews.com", is_featured_snippet: true },
                    { source: "BPS", date: "26 Des", title: "Data penunjang tambahan", url: "https://bps.go.id", is_featured_snippet: false },
                ],
            },
            history: [
                { period: "Desember 2026", member: "81.5 / 100 (18740 suara)", ai: "83.2 / 100 (7/7 parameter)", status: "Open" },
            ],
        };
        const params = [
            { key: "popularity", label: "Popularitas" },
            { key: "public_likability", label: "Kesukaan Publik" },
            { key: "public_trust", label: "Kepercayaan Publik" },
            { key: "electability", label: "Keterpilihan" },
            { key: "honesty", label: "Kejujuran" },
            { key: "character", label: "Karakter / Sifat" },
            { key: "leadership", label: "Kepemimpinan" },
        ];

        app = createApp({ render: () => h(SosokSurveyEvaluasiTab, { candidate: cand, parameters: params }) });
        app.use(router);
        app.mount(root);
        await nextTick();

        expect(root.textContent).toContain("SKOR MEMBER (NETIZEN)");
        expect(root.textContent).toContain("SKOR ANALISIS AI (JEJAK MEDIA)");
        expect(root.textContent).not.toContain("Ekspor CSV");
        expect(root.textContent).not.toContain("Laporan PDF");
        expect(root.querySelector('[data-testid="sosok-tab-export-csv-btn"]')).toBeFalsy();
        expect(root.querySelector('[data-testid="sosok-tab-export-pdf-btn"]')).toBeFalsy();
        expect(root.textContent).toContain("Ambang batas (threshold) sampel minimal adalah > 10 suara");
        expect(root.textContent).toContain("Riwayat Tren Lintas Periode");
        expect(root.textContent).toContain("81.5");
        expect(root.textContent).toContain("83.2");
        expect(root.textContent).toContain("Sangat Baik");
        expect(root.textContent).toContain("Tingkat Keyakinan: Tinggi (91%)");
        expect(root.textContent).toContain("18.740 suara");
        expect(root.textContent).toContain("Jejak Bukti Terverifikasi AI");
        expect(root.textContent).toContain("Lihat Semua 4 Jejak Bukti & Referensi");
        expect(root.textContent).toContain("Diferensiasi Metodologi ISF");
        expect(root.textContent).toContain("Evaluasi Sosok Ini Sudah Tercatat");
    });

    it("CMS Survei Form menampilkan profil sosok read-only tanpa threshold aktif, pure JSON AI + Copy Template AI, tanpa Riwayat Tren", async () => {
        vi.spyOn(http, "get").mockResolvedValue({
            data: {
                data: {
                    id: 10,
                    tokoh_id: 5,
                    tokoh_slug: "andi-amran",
                    tokoh_name: "Andi Amran",
                    tokoh_position: "Menteri Pertanian RI",
                    role_category_label: "Eksekutif & Birokrat",
                    survey_status: "open",
                    period_label: "Desember 2026",
                    period_start: "2026-12-01",
                    period_end: "2026-12-31",
                    ai_status: "editor_checked",
                    ai_confidence: 0.85,
                    ai_scores: { popularity: 8.1 },
                    ai_citations: [],
                    member_track: { average: 7.0, count: 1, calibrated: false, scores: { popularity: 7 } },
                },
                parameters: [
                    { key: "popularity", label: "Popularitas" },
                    { key: "public_likability", label: "Kesukaan Publik" },
                    { key: "public_trust", label: "Kepercayaan Publik" },
                    { key: "electability", label: "Keterpilihan" },
                    { key: "honesty", label: "Kejujuran" },
                    { key: "character", label: "Karakter / Sifat" },
                    { key: "leadership", label: "Kepemimpinan" },
                ],
            },
        });

        app = createApp({ render: () => h(CmsSurveyForm, { id: 10 }) });
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 40));
        await nextTick();

        expect(root.querySelector('[data-testid="form-readonly-sosok-card"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="copy-ai-json-template-btn"]')?.textContent).toContain("Copy Template AI (JSON)");
        expect(root.querySelector('[data-testid="ai-moderation-status-select"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="ai-json-input"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="period-preset-select"]')).toBeFalsy();
        expect(root.querySelector('[data-testid="period-label-input"]')).toBeFalsy();
        expect(root.querySelector('[data-testid="date-range-trigger"]')).toBeTruthy();
        expect(root.textContent).not.toContain("Label Periode");
        expect(root.textContent).not.toContain("Preset Periode");
        expect(root.textContent).not.toContain("Tanggal Selesai Periode");
        expect(root.querySelector('[data-testid="ai-moderation-status-badge"]')?.textContent.trim()).toBe("Editor Checked");
        expect(root.textContent).not.toContain("(editor_checked)");
        expect(root.textContent).not.toContain("Threshold Aktif");
        expect(root.textContent).not.toContain("Download Template AI");
        expect(root.textContent).not.toContain("Riwayat Tren Lintas Periode");
        expect(root.textContent).not.toContain("Ringkasan Skor Member Login");

        // Uji validasi JSON: insufficient_evidence dengan ai_score numeric wajib menampilkan error jelas
        const textarea = root.querySelector('[data-testid="ai-json-input"]');
        textarea.value = JSON.stringify({
            ai_score_summary: { moderation_status: "published", confidence_indicator: 0.9 },
            parameters: [
                { parameter_key: "popularity", label: "Popularitas", ai_score: 75, evidence_status: "insufficient_evidence" },
            ],
        });
        textarea.dispatchEvent(new Event("input"));
        await nextTick();

        expect(root.querySelector('[data-testid="ai-moderation-status-badge"]')?.textContent.trim()).toBe("Published");
        expect(root.textContent).not.toContain("(published)");
        const errBox = root.querySelector('[data-testid="ai-json-validation-error"]');
        expect(errBox).toBeTruthy();
        expect(errBox.textContent).toContain("insufficient_evidence");
        expect(errBox.textContent).toContain("wajib null");
    });

    it("SurveiView Sosok: empty state bersih tanpa 14 badge berulang, helper suara pertama, slider tanpa default 70/100, grid 7 seimbang, & picker dengan search/kategori", async () => {
        const isfSession = await import("@/Composables/useIsfSession");
        const isfInteractions = await import("@/Composables/useMemberInteractions");

        vi.spyOn(isfPublicService, "getSurvei").mockResolvedValue({
            ...mockSurveiDashboardData,
            rubrik: {
                ...mockSurveiDashboardData.rubrik,
                categories: [{ slug: "sosok", name: "Sosok", type: "sosok" }],
            },
        });
        vi.spyOn(isfPublicService, "getSurveiTokoh").mockResolvedValue({
            config: { paywall_enabled: false, paywall_locked: false, has_member_access: true },
            categories: [
                { value: "eksekutif-birokrat", label: "Eksekutif & Birokrat" },
                { value: "akademisi-pakar", label: "Akademisi & Pakar" },
            ],
            parameters: [
                { key: "popularity", label: "Popularitas", question_template: "Seberapa dikenal [Nama Tokoh] oleh publik?", definition: "Def 1" },
                { key: "public_likability", label: "Kesukaan Publik", question_template: "Seberapa besar rasa suka/simpati Anda kepada [Nama Tokoh]?", definition: "Def 2" },
                { key: "public_trust", label: "Kepercayaan Publik", question_template: "Seberapa yakin Anda pada konsistensi dan integritas [Nama Tokoh]?", definition: "Def 3" },
                { key: "electability", label: "Keterpilihan", question_template: "Seberapa kuat dukungan keterwakilan [Nama Tokoh] di mata Anda?", definition: "Def 4" },
                { key: "honesty", label: "Kejujuran", question_template: "Seberapa jujur dan transparan [Nama Tokoh] menurut Anda?", definition: "Def 5" },
                { key: "character", label: "Karakter / Sifat", question_template: "Bagaimana etika, pembawaan, dan kedekatan [Nama Tokoh]?", definition: "Def 6" },
                { key: "leadership", label: "Kepemimpinan", question_template: "Seberapa kuat kapasitas keputusan dan arah visi [Nama Tokoh]?", definition: "Def 7" },
            ],
            candidates: [
                {
                    id: 1,
                    slug: "budi-santoso",
                    name: "Budi Santoso",
                    role_label: "Eksekutif",
                    role_category: "eksekutif-birokrat",
                    role_categories: ["eksekutif-birokrat"],
                    role_category_label: "Eksekutif & Birokrat",
                    bio: "Pejabat eksekutif.",
                    survey_status: "open",
                    period_label: "Q4 2026 (Okt–Des)",
                    min_respondents_threshold: 0,
                    below_threshold: false,
                    tokoh_url: "/sosok/budi-santoso",
                    policy_matrix_url: "/sosok/budi-santoso/analisis",
                    member_track: {
                        average: null,
                        count: 0,
                        calibrated: false,
                        scores: { popularity: null, public_likability: null, public_trust: null, electability: null, honesty: null, character: null, leadership: null },
                    },
                    ai_track: {
                        average: null,
                        status: "auto_draft",
                        scores: { popularity: null, public_likability: null, public_trust: null, electability: null, honesty: null, character: null, leadership: null },
                        citations: [],
                    },
                    history: [],
                    user_has_voted: false,
                },
                {
                    id: 2,
                    slug: "ani-wijaya",
                    name: "Ani Wijaya",
                    role_label: "Ekonom",
                    role_category: "akademisi-pakar",
                    role_categories: ["akademisi-pakar"],
                    role_category_label: "Akademisi & Pakar",
                    survey_status: "open",
                    period_label: "Q4 2026 (Okt–Des)",
                    min_respondents_threshold: 0,
                    below_threshold: false,
                    tokoh_url: "/sosok/ani-wijaya",
                    policy_matrix_url: "/sosok/ani-wijaya/analisis",
                    member_track: { average: null, count: 0, calibrated: false, scores: {} },
                    ai_track: { average: null, status: "auto_draft", scores: {}, citations: [] },
                    history: [],
                    user_has_voted: false,
                },
            ],
            methodology: { excluded_sources: "Dikecualikan." },
        });

        // Login member agar form Ikut Isi Survei aktif
        vi.spyOn(isfSession, "useIsfSession").mockReturnValue({
            isLoggedIn: { value: true },
            ensureLoaded: () => Promise.resolve(),
        });
        vi.spyOn(isfInteractions, "useMemberInteractions").mockReturnValue({
            canFillSurvey: { value: true },
            isOnlyUser: { value: false },
            roles: { value: ["member"] },
            ensureLoaded: () => Promise.resolve(),
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: appRouter.options.routes,
        });
        await router.push("/survei?kategori=sosok");
        await router.isReady();

        app = createApp({ render: () => h(SurveiView) });
        app.use(router);
        app.mount(root);

        await nextTick();
        await new Promise((r) => setTimeout(r, 60));
        await nextTick();

        // 1. Empty state bersih saat seluruh 7 parameter kosong: tidak ada badge Data Belum Cukup berulang
        const emptyBanners = root.querySelectorAll('[data-testid="tokoh-echart-empty-banner"]');
        expect(emptyBanners.length).toBe(2);
        expect(root.textContent).toContain("Belum ada data suara / bukti AI untuk periode ini");
        expect(root.textContent).not.toContain("Data Belum Cukup");
        expect(root.querySelector('[data-testid="tokoh-member-first-vote-note"]')?.textContent).toContain("Nilai akan muncul langsung begitu suara pertama masuk");

        // 2. Picker Sosok punya search & kategori lembaga
        const trigger = root.querySelector('[data-testid="tokoh-survey-select"]');
        trigger.click();
        await nextTick();
        expect(root.querySelector('[data-testid="tokoh-picker-search"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-picker-category"]')).toBeTruthy();

        const searchInput = root.querySelector('[data-testid="tokoh-picker-search"]');
        searchInput.value = "Ani";
        searchInput.dispatchEvent(new Event("input"));
        await nextTick();
        expect(root.querySelector('[data-testid="tokoh-picker-option-ani-wijaya"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-picker-option-budi-santoso"]')).toBeFalsy();
        trigger.click();
        await nextTick();

        // 3. Form Voting: slider mulai dari belum dipilih (— / 100), bukan 70/100; pertanyaan singkat dengan nama tokoh; kartu ke-7 full-width; submit disabled sampai semua 7 disentuh
        expect(root.textContent).toContain("Seberapa dikenal Budi Santoso oleh publik?");
        expect(root.textContent).not.toContain("70/100");
        expect(root.querySelector('[data-testid="tokoh-param-badge-popularity"]')?.textContent.trim()).toBe("— / 100");
        expect(root.querySelector('[data-testid="tokoh-param-card-leadership"]')?.className).toContain("md:col-span-2");

        const submitBtn = root.querySelector('[data-testid="tokoh-vote-submit-btn"]');
        expect(submitBtn.disabled).toBe(true);

        const keys = ["popularity", "public_likability", "public_trust", "electability", "honesty", "character", "leadership"];
        for (const k of keys) {
            const slider = root.querySelector(`#slider_${k}`);
            slider.value = "8";
            slider.dispatchEvent(new Event("input"));
        }
        await nextTick();
        expect(root.querySelector('[data-testid="tokoh-param-badge-popularity"]')?.textContent.trim()).toBe("80/100");
        expect(submitBtn.disabled).toBe(false);
    });

    it("Tooltip membungkus teks panjang tanpa whitespace-nowrap agar tidak terpotong layar & DateRangePicker defaultEndMonths=3 mengisi 3 bulan ke depan dan bisa diubah", async () => {
        const { Tooltip, DateRangePicker } = await import("@/Components/UI");
        let start = "2026-10-01";
        let end = "2026-12-31";

        app = createApp({
            render() {
                return h("div", [
                    h(Tooltip, { content: "Teks definisi operasional yang cukup panjang agar membungkus rapi dan tidak kepotong tepi layar." }, {
                        default: () => h("span", { "data-testid": "tip-trigger" }, "Info"),
                    }),
                    h(DateRangePicker, {
                        startDate: start,
                        endDate: end,
                        defaultEndMonths: 3,
                        "onUpdate:startDate": (v) => { start = v; },
                        "onUpdate:endDate": (v) => { end = v; },
                    }),
                ]);
            },
        });
        app.mount(root);
        await nextTick();

        const triggerSpan = root.querySelector('[data-testid="tip-trigger"]').parentElement;
        triggerSpan.dispatchEvent(new MouseEvent("mouseenter"));
        await nextTick();
        await nextTick();
        const tipEl = document.body.querySelector('[role="tooltip"]');
        expect(tipEl).toBeTruthy();
        expect(tipEl.className).toContain("whitespace-normal");
        expect(tipEl.className).not.toContain("whitespace-nowrap");

        root.querySelector('[data-testid="date-range-trigger"]').click();
        await nextTick();
        const startCell = document.body.querySelector('[data-date="2026-10-01"]');
        startCell.click();
        await nextTick();
        expect(start).toBe("2026-10-01");
        expect(end).toBe("2026-12-31");

        const customEndCell = document.body.querySelector('[data-date="2026-10-20"]');
        customEndCell.click();
        await nextTick();
        expect(end).toBe("2026-10-20");
    });
});
