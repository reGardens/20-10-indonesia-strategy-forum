/**
 * NOTE PENTING (ANTI-BUG REGRESI HEADER KATEGORI):
 * JANGAN PERNAH HARDCODE FALLBACK JUDUL ATAU BREADCRUMB KATEGORI SAAT HALAMAN SEDANG LOADING!
 * Bug berulang: ketika admin mengubah nama atau slug kategori di CMS (mis. "Politik" -> "Politik test"),
 * halaman landing sempat menampilkan teks fallback lama selama proses fetch API lalu berkedip berubah
 * setelah loading selesai.
 *
 * Selalu resolve judul, deskripsi, path, dan sub-kategori secara sinkron dari `window.__ISF_NAVIGATION__`
 * (yang disisipkan server oleh `spa.blade.php` dari cache CMS terbaru) menggunakan path saat ini maupun
 * `rubrikKey` sebelum data API selesai dimuat. Jika data server belum tersedia saat loading, tampilkan skeleton.
 */

export function getSyncedNavItem(candidatePaths = [], rubrikKey = null) {
    if (typeof window === "undefined") return null;
    const nav = window.__ISF_NAVIGATION__;
    if (!Array.isArray(nav) || nav.length === 0) return null;

    const normalizedTargets = candidatePaths
        .map((p) => String(p || "").trim().toLowerCase().replace(/\/+$/, ""))
        .filter(Boolean);

    const byPath = nav.find((item) => {
        const to = String(item?.to || "").trim().toLowerCase().replace(/\/+$/, "");
        return normalizedTargets.includes(to);
    });
    if (byPath) return byPath;

    if (rubrikKey) {
        const keyNorm = String(rubrikKey).trim().toLowerCase();
        const byKey = nav.find(
            (item) => String(item?.rubrikKey || "").trim().toLowerCase() === keyNorm,
        );
        if (byKey) return byKey;
    }

    return null;
}

export function getSyncedRubrikTitle(candidatePaths = [], rubrikKey = null) {
    const item = getSyncedNavItem(candidatePaths, rubrikKey);
    return item?.label ? String(item.label) : "";
}

export function getSyncedRubrikDescription(candidatePaths = [], rubrikKey = null) {
    const item = getSyncedNavItem(candidatePaths, rubrikKey);
    return item?.description ? String(item.description) : "";
}

export function getSyncedSubkategoriName(candidatePaths = [], subSlug = null, rubrikKey = null) {
    if (!subSlug) return null;
    const item = getSyncedNavItem(candidatePaths, rubrikKey);
    const children = Array.isArray(item?.children) ? item.children : [];
    const targetSlug = String(subSlug || "").trim().toLowerCase();

    const found = children.find((child) => {
        const to = String(child?.to || "").trim().toLowerCase().replace(/\/+$/, "");
        const lastSeg = to.split("/").filter(Boolean).pop() || "";
        return lastSeg === targetSlug;
    });

    return found?.label ? String(found.label) : null;
}
