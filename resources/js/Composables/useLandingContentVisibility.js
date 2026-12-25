import { ref, onMounted } from "vue";
import axios from "axios";

function initialVisibility() {
    if (typeof window !== "undefined" && window.__ISF_LANDING_VISIBILITY__ && typeof window.__ISF_LANDING_VISIBILITY__ === "object") {
        return { ...window.__ISF_LANDING_VISIBILITY__ };
    }
    return {};
}

const sharedVisibility = ref(initialVisibility());
let fetchedOnce = false;
let inFlightPromise = null;

async function ensureVisibilityLoaded() {
    if (fetchedOnce) return sharedVisibility.value;
    if (inFlightPromise) return inFlightPromise;

    if (typeof window !== "undefined" && window.__ISF_LANDING_VISIBILITY__ && typeof window.__ISF_LANDING_VISIBILITY__ === "object") {
        sharedVisibility.value = { ...window.__ISF_LANDING_VISIBILITY__, ...sharedVisibility.value };
        fetchedOnce = true;
        return sharedVisibility.value;
    }

    if (typeof axios?.get !== "function") {
        fetchedOnce = true;
        return sharedVisibility.value;
    }

    inFlightPromise = axios
        .get("/api/isf/landing-visibility")
        .then((res) => {
            const payload = res?.data?.data;
            if (payload && typeof payload === "object") {
                sharedVisibility.value = { ...payload };
                if (typeof window !== "undefined") {
                    window.__ISF_LANDING_VISIBILITY__ = { ...payload };
                }
            }
            fetchedOnce = true;
            return sharedVisibility.value;
        })
        .catch(() => {
            fetchedOnce = true;
            return sharedVisibility.value;
        })
        .finally(() => {
            inFlightPromise = null;
        });

    return inFlightPromise;
}

export function setLandingContentVisibility(map) {
    if (map && typeof map === "object") {
        sharedVisibility.value = { ...sharedVisibility.value, ...map };
        if (typeof window !== "undefined") {
            window.__ISF_LANDING_VISIBILITY__ = { ...sharedVisibility.value };
        }
    }
}

export function useLandingContentVisibility() {
    onMounted(() => {
        ensureVisibilityLoaded();
    });

    function isContentVisible(key, overrideMap = null) {
        if (overrideMap && typeof overrideMap === "object" && Object.prototype.hasOwnProperty.call(overrideMap, key)) {
            return overrideMap[key] !== false;
        }
        if (sharedVisibility.value && Object.prototype.hasOwnProperty.call(sharedVisibility.value, key)) {
            return sharedVisibility.value[key] !== false;
        }
        return true;
    }

    return {
        visibility: sharedVisibility,
        isContentVisible,
        ensureVisibilityLoaded,
        setLandingContentVisibility,
    };
}
