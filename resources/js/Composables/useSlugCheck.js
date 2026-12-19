import { ref, watch } from "vue";
import http from "@/api/http";

/**
 * Composable validasi real-time keunikan slug pada seluruh form CMS.
 * Memunculkan warning di bawah field slug jika slug sudah dipakai data lain.
 */
export function useSlugCheck({ module, slugGetter, excludeIdGetter }) {
    const slugExists = ref(false);
    const slugWarning = ref("");
    const checkingSlug = ref(false);
    let timer = null;
    let reqSeq = 0;

    async function verifyNow(val) {
        const clean = String(val || "").trim().toLowerCase();
        if (!clean || !module) {
            slugExists.value = false;
            slugWarning.value = "";
            checkingSlug.value = false;
            return false;
        }

        const seq = ++reqSeq;
        checkingSlug.value = true;
        try {
            const excludeId =
                typeof excludeIdGetter === "function" ? excludeIdGetter() : excludeIdGetter;
            const res = await http.get("/cms/slug-check", {
                params: {
                    module,
                    slug: clean,
                    exclude_id: excludeId || undefined,
                },
            });
            if (seq !== reqSeq) return slugExists.value;
            slugExists.value = Boolean(res.data?.exists);
            slugWarning.value = res.data?.exists
                ? res.data?.message || "Slug ini sudah dipakai. Silakan gunakan slug lain agar unik."
                : "";
            return slugExists.value;
        } catch {
            if (seq === reqSeq) {
                slugExists.value = false;
                slugWarning.value = "";
            }
            return false;
        } finally {
            if (seq === reqSeq) {
                checkingSlug.value = false;
            }
        }
    }

    if (typeof slugGetter === "function") {
        const safeSlugGetter = () => {
            try {
                return slugGetter();
            } catch {
                return "";
            }
        };
        watch(
            [safeSlugGetter, () => (typeof excludeIdGetter === "function" ? excludeIdGetter() : excludeIdGetter)],
            ([nextSlug]) => {
                clearTimeout(timer);
                const clean = String(nextSlug || "").trim();
                if (!clean) {
                    slugExists.value = false;
                    slugWarning.value = "";
                    return;
                }
                timer = setTimeout(() => {
                    verifyNow(clean);
                }, 300);
            },
            { immediate: true },
        );
    }

    return {
        slugExists,
        slugWarning,
        checkingSlug,
        verifySlug: verifyNow,
    };
}
