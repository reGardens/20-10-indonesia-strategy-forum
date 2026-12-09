import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import ArtikelIndex from "../Index.vue";
import LetterIndex from "../../Letter/Index.vue";
import { allCategories, getSubcategoriesFor } from "../../options";

const artikelListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [],
        current_page: 1,
        last_page: 1,
        total: 0,
        per_page: 20,
        live_id: null,
        running_text_count: 0,
        top_rank_count: 0,
    })),
);

const letterListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [],
    })),
);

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
        props: { auth: { user: { name: "Admin", roles: ["admin"], permissions: ["*"] } } },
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
    alertError: vi.fn(),
}));

vi.mock("@/api/http", () => ({
    default: {
        get: vi.fn(async () => ({ data: { data: [] } })),
    },
}));

vi.mock("@/api/services/isfCmsService", () => ({
    errorMessage: (e, fallback = "Gagal") => e?.message || fallback,
    cmsResources: {
        artikel: { list: artikelListMock },
        suratPembaca: { list: letterListMock },
    },
}));

describe("CMS Artikel & Artikel by Member Filters + Subkategori Options", () => {
    let root;
    let app;

    beforeEach(() => {
        root = document.createElement("div");
        document.body.appendChild(root);
        artikelListMock.mockClear();
        letterListMock.mockClear();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        root.remove();
        allCategories.value = [
            { value: "politik", label: "Politik" },
            { value: "kebijakan", label: "Kebijakan Publik" },
            { value: "hukum", label: "Hukum" },
            { value: "opini", label: "Opini Publik" },
        ];
    });

    it("getSubcategoriesFor('opini') tetap menyertakan Pendidikan & 6 topik walau DB masih berisi slug lama", () => {
        allCategories.value = [
            { id: 4, parent_id: null, value: "opini", label: "Opini Publik" },
            { id: 40, parent_id: 4, value: "op-ed", label: "Op-Ed & Pakar" },
            { id: 41, parent_id: 4, value: "editorial", label: "Editorial ISF" },
            { id: 42, parent_id: 4, value: "surat-pembaca", label: "Surat Pembaca" },
        ];

        const subs = getSubcategoriesFor("opini");
        const slugs = subs.map((s) => s.value);

        expect(slugs).toEqual([
            "politik",
            "hukum",
            "korupsi",
            "ekonomi",
            "pemilu",
            "pendidikan",
        ]);
    });

    it("getSubcategoriesFor('politik') selaras dengan 6 CTA landing page Politik walau DB masih berisi slug lama", () => {
        allCategories.value = [
            { id: 1, parent_id: null, value: "politik", label: "Politik" },
            { id: 10, parent_id: 1, value: "pemilu", label: "Pemilu & Pilkada" },
            { id: 11, parent_id: 1, value: "parlemen", label: "DPR/DPD/MPR" },
            { id: 12, parent_id: 1, value: "pemerintahan", label: "Eksekutif" },
            { id: 13, parent_id: 1, value: "partai", label: "Dinamika Partai" },
        ];

        const subs = getSubcategoriesFor("politik");
        expect(subs.map((s) => s.value)).toEqual([
            "sorotan",
            "eksekutif",
            "legislatif",
            "dinamika-partai",
            "pemilu-pilkada",
            "kegiatan-istana",
        ]);
    });

    it("CMS Artikel menampilkan Filter Sub-Kategori dengan lebar filter yang lebih lega", async () => {
        app = createApp({ render: () => h(ArtikelIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const catTrigger = root.querySelector("#filter-kategori");
        const subTrigger = root.querySelector("#filter-subkategori");
        const statusTrigger = root.querySelector("#filter-status-artikel");

        expect(catTrigger).toBeTruthy();
        expect(subTrigger).toBeTruthy();
        expect(statusTrigger).toBeTruthy();
        expect(subTrigger.textContent).toContain("Semua Sub-Kategori");
        expect(catTrigger.parentElement?.className).toContain("sm:w-44");
        expect(subTrigger.parentElement?.className).toContain("sm:w-48");
    });

    it("CMS Artikel by Member menampilkan Filter Sub-Kategori dengan lebar filter yang lebih lega", async () => {
        app = createApp({ render: () => h(LetterIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        await nextTick();

        const catTrigger = root.querySelector("#filter-kategori-letter");
        const subTrigger = root.querySelector("#filter-subkategori-letter");
        const statusTrigger = root.querySelector("#filter-status-letter");

        expect(catTrigger).toBeTruthy();
        expect(subTrigger).toBeTruthy();
        expect(statusTrigger).toBeTruthy();
        expect(subTrigger.textContent).toContain("Semua Sub-Kategori");
        expect(catTrigger.parentElement?.className).toContain("sm:w-44");
        expect(subTrigger.parentElement?.className).toContain("sm:w-48");
    });
});
