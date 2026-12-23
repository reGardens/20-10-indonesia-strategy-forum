import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick, defineComponent, ref } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import Tabs from "@/Components/UI/Tabs.vue";
import IsfProfileEditorCard from "@/Components/Isf/IsfProfileEditorCard.vue";
import SimpanSukaIndex from "@/Pages/Cms/Isf/SimpanSuka/Index.vue";
import { useUrlTab } from "@/Composables/useUrlTab";

vi.hoisted(() => {
    if (typeof window !== "undefined" && !window.matchMedia) {
        window.matchMedia = vi.fn().mockImplementation((query) => ({
            matches: false,
            media: query,
            onchange: null,
            addListener: vi.fn(),
            removeListener: vi.fn(),
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
            dispatchEvent: vi.fn(),
        }));
    }
});

const mockSimpanSukaList = vi.hoisted(() =>
    vi.fn(async ({ page = 1, per_page = 10, view = "content" } = {}) => ({
        data:
            view === "content"
                ? [
                      {
                          id: `artikel:${page}`,
                          item_type: "artikel",
                          type_label: "Artikel",
                          item_id: page,
                          item_title: `Artikel Halaman ${page}`,
                          item_subtitle: "Politik",
                          item_to: `/artikel/politik/artikel-${page}`,
                          like_count: 5,
                          save_count: 3,
                          total_count: 8,
                          last_interacted_at: "16 Des 2026, 10:00",
                      },
                  ]
                : [
                      {
                          id: page,
                          user_id: page,
                          user_name: `Member Halaman ${page}`,
                          user_email: `member${page}@example.test`,
                          like_count: 4,
                          save_count: 2,
                          total_count: 6,
                          last_interacted_at: "16 Des 2026, 10:00",
                      },
                  ],
        current_page: Number(page),
        last_page: 2,
        per_page: Number(per_page),
        total: 12,
    })),
);

vi.mock("@inertiajs/vue3", () => ({
    Head: { render: () => null },
    Link: { template: "<a><slot /></a>" },
}));

vi.mock("@/api/http", () => ({
    default: {
        get: vi.fn(async (url) => {
            if (url === "/isf/me") {
                return {
                    data: {
                        name: "Budi Santoso",
                        first_name: "Budi",
                        last_name: "Santoso",
                        email: "budi@example.test",
                        whatsapp: "081234567890",
                        whatsappVerified: false,
                        email_verified: true,
                        role_label: "Member",
                        avatar_url: "",
                    },
                };
            }
            return { data: {} };
        }),
        put: vi.fn(async () => ({ data: {} })),
        post: vi.fn(async () => ({ data: {} })),
    },
}));

vi.mock("@/api/services/isfCmsService", () => ({
    cmsResources: {
        simpanSuka: {
            list: mockSimpanSukaList,
        },
    },
    errorMessage: (_err, fallback) => fallback || "Error",
}));

vi.mock("@/Composables/useIsfSession", () => ({
    useIsfSession: () => ({
        session: ref({
            authenticated: true,
            name: "Budi Santoso",
            first_name: "Budi",
            last_name: "Santoso",
            email: "budi@example.test",
            whatsapp: "081234567890",
            whatsappVerified: false,
            email_verified: true,
            role_label: "Member",
            avatar_url: "",
        }),
        isLoggedIn: ref(true),
        ensureLoaded: vi.fn(async () => {}),
        refreshSession: vi.fn(async () => {}),
    }),
}));

vi.mock("@/Composables/useAlert", () => ({
    alertSuccess: vi.fn(),
    alertError: vi.fn(),
}));

describe("SimpanSuka, Edit Profile isolation, Tabs jitter, and URL tab persistence", () => {
    let app;
    let root;

    beforeEach(() => {
        document.body.innerHTML = "";
        root = document.createElement("div");
        document.body.appendChild(root);
        window.history.replaceState(null, "", "/");
        sessionStorage.clear();
        mockSimpanSukaList.mockClear();
    });

    afterEach(() => {
        app?.unmount();
        app = undefined;
        document.body.innerHTML = "";
        window.history.replaceState(null, "", "/");
    });

    it("Tabs menjaga font-semibold konsisten antara tab aktif dan tidak aktif tanpa geser", async () => {
        app = createApp({
            render: () =>
                h(Tabs, {
                    modelValue: "a",
                    tabs: [
                        { key: "a", label: "Konten" },
                        { key: "b", label: "Member" },
                    ],
                }),
        });
        app.mount(root);
        await nextTick();

        const buttons = Array.from(root.querySelectorAll("button"));
        expect(buttons).toHaveLength(2);
        expect(buttons[0].className).toContain("font-semibold");
        expect(buttons[1].className).toContain("font-semibold");
        expect(buttons[1].className).not.toContain("font-medium");
    });

    it("useUrlTab membaca query URL saat refresh dan menulis ulang URL saat berpindah tab", async () => {
        window.history.replaceState({ page: "inertia" }, "", "/cms/simpan-suka?tab=activity");

        const TestComp = defineComponent({
            setup() {
                const active = useUrlTab("content", ["content", "activity"]);
                return { active };
            },
            render() {
                return h("div", { "data-tab": this.active }, this.active);
            },
        });

        app = createApp(TestComp);
        const vm = app.mount(root);
        await nextTick();

        expect(vm.active).toBe("activity");

        vm.active = "content";
        await nextTick();
        expect(window.location.search).toBe("");
        expect(window.history.state).toEqual({ page: "inertia" });

        vm.active = "activity";
        await nextTick();
        expect(window.location.search).toBe("?tab=activity");
    });

    it("useUrlTab menyinkronkan query URL saat memakai Vue Router", async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: "/survei", component: { render: () => h("div") } }],
        });
        await router.push("/survei?tab=draft");
        await router.isReady();

        const TestRouterComp = defineComponent({
            setup() {
                const active = useUrlTab(
                    "semua",
                    ["semua", "belum_diisi", "draft", "selesai"],
                    { route: router.currentRoute.value, router },
                );
                return { active };
            },
            render() {
                return h("div", this.active);
            },
        });

        app = createApp(TestRouterComp);
        app.use(router);
        const vm = app.mount(root);
        await nextTick();

        expect(vm.active).toBe("draft");
        vm.active = "selesai";
        await nextTick();
        await new Promise((r) => setTimeout(r, 10));
        expect(router.currentRoute.value.query.tab).toBe("selesai");
    });

    it("IsfProfileEditorCard menyembunyikan ringkasan profil ketika masuk mode Edit Profile", async () => {
        app = createApp({
            render: () => h(IsfProfileEditorCard, { showAccountSummary: true }),
        });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 30));
        await nextTick();

        expect(root.textContent).toContain("Status Email");
        expect(root.querySelector('[data-testid="profile-detail-summary"]')).not.toBeNull();

        const editBtn = root.querySelector('[data-testid="btn-edit-profile"]');
        editBtn.click();
        await nextTick();

        expect(root.textContent).not.toContain("Status Email");
        expect(root.querySelector('[data-testid="profile-edit-form"]')).not.toBeNull();
    });

    it("SimpanSuka Index memakai Filter Aksi default, menghapus kolom Total, center Like/Simpan, dan mendukung pagination", async () => {
        window.history.replaceState(null, "", "/cms/simpan-suka");
        app = createApp({ render: () => h(SimpanSukaIndex) });
        app.mount(root);
        await nextTick();
        await new Promise((r) => setTimeout(r, 30));
        await nextTick();

        expect(mockSimpanSukaList).toHaveBeenCalledWith(
            expect.objectContaining({
                view: "content",
                per_page: 20,
                page: 1,
                sort: "most_total",
            }),
        );

        const headers = Array.from(root.querySelectorAll("th")).map((th) =>
            th.textContent.replace(/\s+/g, " ").trim(),
        );
        expect(headers).toEqual([
            "#",
            "Kategori",
            "Konten",
            "Like",
            "Simpan",
            "Terakhir Diinteraksi",
        ]);
        expect(root.textContent).not.toContain("Disukai (Like)");
        expect(root.textContent).not.toContain("Disimpan (Save)");
        expect(root.textContent).not.toContain("Total Interaksi");
        expect(root.textContent).toContain("Filter Aksi");

        const kategoriHead = root.querySelectorAll("th")[1];
        expect(kategoriHead.className).toContain("w-56");
        expect(root.querySelectorAll("th")[3].className).toContain("text-center");
        expect(root.querySelectorAll("th")[4].className).toContain("text-center");

        const page2Btn = Array.from(root.querySelectorAll("button")).find(
            (b) => b.textContent.trim() === "2",
        );
        expect(page2Btn).toBeTruthy();
        page2Btn.click();
        await nextTick();
        await new Promise((r) => setTimeout(r, 30));

        expect(mockSimpanSukaList).toHaveBeenLastCalledWith(
            expect.objectContaining({
                view: "content",
                per_page: 20,
                page: 2,
            }),
        );
        expect(root.textContent).toContain("Artikel Halaman 2");

        // Switch to Member tab & verify Filter Aksi and clean columns + URL persistence
        const memberTabBtn = Array.from(root.querySelectorAll("button")).find(
            (b) => b.textContent.trim() === "Member",
        );
        memberTabBtn.click();
        await nextTick();
        await new Promise((r) => setTimeout(r, 30));

        expect(window.location.search).toBe("?tab=activity");
        expect(mockSimpanSukaList).toHaveBeenLastCalledWith(
            expect.objectContaining({
                view: "activity",
                member_mode: "top_all",
                page: 1,
            }),
        );
        const memberHeaders = Array.from(root.querySelectorAll("th")).map((th) =>
            th.textContent.replace(/\s+/g, " ").trim(),
        );
        expect(memberHeaders).toEqual([
            "#",
            "Member",
            "Like",
            "Simpan",
            "Aktifitas Terakhir",
        ]);
        expect(root.textContent).toContain("Filter Aksi");
    });
});
