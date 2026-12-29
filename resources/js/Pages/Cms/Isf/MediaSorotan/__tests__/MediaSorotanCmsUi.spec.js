import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import MediaSorotanIndex from "../Index.vue";
import MediaSorotanForm from "../Form.vue";

const listMock = vi.hoisted(() =>
    vi.fn(async () => ({
        data: [
            {
                id: 1,
                title: "Liputan Populer Lama",
                category: "YouTube",
                imageUrl: "https://example.test/yt.jpg",
                publishedAt: "2026-12-10 09:15",
                published_at: "2026-12-10 09:15",
                status: "terbit",
                is_popular: true,
                popular_order: 1,
                show_in_latest: false,
            },
            {
                id: 2,
                title: "Liputan TikTok Terbaru",
                category: "TikTok",
                imageUrl: "https://example.test/tt.jpg",
                publishedAt: "2026-12-25",
                published_at: "2026-12-25",
                created_at: "2026-12-25T14:30:00+07:00",
                status: "terbit",
                is_popular: false,
                show_in_latest: false,
            },
            {
                id: 3,
                title: "Liputan Instagram Tengah",
                category: "Instagram",
                imageUrl: "https://example.test/ig.jpg",
                publishedAt: "2026-12-18 08:05",
                published_at: "2026-12-18 08:05",
                status: "terbit",
                is_popular: false,
                show_in_latest: false,
            },
        ],
    })),
);

const getMock = vi.hoisted(() =>
    vi.fn(async () => ({
        id: 2,
        title: "Liputan TikTok Terbaru",
        category: "TikTok",
        publishedAt: "2026-12-25 14:30",
        created_at: "2026-12-25T14:30:00+07:00",
        status: "terbit",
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
        props: {
            auth: {
                user: {
                    name: "Super Admin",
                    roles: ["super-admin"],
                    permissions: ["*"],
                    features: ["pengaturan_halaman"],
                },
            },
        },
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

vi.mock("@/api/services/isfCmsService", () => ({
    cmsResources: {
        mediaSorotan: {
            list: (...args) => listMock(...args),
            get: (...args) => getMock(...args),
            show: (...args) => getMock(...args),
            create: vi.fn(),
            update: vi.fn(),
            remove: vi.fn(),
            togglePopular: vi.fn(),
        },
    },
    errorMessage: (_err, fallback) => fallback || "Error",
}));

let app;
let root;

async function mountComponent(Component, props = {}) {
    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(Component, props),
    });
    app.mount(root);
    for (let i = 0; i < 4; i++) {
        await nextTick();
        await new Promise((r) => setTimeout(r, 10));
    }
    return root;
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

describe("CMS Media Sorotan Index & Form", () => {
    it("menampilkan Tab Popular terpilih di paling atas, Tanggal Publish center + jam WIB, filter platform, dan tombol urutkan", async () => {
        await mountComponent(MediaSorotanIndex);

        const ths = Array.from(root.querySelectorAll("thead th"));
        const headersText = ths.map((th) => th.textContent.trim());
        expect(headersText.some((t) => t.includes("Tab Latest"))).toBe(false);
        expect(headersText.some((t) => t.includes("Tab Popular"))).toBe(true);

        const tanggalTh = ths.find((th) => th.textContent.includes("Tanggal Publish"));
        expect(tanggalTh).toBeDefined();
        expect(tanggalTh.className).toContain("text-center");

        // Filter platform tersedia
        const platformFilterEl = root.querySelector("#filter-platform-media");
        expect(platformFilterEl).not.toBeNull();

        // Item Tab Popular muncul paling atas (meski tanggal lebih lama), sisanya urut tanggal desc
        const rowsBefore = Array.from(root.querySelectorAll("tbody tr")).map((tr) =>
            tr.textContent,
        );
        expect(rowsBefore[0]).toContain("Liputan Populer Lama");
        expect(rowsBefore[0]).toContain("10 Des 2026");
        expect(rowsBefore[0]).toContain("09:15 WIB");
        expect(rowsBefore[1]).toContain("Liputan TikTok Terbaru");
        expect(rowsBefore[1]).toContain("25 Des 2026");
        expect(rowsBefore[1]).toContain("14:30 WIB");
        expect(rowsBefore[2]).toContain("Liputan Instagram Tengah");

        // Value Tanggal Publish ter-center
        const firstDateCell = root.querySelectorAll("tbody tr")[0].querySelectorAll("td")[4];
        expect(firstDateCell.className).toContain("text-center");

        // Thumbnail TikTok & Instagram di tabel juga object-contain
        const tiktokThumb = root.querySelectorAll("tbody tr")[1].querySelector("img");
        expect(tiktokThumb.className).toContain("object-contain");

        // Sort tanggal membalik urutan non-popular sementara Popular tetap di paling atas
        const sortBtn = root.querySelector('[data-testid="sort-published-at-btn"]');
        expect(sortBtn).not.toBeNull();
        sortBtn.click();
        await nextTick();

        const rowsAfter = Array.from(root.querySelectorAll("tbody tr")).map((tr) =>
            tr.textContent,
        );
        expect(rowsAfter[0]).toContain("Liputan Populer Lama");
        expect(rowsAfter[1]).toContain("Liputan Instagram Tengah");
        expect(rowsAfter[2]).toContain("Liputan TikTok Terbaru");
    });

    it("menghapus field Urutan Tampil (Order) dan mendukung input jam pada Form Media Sorotan", async () => {
        await mountComponent(MediaSorotanForm, { id: 2 });

        expect(root.querySelector("#order")).toBeNull();
        expect(root.textContent).not.toContain("Urutan Tampil");
        const timeInput = root.querySelector("#publishedTime");
        expect(timeInput).not.toBeNull();
        expect(timeInput.value).toBe("14:30");
    });
});
