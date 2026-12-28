import { computed, reactive } from "vue";
import http from "@/api/http";
import { useIsfSession } from "@/Composables/useIsfSession";
import { alertError } from "@/Composables/useAlert";

const emptyBuckets = () => ({
    artikel: new Set(),
    sosok: new Set(),
    survei: new Set(),
});

const state = reactive({
    loaded: false,
    isMember: false,
    canSaveLike: false,
    canFillSurvey: true,
    roles: [],
    savedIds: emptyBuckets(),
    likedIds: emptyBuckets(),
    savedSlugs: emptyBuckets(),
    likedSlugs: emptyBuckets(),
});

let pendingPromise = null;

function applyPayload(data) {
    state.loaded = true;
    state.isMember = Boolean(data?.is_member);
    state.canSaveLike = Boolean(data?.can_save_like ?? data?.is_member);
    state.canFillSurvey =
        data?.can_fill_survey !== undefined ? Boolean(data.can_fill_survey) : true;
    state.roles = Array.isArray(data?.roles) ? data.roles : [];

    for (const type of ["artikel", "sosok", "survei"]) {
        state.savedIds[type] = new Set(
            (data?.saved?.[type] || []).map((v) => Number(v)),
        );
        state.likedIds[type] = new Set(
            (data?.liked?.[type] || []).map((v) => Number(v)),
        );
        state.savedSlugs[type] = new Set(
            (data?.saved_slugs?.[type] || []).map((v) => String(v)),
        );
        state.likedSlugs[type] = new Set(
            (data?.liked_slugs?.[type] || []).map((v) => String(v)),
        );
    }
}

export function extractSlugFromPath(rawPath) {
    const raw = String(rawPath || "").trim();
    if (!raw || raw === "#" || raw === "/beranda") return "";
    const path = raw.split("?")[0].split("#")[0];
    const parts = path.split("/").filter(Boolean);
    if (parts.length === 0) return "";
    return parts[parts.length - 1] || "";
}

export function normalizeNumericId(rawId) {
    if (rawId === null || rawId === undefined || rawId === "") return null;
    if (typeof rawId === "number" && Number.isInteger(rawId) && rawId > 0) {
        return rawId;
    }
    const str = String(rawId).trim();
    if (/^\d+$/.test(str)) {
        const parsed = parseInt(str, 10);
        return parsed > 0 ? parsed : null;
    }
    return null;
}

export function useMemberInteractions() {
    const { isLoggedIn, ensureLoaded: ensureSessionLoaded } = useIsfSession();

    async function ensureLoaded(force = false) {
        await ensureSessionLoaded();
        if (!isLoggedIn.value) {
            applyPayload(null);
            return state;
        }
        if (state.loaded && !force && pendingPromise) {
            return pendingPromise;
        }
        if (!pendingPromise || force) {
            pendingPromise = http
                .get("/isf/member/interactions/summary")
                .then((res) => {
                    applyPayload(res.data);
                    return state;
                })
                .catch(() => {
                    pendingPromise = null;
                    return state;
                });
        }
        return pendingPromise;
    }

    function isSaved(itemType, itemId = null, itemSlug = "") {
        const numId = normalizeNumericId(itemId);
        if (numId && state.savedIds[itemType]?.has(numId)) return true;
        const slug = String(itemSlug || "").trim();
        if (slug && state.savedSlugs[itemType]?.has(slug)) return true;
        return false;
    }

    function isLiked(itemType, itemId = null, itemSlug = "") {
        const numId = normalizeNumericId(itemId);
        if (numId && state.likedIds[itemType]?.has(numId)) return true;
        const slug = String(itemSlug || "").trim();
        if (slug && state.likedSlugs[itemType]?.has(slug)) return true;
        return false;
    }

    async function toggle({ itemType, actionType, itemId = null, itemSlug = "" }) {
        const numId = normalizeNumericId(itemId);
        const slug = String(itemSlug || "").trim();
        const idBucket =
            actionType === "save" ? state.savedIds[itemType] : state.likedIds[itemType];
        const slugBucket =
            actionType === "save" ? state.savedSlugs[itemType] : state.likedSlugs[itemType];

        const wasActive =
            (numId && idBucket?.has(numId)) || (slug && slugBucket?.has(slug));

        // Optimistic update
        if (numId && idBucket) {
            if (wasActive) idBucket.delete(numId);
            else idBucket.add(numId);
        }
        if (slug && slugBucket) {
            if (wasActive) slugBucket.delete(slug);
            else slugBucket.add(slug);
        }

        try {
            const res = await http.post("/isf/member/interactions/toggle", {
                item_type: itemType,
                action_type: actionType,
                ...(numId ? { item_id: numId } : {}),
                ...(slug ? { item_slug: slug } : {}),
            });
            const resolvedId = Number(res.data?.item_id || 0);
            const active = Boolean(res.data?.active);
            if (resolvedId > 0 && idBucket) {
                if (active) idBucket.add(resolvedId);
                else idBucket.delete(resolvedId);
            }
            if (slug && slugBucket) {
                if (active) slugBucket.add(slug);
                else slugBucket.delete(slug);
            }
            return res.data;
        } catch (err) {
            // Rollback
            if (numId && idBucket) {
                if (wasActive) idBucket.add(numId);
                else idBucket.delete(numId);
            }
            if (slug && slugBucket) {
                if (wasActive) slugBucket.add(slug);
                else slugBucket.delete(slug);
            }
            alertError(
                err?.response?.data?.message ||
                    "Gagal memperbarui status Simpan / Suka.",
            );
            throw err;
        }
    }

    function reset() {
        applyPayload(null);
        state.loaded = false;
        pendingPromise = null;
    }

    return {
        isMember: computed(() => isLoggedIn.value && state.isMember),
        canSaveLike: computed(() => isLoggedIn.value && state.canSaveLike),
        canFillSurvey: computed(() => !isLoggedIn.value || state.canFillSurvey),
        isOnlyUser: computed(
            () =>
                isLoggedIn.value &&
                state.roles.includes("user") &&
                !state.roles.includes("member") &&
                !state.roles.includes("admin") &&
                !state.roles.includes("super-admin") &&
                !state.roles.includes("editor"),
        ),
        roles: computed(() => state.roles),
        isAdminOrSuperAdmin: computed(
            () =>
                isLoggedIn.value &&
                (state.roles.includes("admin") ||
                    state.roles.includes("super-admin")),
        ),
        loaded: computed(() => state.loaded),
        ensureLoaded,
        refreshSummary: () => ensureLoaded(true),
        reset,
        isSaved,
        isLiked,
        toggle,
    };
}
