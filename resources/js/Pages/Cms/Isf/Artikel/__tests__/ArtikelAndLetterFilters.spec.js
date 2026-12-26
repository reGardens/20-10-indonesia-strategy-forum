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

const letterToggleHideMock = vi.hoisted(() =>
    vi.fn(async () => ({
        success: true,
        data: { is_hidden: true },
    })),
);

const mockUserRoles = vi.hoisted(() => ["admin"]);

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
        props: { auth: { user: { name: "Admin", roles: mockUserRoles, permissions: ["*"] } } },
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
        suratPembaca: { list: letterListMock, toggleHide: letterToggleHideMock },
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
        expect(root.textContent).not.toContain("Hide");
    });

    it("CMS Artikel by Member menampilkan kolom toggle Hide hanya untuk role super-admin dan hanya pada artikel berstatus Disetujui", async () => {
        mockUserRoles.splice(0, mockUserRoles.length, "super-admin");
        letterListMock.mockResolvedValueOnce({
            data: [
                {
                    id: 77,
                    title: "Artikel Member Uji Hide",
                    sender_name: "Member",
                    category: "opini",
                    moderation_status: "disetujui",
                    status: "terbit",
                    is_hidden: false,
                },
                {
                    id: 78,
                    title: "Artikel Member Pending",
                    sender_name: "Member",
                    category: "opini",
                    moderation_status: "pending",
                    status: "draft",
                    is_hidden: false,
                },
            ],
        });

        app = createApp({ render: () => h(LetterIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));
        await nextTick();

        const toggleApproved = root.querySelector('[data-testid="letter-toggle-hide-77"]');
        const togglePending = root.querySelector('[data-testid="letter-toggle-hide-78"]');
        expect(root.textContent).toContain("Hide");
        expect(toggleApproved).toBeTruthy();
        expect(toggleApproved.getAttribute("aria-checked")).toBe("true");
        expect(toggleApproved.className).toContain("bg-emerald-500");
        expect(toggleApproved.querySelector("span")?.className).toContain("translate-x-4");
        expect(togglePending).toBeNull();

        toggleApproved.click();
        await nextTick();
        await new Promise((r) => setTimeout(r, 15));
        expect(letterToggleHideMock).toHaveBeenCalledWith(77);

        mockUserRoles.splice(0, mockUserRoles.length, "admin");
    });

    it("CMS Artikel menyembunyikan CTA Top News, Running Text, dan Top Artikel untuk status hide, draf/draft, dan ditolak", async () => {
        artikelListMock.mockResolvedValueOnce({
            data: [
                { id: 1, title: "Artikel Terbit", category: "politik", status: "terbit", is_hidden: false },
                { id: 2, title: "Artikel Hide", category: "politik", status: "terbit", is_hidden: true },
                { id: 3, title: "Artikel Draf", category: "politik", status: "draf", is_hidden: false },
                { id: 4, title: "Artikel Draft", category: "politik", status: "draft", is_hidden: false },
                { id: 5, title: "Artikel Ditolak", category: "politik", status: "ditolak", is_hidden: false },
            ],
            current_page: 1,
            last_page: 1,
            total: 5,
            per_page: 20,
            live_id: null,
            top_news_count: 0,
            running_text_count: 0,
            top_rank_count: 0,
        });

        app = createApp({ render: () => h(ArtikelIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 20));
        await nextTick();

        const rows = Array.from(root.querySelectorAll("tbody tr"));
        expect(rows.length).toBe(5);

        // Hanya baris pertama (terbit & tidak hide) yang memiliki 3 CTA placement
        expect(rows[0].textContent).toContain("Pilih Top News");
        expect(rows[0].textContent).toContain("Pilih Running Text");
        expect(rows[0].textContent).toContain("Pilih Top Artikel");

        // Baris hide, draf, draft, dan ditolak tidak menampilkan CTA placement apa pun
        for (const idx of [1, 2, 3, 4]) {
            expect(rows[idx].textContent).not.toContain("Pilih Top News");
            expect(rows[idx].textContent).not.toContain("Pilih Running Text");
            expect(rows[idx].textContent).not.toContain("Pilih Top Artikel");
        }
    });
});
