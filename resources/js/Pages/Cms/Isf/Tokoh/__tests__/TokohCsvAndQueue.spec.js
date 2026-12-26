import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import { generateTokohSlug } from "@/Utils/slugify";
import TokohIndex from "../Index.vue";
import TokohImportCsvModal from "@/Components/Cms/Tokoh/TokohImportCsvModal.vue";

const tokohListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            {
                id: 101,
                slug: "tokoh-belum-foto",
                name: "Dr. Tokoh Belum Foto, S.H.",
                position: "Analis",
                role_category: "akademisi-pakar",
                role_categories: ["akademisi-pakar"],
                photo_url: null,
                status: "draf",
                catatan_validasi: "Menunggu upload foto 4:5",
            },
            {
                id: 102,
                slug: "tokoh-perlu-review",
                name: "Tokoh Perlu Review",
                position: "Ketua Komisi",
                role_category: "legislatif-politisi",
                role_categories: ["legislatif-politisi"],
                photo_url: "/storage/isf/tokoh/sample.webp",
                status: "draf",
                catatan_validasi: null,
            },
        ],
        current_page: 1,
        last_page: 1,
        total: 2,
        per_page: 20,
        politik_count: 0,
        featured_count: 1,
    })),
);

const exportCsvMock = vi.hoisted(() =>
    vi.fn(async () => ({ data: "slug,nama_lengkap_gelar\n" })),
);

const previewImportCsvMock = vi.hoisted(() =>
    vi.fn(async () => ({
        valid: true,
        fatal_error: null,
        summary: { total: 1, create: 1, update: 0, errors: 0, warnings: 0 },
        rows: [
            {
                row_number: 2,
                action: "create",
                slug: "tokoh-contoh",
                nama_lengkap_gelar: "Dr. Tokoh Contoh, S.H.",
                primary_category: "Hukum & Yudikatif",
                secondary_tag: "Akademisi & Pakar",
                jabatan_formal: "Ketua Komisi",
                status_publikasi: "Draf",
                sosok_pekan_ini: "Tidak",
                tampilkan_widget_politik: "Ya",
                isu_sektor: "Hukum|Politik",
                profil_singkat: "Ringkasan profil singkat tokoh.",
                biografi_singkat: "Biografi lengkap uji preview.",
                catatan_validasi: "Catatan internal uji.",
                errors: [],
                warnings: [],
            },
        ],
    })),
);

const previewImportRowsMock = vi.hoisted(() => vi.fn());
const importRowsMock = vi.hoisted(() => vi.fn(async () => ({ message: "Tersimpan", created: 1, updated: 0 })));
const alertErrorMock = vi.hoisted(() => vi.fn());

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

vi.mock("@/Composables/useAlert", () => ({
    confirmDelete: vi.fn(async () => false),
    alertSuccess: vi.fn(),
    alertError: alertErrorMock,
    confirmAction: vi.fn(async () => false),
}));

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        tokoh: {
            list: tokohListMock,
            exportCsv: exportCsvMock,
            previewImportCsv: previewImportCsvMock,
            previewImportRows: previewImportRowsMock,
            importCsv: vi.fn(),
            importRows: importRowsMock,
        },
        kategoriSosok: {
            list: vi.fn(async () => ({ data: [] })),
        },
    },
}));

describe("CMS Direktori Sosok CSV, Slug Normalization & Photo Queue", () => {
    let root;
    let app;

    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        tokohListMock.mockClear();
        exportCsvMock.mockClear();
        previewImportRowsMock.mockClear();
        importRowsMock.mockClear();
        alertErrorMock.mockClear();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root.remove();
    });

    it("generateTokohSlug membersihkan gelar akademik, kehormatan, dan pangkat militer", () => {
        expect(generateTokohSlug("Dr. Ir. H. Andi Amran Sulaiman, M.P.")).toBe("andi-amran-sulaiman");
        expect(generateTokohSlug("Jenderal Pol. (Purn.) Prof. Drs. H. Muhammad Tito Karnavian, M.A., Ph.D.")).toBe(
            "muhammad-tito-karnavian",
        );
        expect(generateTokohSlug("Prof. dr. Ova Emilia, M.Med.Ed., Sp.OG(K)., Ph.D.")).toBe("ova-emilia");
        expect(generateTokohSlug("Faisal Basri (arsip/legasi)")).toBe("faisal-basri");
    });

    it("Tokoh/Index menampilkan CTA Download Template, Import CSV, tanpa badge antrean foto di kolom status tabel, dan Sosok Pekan Ini (1/2)", async () => {
        app = createApp({ render: () => h(TokohIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 25));
        await nextTick();

        expect(root.querySelector('[data-testid="tokoh-download-template-btn"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="tokoh-export-csv-btn"]')).toBeNull();
        expect(root.querySelector('[data-testid="tokoh-import-csv-btn"]')).toBeTruthy();
        expect(root.querySelector('[data-testid="photo-queue-missing"]')).toBeNull();
        expect(root.querySelector('[data-testid="photo-queue-review"]')).toBeNull();

        expect(root.textContent).toContain("Sosok Pekan Ini (1/2)");
        const tbodyText = root.querySelector("tbody")?.textContent || "";
        const statusCellsText = Array.from(root.querySelectorAll("tbody tr td:nth-child(6)"))
            .map((td) => td.textContent?.trim() || "")
            .join(" | ");
        expect(statusCellsText).not.toContain("Belum Ada Foto");
        expect(statusCellsText).not.toContain("Perlu Review");
        expect(tbodyText).toContain("Menunggu upload foto 4:5");
    });

    it("TokohImportCsvModal lebar sm:max-w-5xl, sticky Aksi, pagination default 100, tanpa banner merah atas, dan ringkasan tunggal bawah tabel", async () => {
        previewImportCsvMock.mockResolvedValueOnce({
            valid: false,
            fatal_error: null,
            summary: { total: 2, create: 1, update: 0, errors: 1, warnings: 0 },
            rows: [
                {
                    row_number: 2,
                    action: "create",
                    slug: "tokoh-contoh",
                    nama_lengkap_gelar: "Dr. Tokoh Contoh, S.H.",
                    primary_category: "Hukum & Yudikatif",
                    secondary_tag: "Akademisi & Pakar",
                    jabatan_formal: "Ketua Komisi",
                    status_publikasi: "Draf",
                    sosok_pekan_ini: "Tidak",
                    tampilkan_widget_politik: "Ya",
                    isu_sektor: "Hukum|Politik",
                    profil_singkat: "Ringkasan profil singkat tokoh.",
                    biografi_singkat: "Biografi lengkap uji preview.",
                    catatan_validasi: "Catatan internal uji.",
                    errors: [],
                    warnings: [],
                },
                {
                    row_number: 3,
                    action: "error",
                    slug: "tokoh-error",
                    nama_lengkap_gelar: "Tokoh Error",
                    primary_category: "Kategori Salah",
                    secondary_tag: "-",
                    jabatan_formal: "Pejabat",
                    status_publikasi: "Draf",
                    sosok_pekan_ini: "Tidak",
                    tampilkan_widget_politik: "Tidak",
                    isu_sektor: "Politik",
                    profil_singkat: "Ringkasan.",
                    biografi_singkat: "",
                    catatan_validasi: "",
                    errors: ["primary_category tidak sesuai."],
                    warnings: [],
                },
            ],
        });

        previewImportRowsMock.mockImplementationOnce(async (rows) => ({
            valid: true,
            fatal_error: null,
            summary: { total: rows.length, create: rows.length, update: 0, errors: 0, warnings: 0 },
            rows: rows.map((r) => ({ ...r, action: "create", errors: [], warnings: [] })),
        }));

        app = createApp({
            render: () => h(TokohImportCsvModal, { open: true }),
        });
        app.mount(root);
        await nextTick();

        const fileInput = document.body.querySelector('input[type="file"]');
        expect(fileInput).toBeTruthy();

        const file = new File(["dummy"], "sosok_master.xlsx", {
            type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        });
        Object.defineProperty(fileInput, "files", { value: [file], configurable: true });
        fileInput.dispatchEvent(new Event("change"));

        await nextTick();
        await new Promise((r) => setTimeout(r, 25));
        await nextTick();

        const dialogContent = document.body.querySelector('[role="dialog"]');
        expect(dialogContent?.className || "").toContain("sm:max-w-5xl");

        const tableEl = document.body.querySelector("table");
        expect(tableEl?.className || "").toContain("cms-table-sticky-actions");

        const modalText = document.body.textContent || "";
        expect(modalText).toContain("Preview");
        expect(modalText).toContain("Valid");
        expect(modalText).toContain("Message");
        expect(modalText).toContain("Aksi");
        expect(modalText).toContain("Show");
        expect(modalText).toContain("100");
        expect(modalText).toContain("Menampilkan 1 - 2 dari 2 data");

        // Banner merah di atas tabel sudah dihapus; diganti 1 div ringkas di bawah tabel
        expect(document.body.querySelector('[data-testid="import-error-alert"]')).toBeNull();
        const summaryText = (document.body.querySelector('[data-testid="import-preview-summary"]')?.textContent || "").replace(/\s+/g, " ").trim();
        expect(summaryText).toContain("2 data · 1 valid - 1 error");

        // Sticky thead solid opaque (bukan bg-muted/70 yang tembus pandang)
        const thead = document.body.querySelector("thead");
        expect(thead?.className || "").toContain("bg-muted");
        expect(thead?.className || "").not.toContain("bg-muted/70");

        // Klik tombol Edit pada baris kedua untuk membuka sub-popup edit langsung
        const editBtns = document.body.querySelectorAll('button[aria-label="Edit"]');
        expect(editBtns.length).toBe(2);
        editBtns[1].click();
        await nextTick();

        const saveEditBtn = document.body.querySelector('[data-testid="save-edit-preview-row-btn"]');
        expect(saveEditBtn).toBeTruthy();
        saveEditBtn.click();
        await nextTick();
        await new Promise((r) => setTimeout(r, 25));
        await nextTick();

        expect(previewImportRowsMock).toHaveBeenCalledTimes(1);
        expect(document.body.querySelector('[data-testid="import-error-count"]')).toBeNull();
    });
});
