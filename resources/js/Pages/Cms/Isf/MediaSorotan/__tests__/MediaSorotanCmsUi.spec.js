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

const postMock = vi.hoisted(() =>
    vi.fn(async (_url, body) => {
        if (body?.preview) {
            return {
                data: {
                    success: true,
                    preview: true,
                    preview_url: "data:image/jpeg;base64,PREVIEWDATA",
                    title: "TikTok Demo Preview",
                },
            };
        }
        return {
            data: {
                success: true,
                url: "/storage/uploads/2026/12/tt-saved.webp",
                filename: "tt-saved.webp",
            },
        };
    }),
);

vi.mock("@/api/http", () => ({
    default: {
        post: (...args) => postMock(...args),
    },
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
    it("menghapus Tab Popular, mengurutkan berdasarkan Tanggal Publish center + jam WIB, filter platform, dan tombol urutkan", async () => {
        await mountComponent(MediaSorotanIndex);

        const ths = Array.from(root.querySelectorAll("thead th"));
        const headersText = ths.map((th) => th.textContent.trim());
        expect(headersText.some((t) => t.includes("Tab Latest"))).toBe(false);
        expect(headersText.some((t) => t.includes("Tab Popular"))).toBe(false);

        const tanggalTh = ths.find((th) => th.textContent.includes("Tanggal Publish"));
        expect(tanggalTh).toBeDefined();
        expect(tanggalTh.className).toContain("text-center");

        // Filter platform tersedia
        const platformFilterEl = root.querySelector("#filter-platform-media");
        expect(platformFilterEl).not.toBeNull();

        // Seluruh item terurut langsung berdasarkan Tanggal Publish terbaru (tanpa pin Tab Popular)
        const rowsBefore = Array.from(root.querySelectorAll("tbody tr")).map((tr) =>
            tr.textContent,
        );
        expect(rowsBefore[0]).toContain("Liputan TikTok Terbaru");
        expect(rowsBefore[0]).toContain("25 Des 2026");
        expect(rowsBefore[0]).toContain("14:30 WIB");
        expect(rowsBefore[1]).toContain("Liputan Instagram Tengah");
        expect(rowsBefore[2]).toContain("Liputan Populer Lama");
        expect(rowsBefore[2]).toContain("10 Des 2026");
        expect(rowsBefore[2]).toContain("09:15 WIB");

        // Value Tanggal Publish ter-center
        const firstDateCell = root.querySelectorAll("tbody tr")[0].querySelectorAll("td")[4];
        expect(firstDateCell.className).toContain("text-center");

        // Thumbnail TikTok & Instagram di tabel juga object-contain
        const tiktokThumb = root.querySelectorAll("tbody tr")[0].querySelector("img");
        expect(tiktokThumb.className).toContain("object-contain");

        // Sort tanggal membalik seluruh urutan terlama ↔ terbaru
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

    it("menghapus field Urutan Tampil (Order), mendukung input jam, dan menampilkan tab YouTube thumbnail importer hanya jika kategori platform YouTube", async () => {
        await mountComponent(MediaSorotanForm, { id: 2 });

        expect(root.querySelector("#order")).toBeNull();
        expect(root.textContent).not.toContain("Urutan Tampil");
        const timeInput = root.querySelector("#publishedTime");
        expect(timeInput).not.toBeNull();
        expect(timeInput.value).toBe("14:30");

        // Record id: 2 bertipe TikTok -> tab Generate YouTube tidak muncul, Generate TikTok muncul
        const findTab = (label) =>
            Array.from(root.querySelectorAll("button")).find(
                (btn) => btn.textContent.trim() === label,
            );
        expect(findTab("Generate YouTube")).toBeUndefined();
        expect(findTab("Generate TikTok")).toBeDefined();

        // Buat baru (default kategori YouTube) -> tab Generate YouTube muncul, Generate TikTok tidak muncul, dan tanpa tombol pilih resolusi manual
        app.unmount();
        document.body.innerHTML = "";
        await mountComponent(MediaSorotanForm, {});
        const ytTab = findTab("Generate YouTube");
        expect(ytTab).toBeDefined();
        expect(findTab("Generate TikTok")).toBeUndefined();
        ytTab.click();
        await nextTick();
        expect(root.textContent).not.toContain("Resolusi:");
        expect(root.textContent).not.toContain("SD (640×480)");
        expect(root.textContent).not.toContain("HQ (480×360)");
    });

    it("menampilkan auto-preview thumbnail TikTok saat URL TikTok valid diisi", async () => {
        await mountComponent(MediaSorotanForm, { id: 2 });

        const tiktokTabBtn = Array.from(root.querySelectorAll("button")).find(
            (btn) => btn.textContent.trim() === "Generate TikTok",
        );
        expect(tiktokTabBtn).toBeDefined();
        tiktokTabBtn.click();
        await nextTick();

        const input = root.querySelector("#tt-thumb-url");
        expect(input).not.toBeNull();
        input.value = "https://www.tiktok.com/@scout2015/video/6718335390845095173";
        input.dispatchEvent(new Event("input"));
        await nextTick();

        await new Promise((r) => setTimeout(r, 520));
        await nextTick();

        expect(postMock).toHaveBeenCalledWith("/cms/media/tiktok-thumbnail", {
            url: "https://www.tiktok.com/@scout2015/video/6718335390845095173",
            preview: true,
        });

        const previewImg = root.querySelector('[data-testid="tt-thumb-preview"]');
        expect(previewImg).not.toBeNull();
        expect(previewImg.getAttribute("src")).toBe("data:image/jpeg;base64,PREVIEWDATA");
    });
});
