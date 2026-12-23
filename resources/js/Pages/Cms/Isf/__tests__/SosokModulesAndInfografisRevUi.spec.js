import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createApp, h, nextTick } from "vue";
import YearRangePicker from "@/Components/UI/YearRangePicker.vue";
import SosokCard from "@/Components/Isf/SosokCard.vue";
import ImageCropperModal from "@/Components/Cms/ImageCropperModal.vue";
import InfografikPosterMockup from "@/Components/Isf/InfografikPosterMockup.vue";
import TokohForm from "@/Pages/Cms/Isf/Tokoh/Form.vue";
import InfografikView from "@/Pages/Isf/views/InfografikView.vue";
import InfografikDetailView from "@/Pages/Isf/views/InfografikDetailView.vue";

const mockGetInfografik = vi.hoisted(() => vi.fn());
const mockGetInfografikDetail = vi.hoisted(() => vi.fn());
const mockIsuOptions = vi.hoisted(() => vi.fn());
const mockKebijakanOptions = vi.hoisted(() => vi.fn());
const mockKategoriList = vi.hoisted(() => vi.fn());
const mockTokohGet = vi.hoisted(() => vi.fn());

vi.mock("vue-router", () => ({
    useRoute: () => ({ params: { slug: "siapa-berwenang" }, fullPath: "/infografik/siapa-berwenang" }),
    useRouter: () => ({ push: vi.fn() }),
}));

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
                    name: "Admin",
                    roles: ["super-admin"],
                    allowed_features: ["tokoh", "infografik", "isu_sosok", "kebijakan_sosok"],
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

vi.mock("@/api/services/isfPublicService", () => ({
    getInfografik: (...args) => mockGetInfografik(...args),
    getInfografikDetail: (...args) => mockGetInfografikDetail(...args),
}));

vi.mock("@/api/services/isfCmsService", () => ({
    cmsResources: {
        tokoh: {
            get: (...args) => mockTokohGet(...args),
            create: vi.fn(),
            update: vi.fn(),
        },
        kategoriSosok: {
            list: (...args) => mockKategoriList(...args),
        },
        isuSosok: {
            options: (...args) => mockIsuOptions(...args),
        },
        kebijakanSosok: {
            options: (...args) => mockKebijakanOptions(...args),
        },
        artikel: {
            tagOptions: vi.fn().mockResolvedValue({ data: [] }),
        },
    },
    errorMessage: (e, fallback) => e?.message || fallback,
}));

vi.mock("@/Components/UI/Modal.vue", () => ({
    default: {
        props: ["open", "title"],
        setup(props, { slots }) {
            return () => (props.open ? h("div", [h("h3", props.title), slots.default?.(), slots.footer?.()]) : null);
        },
    },
}));

vi.mock("@/Composables/useSlugCheck", () => ({
    useSlugCheck: () => ({ slugWarning: "", checking: false }),
}));

let mountedApp = null;
let mountEl = null;

function mountComponent(component, props = {}, stubs = {}) {
    mountEl = document.createElement("div");
    document.body.appendChild(mountEl);
    mountedApp = createApp({
        render: () => h(component, props),
    });
    for (const [name, stub] of Object.entries(stubs)) {
        mountedApp.component(name, stub);
    }
    mountedApp.mount(mountEl);
    return mountEl;
}

async function flushUi() {
    await Promise.resolve();
    await nextTick();
    await Promise.resolve();
    await nextTick();
}

describe("Sosok Modules, Timeline, Portrait 4:5 & Infografis Revision UI", () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mockKategoriList.mockResolvedValue({
            data: [{ slug: "legislatif-politisi", nama: "Legislatif & Politisi" }],
        });
        mockIsuOptions.mockResolvedValue({
            data: [
                { id: 1, slug: "politik", nama: "Politik" },
                { id: 2, slug: "hukum", nama: "Hukum" },
                { id: 3, slug: "ekonomi", nama: "Ekonomi" },
                { id: 4, slug: "energi", nama: "Energi" },
            ],
        });
        mockKebijakanOptions.mockResolvedValue({
            data: [
                { id: 10, slug: "ruu-aset", nama: "RUU Perampasan Aset" },
                { id: 11, slug: "uu-ikn", nama: "UU IKN" },
            ],
        });
    });

    afterEach(() => {
        if (mountedApp) {
            mountedApp.unmount();
            mountedApp = null;
        }
        if (mountEl && mountEl.parentNode) {
            mountEl.parentNode.removeChild(mountEl);
            mountEl = null;
        }
    });

    it("YearRangePicker displays optional month and year period cleanly", async () => {
        const el = mountComponent(
            YearRangePicker,
            {
                modelValue: "Februari 2023 - Sekarang",
                allowMonthDay: true,
            },
            {
                IconComponent: { render: () => null },
            },
        );
        await flushUi();
        expect(el.textContent).toContain("Februari 2023 - Sekarang");
    });

    it("SosokCard renders compact square (1:1) image ratio and applies photo_focal object-position", async () => {
        const el = mountComponent(
            SosokCard,
            {
                tokoh: {
                    slug: "tokoh-uji",
                    name: "Dr. Uji Portrait",
                    position: "Pengamat",
                    role_category: "akademisi-pakar",
                    photo_url: "/storage/test.jpg",
                    photo_focal: { x: 45, y: 12 },
                },
            },
            {
                "router-link": {
                    props: ["to"],
                    setup(props, { slots }) {
                        return () => h("a", { href: props.to }, slots.default?.());
                    },
                },
            },
        );
        await flushUi();
        expect(el.innerHTML).toContain("aspect-square");
        const img = el.querySelector("img");
        expect(img.style.objectPosition).toBe("45% 12%");
    });

    it("ImageCropperModal locks 4:5 min 800x1000, supports WebP/JPG and focal point presets", async () => {
        const el = mountComponent(
            ImageCropperModal,
            {
                open: true,
                imageSrc: "/storage/sample.jpg",
                aspectWidth: 4,
                aspectHeight: 5,
                minOutputWidth: 800,
                minOutputHeight: 1000,
                focalPoint: { x: 50, y: 18 },
            },
            {
                IconComponent: { render: () => null },
            },
        );
        await flushUi();
        expect(el.textContent).toContain("800 × 1000 px");
        expect(el.textContent).toContain("WebP");
        expect(el.textContent).toContain("JPG");
        expect(el.textContent).toContain("Atas-Tengah (Kepala)");
        expect(el.textContent).toContain("Card Sosok");
        expect(el.textContent).toContain("Detail 4:5");
        expect(el.textContent).not.toContain("Card 4:3");
        expect(el.textContent).toContain("Focal: 50% · 18%");
    });

    it("InfografikPosterMockup renders 3-column poster layout matching mockup #1", async () => {
        const el = mountComponent(InfografikPosterMockup, {
            categoryLabel: "KEBIJAKAN PUBLIK",
            title: "SIAPA BERWENANG DALAM PENEGAKAN PIDANA KORPORASI?",
            subtitle: "Pemetaan Kewenangan Lembaga dalam Penanganan Tindak Pidana Korporasi di Indonesia",
        });
        await flushUi();
        expect(el.textContent).toContain("KEBIJAKAN PUBLIK");
        expect(el.textContent).toContain("PENGAWASAN & PENYELIDIKAN");
        expect(el.textContent).toContain("PENYIDIKAN UTAMA");
        expect(el.textContent).toContain("PENUNTUTAN & PUTUSAN");
        expect(el.textContent).toContain("Key note:");
    });

    it("InfografikDetailView renders Full Zoom, High-Res PNG, PDF download, summary & source sections (mockup #2)", async () => {
        mockGetInfografikDetail.mockResolvedValue({
            data: {
                slug: "siapa-berwenang",
                title: "Siapa berwenang dalam penegakan pidana korporasi",
                category: "kebijakan",
                categoryLabel: "Kebijakan Publik",
                caption: "Infografik pembagian kewenangan lembaga dalam penegakan pidana korporasi",
                publishedAt: "2026-10-06",
                creditTeam: "TIM DATA & RISET ISF",
                imageUrl: "https://example.test/poster.png",
                summaryBody: "<ul><li><strong>Pengawasan:</strong> PPATK & OJK.</li></ul>",
                sourceName: "Undang-Undang Nomor 1 Tahun 2023 (KUHP Nasional)",
            },
            related: [],
        });

        const el = mountComponent(
            InfografikDetailView,
            {},
            {
                "router-link": {
                    props: ["to"],
                    setup(props, { slots }) {
                        return () => h("a", { href: props.to }, slots.default?.());
                    },
                },
            },
        );
        await flushUi();
        await flushUi();

        expect(el.textContent).toContain("Perbesar Gambar (Full Zoom)");
        expect(el.textContent).toContain("Unduh Gambar Resolusi Tinggi (PNG)");
        expect(el.textContent).toContain("Unduh Versi PDF");
        expect(el.textContent).toContain("RINGKASAN & POIN UTAMA");
        expect(el.textContent).toContain("SUMBER & RUJUKAN DATA:");
    });

    it("Tokoh Form loads relational issues & policies, enables slug editing, and uses 4:5 portrait aspect", async () => {
        const el = mountComponent(TokohForm);
        await flushUi();
        await flushUi();

        expect(mockIsuOptions).toHaveBeenCalled();
        expect(mockKebijakanOptions).toHaveBeenCalled();

        const slugInput = el.querySelector("#slug");
        expect(slugInput).not.toBeNull();
        expect(slugInput.hasAttribute("disabled")).toBe(false);

        expect(el.innerHTML).toContain("4:5");
        expect(el.textContent).toContain("Isu & Sektor Terkait");
        expect(el.textContent).toContain("Kebijakan & Regulasi");
    });

    it("InfografikView standardizes Kebijakan Publik filter pill and renders cards", async () => {
        mockGetInfografik.mockResolvedValue({
            data: [
                {
                    slug: "info-kebijakan-1",
                    to: "/infografik/info-kebijakan-1",
                    title: "Infografis Kebijakan Fiskal",
                    category: "kebijakan",
                    categoryLabel: "Kebijakan Publik",
                    publishedAt: "2026-12-20",
                    alt: "Fiskal 2026",
                    imageUrl: "https://example.test/img.png",
                    thumbnailUrl: "https://example.test/thumb.png",
                },
                {
                    slug: "info-politik-1",
                    to: "/infografik/info-politik-1",
                    title: "Infografis Parlemen",
                    category: "politik",
                    categoryLabel: "Politik",
                    publishedAt: "2026-12-19",
                    alt: "Parlemen 2026",
                    imageUrl: "",
                    thumbnailUrl: "",
                },
            ],
        });

        const el = mountComponent(
            InfografikView,
            {},
            {
                "router-link": {
                    props: ["to"],
                    setup(props, { slots }) {
                        return () => h("a", { href: props.to }, slots.default?.());
                    },
                },
            },
        );
        await flushUi();
        await flushUi();

        expect(el.textContent).toContain("Kebijakan Publik");
        expect(el.textContent).toContain("Politik");
    });
});
