import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { createApp, h, nextTick } from "vue";
import { createMemoryHistory, createRouter } from "vue-router";
import IsfHeader from "../IsfHeader.vue";
import { useIsfHeaderLayout } from "@/Composables/useIsfHeaderLayout";
import { useIsfHeaderFont } from "@/Composables/useIsfHeaderFont";
import appRouter from "@/router/index.js";

let app;
let root;

async function renderHeader(props = {}) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: appRouter.options.routes,
    });
    await router.push("/beranda");
    await router.isReady();

    root = document.createElement("div");
    document.body.appendChild(root);
    app = createApp({
        render: () => h(IsfHeader, props),
    });
    app.use(router);
    app.mount(root);
    await nextTick();
    return { root, router };
}

beforeEach(() => {
    localStorage.clear();
    document.body.innerHTML = "";
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = "";
});

describe("IsfHeader", () => {
    it("merender wordmark Indonesia Strategy Forum, icon ISF + MENCERDASKAN INDONESIA di kiri divider, tanggal di bawah garis merah, dan border merah 4px", async () => {
        const { root } = await renderHeader();
        const wordmark = root.querySelector(".isf-wordmark");
        expect(wordmark).not.toBeNull();
        expect(wordmark.textContent.replace(/\s+/g, " ").trim()).toBe(
            "Indonesia Strategy Forum",
        );
        expect(root.querySelector(".isf-masthead--row3")).not.toBeNull();
        expect(root.querySelector(".isf-wordmark-name")?.className || "").toContain("3.8rem");
        const leftSide = root.querySelector(".isf-side--left");
        expect(leftSide?.querySelector('img[src="/images/isf/ISF-Logo-Header.png"]')).not.toBeNull();
        expect(leftSide?.textContent).toContain("MENCERDASKAN INDONESIA");
        const rightSide = root.querySelector(".isf-side--right");
        expect(rightSide?.textContent).toContain("USD/IDR 15.620");
        expect(rightSide?.textContent).not.toContain("Indeks Stabilitas Kebijakan");
        expect(root.querySelector("nav ul")?.className || "").toContain("uppercase");
        expect(root.querySelectorAll(".isf-masthead-divider").length).toBe(2);
        expect(root.querySelector('[data-testid="isf-header-red-border"]')?.className || "").toContain("h-[4px]");
        // Memastikan varian Row 2 (font Anton 8rem) sudah di-takeout
        expect(root.querySelector(".font-anton")).toBeNull();
        expect(root.querySelector("header").classList.contains("w-full")).toBe(
            true,
        );
        expect(root.querySelector("header").classList.contains("bg-isf-navy")).toBe(
            true,
        );
    });

    it("mengunci layout secara permanen ke row-3 pada useIsfHeaderLayout dan membersihkan isf_header_layout dari localStorage", async () => {
        localStorage.setItem("isf_header_layout", "row-3");
        await renderHeader();
        const { layout, setLayout } = useIsfHeaderLayout();

        expect(layout.value).toBe("row-3");
        expect(localStorage.getItem("isf_header_layout")).toBeNull();

        // Memanggil setLayout varian lama tidak mengubah format (tetap terkunci row-3) dan tidak menulis ke localStorage
        setLayout("single-row");
        await nextTick();
        expect(layout.value).toBe("row-3");
        expect(localStorage.getItem("isf_header_layout")).toBeNull();

        setLayout("two-rows");
        await nextTick();
        expect(layout.value).toBe("row-3");
        expect(localStorage.getItem("isf_header_layout")).toBeNull();
    });

    it("menggunakan teks wording bahasa Indonesia yang baku (Masuk, bukan Login)", async () => {
        const { root } = await renderHeader();
        const loginLinks = root.querySelectorAll('a[href^="/login"]');
        expect(loginLinks.length).toBeGreaterThan(0);
        loginLinks.forEach((link) => {
            expect(link.textContent.trim()).toBe("Masuk");
        });
    });

    it("tidak memiliki tombol switcher/emulator di dalam header (editorial bersih)", async () => {
        const { root } = await renderHeader();
        expect(root.querySelector('[data-testid="header-font-selector"]')).toBeNull();
        expect(root.querySelector('[data-testid="header-layout-switcher"]')).toBeNull();
    });

    it("header terstandarisasi secara permanen dengan font Montserrat", async () => {
        const { root } = await renderHeader();
        const headerEl = root.querySelector("header");

        // Standard font: montserrat
        expect(headerEl.classList.contains("isf-font-montserrat")).toBe(true);
        expect(document.documentElement.getAttribute("data-isf-font")).toBe("montserrat");
    });

    it("judul wordmark header menggunakan font DINish bukan Montserrat", async () => {
        const { root } = await renderHeader();
        const wordmark = root.querySelector(".isf-wordmark");
        expect(wordmark).not.toBeNull();
        const spans = Array.from(wordmark.querySelectorAll("span")).filter((s) =>
            s.textContent.trim().length > 0,
        );
        expect(spans.length).toBeGreaterThanOrEqual(2);
        expect(spans.some((s) => s.classList.contains("font-dinish"))).toBe(true);
        spans.forEach((span) => {
            expect(span.classList.contains("font-montserrat")).toBe(false);
        });
    });

    it("memiliki kontrol aksesibilitas pencarian dan menu hamburger", async () => {
        const { root } = await renderHeader();
        const searchBtn = root.querySelector('button[aria-label="Buka pencarian"]');
        const menuBtn = root.querySelector('button[aria-controls="isf-menu-panel"]');

        expect(searchBtn).not.toBeNull();
        expect(menuBtn).not.toBeNull();
        expect(searchBtn.getAttribute("aria-expanded")).toBe("false");
        expect(menuBtn.getAttribute("aria-expanded")).toBe("false");

        menuBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        expect(menuBtn.getAttribute("aria-expanded")).toBe("true");

        searchBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        expect(searchBtn.getAttribute("aria-expanded")).toBe("true");
        expect(menuBtn.getAttribute("aria-expanded")).toBe("false");
    });

    it("menyembunyikan burger di desktop (lg:hidden), mendukung scroll mobile & reset sub-menu saat ditutup, dan menyembunyikan dropdown sampai di-hover", async () => {
        const { root } = await renderHeader();

        const burgerWrapper = root.querySelector('button[aria-controls="isf-menu-panel"]')?.parentElement;
        expect(burgerWrapper?.className || "").toContain("lg:hidden");

        const panel = root.querySelector("#isf-menu-panel");
        expect(panel?.className || "").toContain("overflow-y-auto");
        expect(panel?.className || "").toContain("overscroll-y-contain");

        // Buka burger, expand submenu Politik, lalu tutup & buka lagi -> submenu harus kembali tertutup
        const menuBtn = root.querySelector('button[aria-controls="isf-menu-panel"]');
        menuBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        const subToggle = panel.querySelector('button[aria-controls="submenu-Politik"]');
        expect(subToggle).not.toBeNull();
        subToggle.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        expect(subToggle.getAttribute("aria-expanded")).toBe("true");

        menuBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        menuBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        expect(panel.querySelector('button[aria-controls="submenu-Politik"]')?.getAttribute("aria-expanded")).toBe("false");

        // Desktop hover dropdown HARUS tersembunyi (display: none) sebelum di-hover, baru muncul saat mouseenter
        const desktopDropdown = root.querySelector('[data-testid="desktop-dropdown-Politik"]');
        expect(desktopDropdown).not.toBeNull();
        expect(desktopDropdown.getAttribute("aria-hidden")).toBe("true");
        expect(desktopDropdown.style.display).toBe("none");
        const navItemLi = desktopDropdown.parentElement;
        navItemLi.dispatchEvent(new MouseEvent("mouseenter", { bubbles: false }));
        await nextTick();
        expect(desktopDropdown.getAttribute("aria-hidden")).toBe("false");
        expect(desktopDropdown.style.display).not.toBe("none");

        // Data IHSG & kurs statis pada header kanan
        expect(root.textContent).toContain("IHSG");
        expect(root.textContent).toContain("USD/IDR 15.620");

        // Wordmark uppercase di semua viewport & icon ISF diperbesar
        const wordmarkName = root.querySelector(".isf-wordmark-name");
        expect(wordmarkName?.className || "").toContain("uppercase");
        expect(wordmarkName?.className || "").not.toContain("sm:normal-case");
        const iconImg = root.querySelector('.isf-side--left img[src="/images/isf/ISF-Logo-Header.png"]');
        expect(iconImg?.className || "").toContain("xl:h-9");
        const mobileIcon = root.querySelector('.isf-mobile-wordmark-icon');
        expect(mobileIcon?.className || "").toContain("h-10");
        expect(root.textContent).not.toContain("Jakarta, Indonesia");

        // Tutup menu burger agar handleScroll tidak ditahan, lalu scroll untuk cek border merah mengecil ke h-[2px], mobile 1-row, dan tanggal tetap ada
        menuBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
        await nextTick();
        Object.defineProperty(window, "scrollY", { value: 150, writable: true, configurable: true });
        window.dispatchEvent(new Event("scroll"));
        await new Promise((r) => setTimeout(r, 60));
        await nextTick();
        expect(root.querySelector('[data-testid="isf-header-red-border"]')?.className || "").toContain("h-[2px]");
        expect(root.querySelector('.isf-side--left')?.textContent?.trim().length).toBeGreaterThan(0);
        expect(root.querySelector('.isf-wordmark-name')?.className || "").toContain("flex-row");

        // Spacer memakai bg-isf-navy dan state scroll langsung reset saat scroll cepat mentok ke atas (y = 0)
        const spacer = root.querySelector(".isf-header-spacer");
        expect(spacer?.className || "").toContain("bg-isf-navy");
        Object.defineProperty(window, "scrollY", { value: 0, writable: true, configurable: true });
        window.dispatchEvent(new Event("scroll"));
        await nextTick();
        const headerEl = root.querySelector("header.isf-header");
        expect(headerEl?.classList.contains("isf-header--scrolled")).toBe(false);
        expect(headerEl?.classList.contains("isf-header--nav-hidden")).toBe(false);
    });

    it("tidak menampilkan 'Semua Media' di dropdown desktop Media maupun di burger menu mobile serta menyelaraskan isi submenu burger", async () => {
        window.__ISF_NAVIGATION__ = [
            { label: "Politik", to: "/politik", group: "rubrik", children: [] },
            { label: "Kebijakan", to: "/kebijakan-publik", group: "rubrik", children: [] },
            { label: "Hukum", to: "/hukum", group: "rubrik", children: [] },
            { label: "Opini Publik", to: "/opini-publik", group: "rubrik", children: [] },
            { label: "Sosok", to: "/sosok", group: "rubrik", children: [] },
            {
                label: "Media",
                to: "/media",
                group: "rubrik",
                children: [
                    { label: "Semua Media", to: "/media" },
                    { label: "YouTube", to: "/media?platform=YouTube" },
                    { label: "TikTok", to: "/media?platform=TikTok" },
                    { label: "Instagram", to: "/media?platform=Instagram" },
                ],
            },
            { label: "Survei", to: "/survei", group: "rubrik", children: [] },
        ];
        try {
            const { root } = await renderHeader();
            expect(root.textContent).not.toContain("Semua Media");

            const desktopMediaDropdown = root.querySelector('[data-testid="desktop-dropdown-Media"]');
            expect(desktopMediaDropdown).not.toBeNull();
            expect(desktopMediaDropdown.textContent).toContain("YouTube");
            expect(desktopMediaDropdown.textContent).toContain("TikTok");
            expect(desktopMediaDropdown.textContent).toContain("Instagram");
            expect(desktopMediaDropdown.textContent).not.toContain("Semua Media");

            const menuBtn = root.querySelector('button[aria-controls="isf-menu-panel"]');
            menuBtn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
            await nextTick();

            const burgerMediaSub = root.querySelector("#submenu-Media");
            expect(burgerMediaSub).not.toBeNull();
            expect(burgerMediaSub.textContent).toContain("YouTube");
            expect(burgerMediaSub.textContent).toContain("TikTok");
            expect(burgerMediaSub.textContent).toContain("Instagram");
            expect(burgerMediaSub.textContent).not.toContain("Semua Media");
        } finally {
            delete window.__ISF_NAVIGATION__;
        }
    });
});
