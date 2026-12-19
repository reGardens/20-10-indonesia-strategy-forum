import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import {
    getSyncedRubrikTitle,
    getSyncedSubkategoriName,
} from "@/Utils/isfNavigationTitle";
import Table from "@/Components/UI/Table.vue";
import TagMultiSelect from "@/Components/Cms/TagMultiSelect.vue";
import QuickAddSosokModal from "@/Components/Cms/QuickAddSosokModal.vue";
import TokohMultiSelect from "@/Components/Cms/TokohMultiSelect.vue";
import CmsActionButton from "@/Components/Cms/CmsActionButton.vue";
import {
    extractDynamicRubrikEntries,
    buildDynamicRubrikRoutes,
} from "@/router/dynamicRubrikRoutes";
import HotNewsForm from "../HotNews/Form.vue";
import LetterDetail from "../Letter/Detail.vue";

const manyTags = Array.from({ length: 12 }, (_, idx) => ({
    id: idx + 1,
    name: `Tag-${idx + 1}`,
    slug: `tag-${idx + 1}`,
}));

const artikelListMock = vi.hoisted(() =>
    vi.fn(async ({ page = 1 } = {}) => ({
        data:
            page === 1
                ? [
                      {
                          id: 101,
                          title: "Reformasi Pajak Daerah 2026",
                          category: "kebijakan",
                          category_label: "Kebijakan Publik",
                          slug: "reformasi-pajak-daerah-2026",
                          published_at: "2026-12-19",
                          tags: Array.from({ length: 12 }, (_, idx) => ({
                              id: idx + 1,
                              name: `Tag-${idx + 1}`,
                              slug: `tag-${idx + 1}`,
                          })),
                      },
                      {
                          id: 102,
                          title: "Artikel Terpasang Sebelumnya",
                          category: "politik",
                          category_label: "Politik",
                          slug: "artikel-sudah-di-hot-news",
                          published_at: "2026-12-18",
                          tags: [],
                      },
                  ]
                : [
                      {
                          id: 103,
                          title: "Artikel Halaman Kedua",
                          category: "hukum",
                          category_label: "Hukum",
                          slug: "artikel-halaman-kedua",
                          published_at: "2026-12-17",
                          tags: [],
                      },
                  ],
        meta: { current_page: page, last_page: 2, total: 3 },
    })),
);

const hotNewsListMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            {
                id: 500,
                article_id: 102,
                to: "/artikel/politik/artikel-sudah-di-hot-news",
            },
        ],
    })),
);

const tagOptionsMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            { id: 1, name: "Fiskal", slug: "fiskal" },
            { id: 2, name: "Energi", slug: "energi" },
        ],
    })),
);

const hotNewsCreateMock = vi.hoisted(() =>
    vi.fn(async (payload) => payload),
);

const letterGetMock = vi.hoisted(() =>
    vi.fn(async () => ({
        id: 55,
        title: "Surat Pembaca Uji Kontras",
        slug: "surat-pembaca-uji-kontras",
        sender_name: "Ahmad Member",
        category: "opini",
        body: "<p>Isi naskah lengkap artikel member yang harus terlihat.</p>",
        moderation_status: "menunggu",
        reading_minutes: 4,
    })),
);

vi.mock("@inertiajs/vue3", () => ({
    Head: { render: () => null },
    Link: {
        props: ["href"],
        setup(props, { slots }) {
            return () => h("a", { href: props.href }, slots.default?.());
        },
    },
    router: { visit: vi.fn() },
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    roles: ["super-admin"],
                    allowed_features: [],
                },
            },
        },
    }),
}));

vi.mock("@/Layouts/CmsLayout.vue", () => ({
    default: {
        setup(_, { slots }) {
            return () => h("div", slots.default?.());
        },
    },
}));

vi.mock("@/Composables/useAlert", () => ({
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
    confirmAction: vi.fn(async () => true),
}));

vi.mock("@/api/services/isfCmsService", () => ({
    cmsResources: {
        hotNews: {
            list: hotNewsListMock,
            getArticleOptions: vi.fn(),
            create: hotNewsCreateMock,
            update: vi.fn(),
            get: vi.fn(),
        },
        suratPembaca: {
            get: letterGetMock,
            approve: vi.fn(),
            reject: vi.fn(),
        },
        artikel: {
            list: artikelListMock,
            get: vi.fn(),
            tagOptions: tagOptionsMock,
            tokohOptions: vi.fn(async () => ({
                data: [
                    { id: 1, name: "Tokoh Artikel", slug: "tokoh-artikel", is_quick_created: true },
                    { id: 2, name: "Tokoh Master", slug: "tokoh-master", is_quick_created: false },
                ],
                total: 2,
                last_page: 1,
            })),
        },
        tokoh: {
            kategoriOptions: vi.fn(async () => ({ data: [] })),
            create: vi.fn(async () => ({ data: { id: 1, name: "Dr. Baru" } })),
        },
    },
    errorMessage: (e) => e?.message || "Error",
}));

function flush() {
    return new Promise((resolve) => setTimeout(resolve, 20));
}

describe("Checkpoint 19/12/2026 UI fixes", () => {
    let container;

    beforeEach(() => {
        container = document.createElement("div");
        document.body.appendChild(container);
    });

    afterEach(() => {
        container.remove();
        delete window.__ISF_NAVIGATION__;
    });

    it("resolves header & breadcrumb synchronously from __ISF_NAVIGATION__ without hardcoded stale fallback", () => {
        window.__ISF_NAVIGATION__ = [
            {
                label: "Hukum & Peradilan",
                to: "/hukum",
                children: [
                    {
                        label: "Regulasi Bisnis Terbaru",
                        to: "/hukum/perundang-undangan",
                    },
                ],
            },
        ];

        expect(getSyncedRubrikTitle(["/hukum"])).toBe("Hukum & Peradilan");
        expect(
            getSyncedSubkategoriName(["/hukum"], "perundang-undangan"),
        ).toBe("Regulasi Bisnis Terbaru");
    });

    it("applies sticky action column class by default on CMS Table", () => {
        const app = createApp({
            render: () =>
                h(
                    Table,
                    { pagination: false },
                    { default: () => h("thead", [h("tr", [h("th", "Aksi")])]) },
                ),
        });
        app.mount(container);

        expect(container.querySelector(".cms-table-sticky-actions")).not.toBeNull();
        app.unmount();
    });

    it("renders HotNews Form without Preview Terpilih or Tutup Daftar, disables existing items, and loads more on scroll", async () => {
        const app = createApp({
            render: () => h(HotNewsForm),
        });
        app.mount(container);
        await nextTick();
        await flush();

        expect(container.textContent).toContain("Reformasi Pajak Daerah 2026");
        expect(container.textContent).toContain("Tanggal Publish:");
        expect(container.textContent).toContain("#Tag-1");
        expect(container.textContent).toContain("+2 more");
        expect(container.textContent).not.toContain("#Tag-11");
        expect(container.textContent).not.toContain("Sudah di Hot News");
        expect(container.textContent).not.toContain("Preview Terpilih");
        expect(container.textContent).not.toContain("Tutup Daftar");

        const checkboxes = container.querySelectorAll('input[type="checkbox"]');
        expect(checkboxes.length).toBe(2);
        expect(checkboxes[0].disabled).toBe(false);
        expect(checkboxes[1].checked).toBe(true);
        expect(checkboxes[1].disabled).toBe(true);

        checkboxes[0].checked = true;
        checkboxes[0].dispatchEvent(new Event("change"));
        await nextTick();
        expect(container.textContent).toContain("1 Dipilih");

        const scrollBox = container.querySelector(".overflow-y-auto");
        Object.defineProperty(scrollBox, "clientHeight", { value: 300, configurable: true });
        Object.defineProperty(scrollBox, "scrollHeight", { value: 400, configurable: true });
        Object.defineProperty(scrollBox, "scrollTop", { value: 80, configurable: true });
        scrollBox.dispatchEvent(new Event("scroll"));
        await nextTick();
        await flush();

        expect(container.textContent).toContain("Artikel Halaman Kedua");
        app.unmount();
    });

    it("supports YouTube-style TagMultiSelect via Tab and renders icon-only CmsActionButton with aria-label", async () => {
        let modelIds = [];
        let newTags = [];
        const app = createApp({
            render: () =>
                h("div", [
                    h(TagMultiSelect, {
                        modelValue: [1],
                        initialTags: [{ id: 1, name: "Fiskal", slug: "fiskal" }],
                        newTags,
                        "onUpdate:modelValue": (v) => {
                            modelIds = v;
                        },
                        "onUpdate:newTags": (v) => {
                            newTags = v;
                        },
                    }),
                    h(CmsActionButton, { icon: "Edit", label: "Edit" }),
                ]),
        });
        app.mount(container);
        await nextTick();
        await flush();

        const input = container.querySelector("input");
        expect(container.textContent).toContain("6/500 karakter");
        input.focus();
        input.value = "Transisi Energi";
        input.dispatchEvent(new Event("input"));
        await nextTick();
        expect(container.textContent).toContain("21/500 karakter");
        expect(container.textContent).toContain("Suggestion");
        input.dispatchEvent(
            new KeyboardEvent("keydown", { key: "Tab", bubbles: true }),
        );
        await nextTick();

        expect(newTags).toContain("Transisi Energi");
        expect(container.textContent).not.toContain("10 Tags Terbanyak Dipakai");
        const actionBtn = container.querySelector('button[aria-label="Edit"]');
        expect(actionBtn).not.toBeNull();
        expect(actionBtn.textContent.trim()).toBe("");
        app.unmount();
    });

    it("renders QuickAddSosokModal without Jabatan, shows Edit/Delete only on list rows for quick-created Tokoh, and preserves rubrikKey", async () => {
        const app = createApp({
            render: () =>
                h("div", [
                    h(QuickAddSosokModal, { open: true }),
                    h(TokohMultiSelect, { modelValue: [1] }),
                ]),
        });
        app.mount(container);
        await nextTick();
        await flush();

        expect(document.body.textContent).toContain("Nama Lengkap & Gelar");
        expect(document.body.textContent).toContain("modul Direktori Sosok");
        expect(document.body.querySelector(".bg-amber-500\\/10")).not.toBeNull();
        expect(document.body.textContent).not.toContain(
            "Jabatan / Posisi Saat Ini",
        );

        // Edit & Delete appear ONLY once (on the dropdown list row, NOT duplicated on the selected chip)
        expect(container.querySelectorAll('button[aria-label="Edit Tokoh Artikel"]').length).toBe(1);
        expect(container.querySelectorAll('button[aria-label="Hapus permanen Tokoh Artikel"]').length).toBe(1);
        expect(container.querySelector('button[aria-label="Edit Tokoh Master"]')).toBeNull();
        expect(container.querySelector('button[aria-label="Hapus permanen Tokoh Master"]')).toBeNull();

        const entries = extractDynamicRubrikEntries([
            { group: "rubrik", to: "/politik-test", rubrikKey: "politik" },
        ]);
        expect(entries).toEqual([{ slug: "politik-test", rubrikKey: "politik" }]);
        const routes = buildDynamicRubrikRoutes("politik-test", "politik");
        expect(routes[0].children[0].meta.rubrikKey).toBe("politik");
        app.unmount();
    });

    it("renders Letter Detail body in cms-content container without Estimasi Baca", async () => {
        const app = createApp({
            render: () => h(LetterDetail, { id: 55 }),
        });
        app.mount(container);
        await nextTick();
        await flush();

        const bodyEl = container.querySelector(".cms-content-body");
        expect(bodyEl).not.toBeNull();
        expect(bodyEl.textContent).toContain(
            "Isi naskah lengkap artikel member yang harus terlihat.",
        );
        expect(container.textContent).not.toContain("Estimasi Baca");
        app.unmount();
    });
});
