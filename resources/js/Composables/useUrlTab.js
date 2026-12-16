import { ref, watch } from "vue";

/**
 * Menyinkronkan state tab aktif dengan query parameter URL agar pilihan tab
 * tetap dipertahankan saat halaman di-refresh.
 *
 * - Default tab tidak ditulis ke URL agar URL awal tetap bersih.
 * - Halaman Inertia / non-router memakai window.history.replaceState sehingga
 *   history.state tetap aman tanpa trigger navigasi ulang.
 * - Halaman Vue Router (jika { route, router } tersedia) memakai router.replace.
 */
export function useUrlTab(defaultTab, validTabs = [], options = {}) {
    const {
        param = "tab",
        route = null,
        router = null,
        aliases = {},
    } = options;
    const validSet = new Set(validTabs);

    const normalize = (raw) => {
        if (typeof raw !== "string") return null;
        const mapped = aliases[raw] || raw;
        return validSet.size === 0 || validSet.has(mapped) ? mapped : null;
    };

    const readFromLocation = () => {
        if (route?.query && param in route.query) {
            const candidate = Array.isArray(route.query[param])
                ? route.query[param][0]
                : route.query[param];
            const parsed = normalize(candidate);
            if (parsed !== null) return parsed;
        }
        if (typeof window === "undefined") return defaultTab;
        const params = new URLSearchParams(window.location.search);
        return normalize(params.get(param)) ?? defaultTab;
    };

    const tab = ref(readFromLocation());

    const syncToUrl = (val) => {
        const nextVal = normalize(val) ?? defaultTab;

        if (router && route && typeof router.replace === "function") {
            const currentParam = Array.isArray(route.query?.[param])
                ? route.query[param][0]
                : route.query?.[param];
            const expectedParam = nextVal === defaultTab ? undefined : nextVal;
            if ((currentParam ?? undefined) === expectedParam) return;
            const nextQuery = { ...(route.query || {}) };
            if (expectedParam === undefined) {
                delete nextQuery[param];
            } else {
                nextQuery[param] = expectedParam;
            }
            Promise.resolve(
                router.replace({
                    path: route.path,
                    query: nextQuery,
                    hash: route.hash,
                }),
            ).catch(() => {});
            return;
        }

        if (typeof window === "undefined" || !window.history?.replaceState) {
            return;
        }
        try {
            const url = new URL(window.location.href);
            if (nextVal === defaultTab) {
                url.searchParams.delete(param);
            } else {
                url.searchParams.set(param, nextVal);
            }
            const nextRelative = url.pathname + url.search + url.hash;
            const currentRelative =
                window.location.pathname +
                window.location.search +
                window.location.hash;
            if (nextRelative !== currentRelative) {
                window.history.replaceState(
                    window.history.state,
                    "",
                    nextRelative,
                );
            }
        } catch {
            // abaikan di environment non-browser
        }
    };

    watch(tab, (val) => {
        syncToUrl(val);
    });

    if (route) {
        watch(
            () => route.query?.[param],
            (raw) => {
                const candidate = Array.isArray(raw) ? raw[0] : raw;
                const resolved = normalize(candidate) ?? defaultTab;
                if (resolved !== tab.value) {
                    tab.value = resolved;
                }
            },
        );
    }

    return tab;
}
