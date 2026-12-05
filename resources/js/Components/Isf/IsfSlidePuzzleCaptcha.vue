<script setup>
/**
 * IsfSlidePuzzleCaptcha — Interactive Server-Verified Slide Puzzle CAPTCHA (ISF Brand Identity).
 *
 * - Gambar latar berlubang & kepingan puzzle dipotong langsung di server (/api/isf/captcha/puzzle).
 * - Koordinat target tidak pernah dikirim ke klien; verifikasi dilakukan via offset geseran di server.
 * - Responsif untuk desktop maupun mobile dengan proporsi skala persis terhadap koordinat server.
 */
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import http from "@/api/http";

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: "",
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:modelValue", "verified", "reset", "error"]);

const loading = ref(false);
const key = ref("");
const bgImage = ref("");
const pieceImage = ref("");
const puzzleY = ref(54);
const serverWidth = ref(320);
const serverHeight = ref(160);
const pieceWidth = ref(52);
const pieceHeight = ref(52);
const maxOffset = ref(268);

const status = ref("idle"); // 'idle' | 'verifying' | 'success' | 'error'
const feedbackText = ref("");
const containerRef = ref(null);
const sliderBoxRef = ref(null);

// Drag state (0 .. 1 ratio along track)
const isDragging = ref(false);
const progressRatio = ref(0);
const dragStartClientX = ref(0);
const dragStartRatio = ref(0);

const canvasWidth = ref(300);
const isValid = computed(() => status.value === "success");

const sliderMaxTravelPx = computed(() => Math.max(1, canvasWidth.value - 40));

const pieceStyle = computed(() => ({
    top: `${(puzzleY.value / serverHeight.value) * 100}%`,
    left: `${progressRatio.value * (maxOffset.value / serverWidth.value) * 100}%`,
    width: `${(pieceWidth.value / serverWidth.value) * 100}%`,
    height: `${(pieceHeight.value / serverHeight.value) * 100}%`,
}));

function updateDimensions() {
    if (!containerRef.value) return;
    const clientWidth = containerRef.value.clientWidth;
    const available = clientWidth - 22;
    if (available > 100) {
        const targetWidth = Math.min(310, Math.max(240, Math.floor(available)));
        if (Math.abs(canvasWidth.value - targetWidth) >= 4) {
            canvasWidth.value = targetWidth;
        }
    }
}

let resizeObserver = null;

async function fetchChallenge() {
    loading.value = true;
    resetState();

    try {
        const response = await http.get("/isf/captcha/puzzle");
        const data = response.data || {};

        key.value = data.key || "";
        bgImage.value = data.bg_image || "";
        pieceImage.value = data.piece_image || "";
        puzzleY.value = Number(data.puzzle_y ?? 54);
        serverWidth.value = Number(data.width ?? 320);
        serverHeight.value = Number(data.height ?? 160);
        pieceWidth.value = Number(data.piece_width ?? 52);
        pieceHeight.value = Number(data.piece_height ?? 52);
        maxOffset.value = Number(data.max_offset ?? serverWidth.value - pieceWidth.value);

        status.value = "idle";
    } catch (err) {
        console.error("Gagal memuat puzzle captcha:", err);
        status.value = "error";
        feedbackText.value = "Gagal memuat puzzle captcha.";
        emit("error", "Gagal memuat puzzle captcha.");
    } finally {
        loading.value = false;
    }
}

function resetState() {
    isDragging.value = false;
    progressRatio.value = 0;
    status.value = "idle";
    feedbackText.value = "";
    emit("update:modelValue", "");
    emit("reset");
}

function extractClientX(event) {
    if (typeof event.clientX === "number") return event.clientX;
    if (event.touches?.[0]) return event.touches[0].clientX;
    if (event.changedTouches?.[0]) return event.changedTouches[0].clientX;
    return 0;
}

function onDragStart(event) {
    if (props.disabled || loading.value || status.value === "verifying" || status.value === "success") {
        return;
    }
    isDragging.value = true;
    dragStartClientX.value = extractClientX(event);
    dragStartRatio.value = progressRatio.value;
}

function onDragMove(event) {
    if (!isDragging.value) return;
    if (event.cancelable) event.preventDefault();
    const trackWidth = sliderBoxRef.value ? Math.max(1, sliderBoxRef.value.clientWidth - 40) : sliderMaxTravelPx.value;
    const deltaX = extractClientX(event) - dragStartClientX.value;
    const nextRatio = Math.min(1, Math.max(0, dragStartRatio.value + deltaX / trackWidth));
    progressRatio.value = nextRatio;
}

async function onDragEnd() {
    if (!isDragging.value) return;
    isDragging.value = false;

    const offsetServer = Math.round(progressRatio.value * maxOffset.value);
    await submitOffset(offsetServer);
}

async function submitOffset(offsetServer) {
    if (!key.value) return;
    status.value = "verifying";

    try {
        const response = await http.post("/isf/captcha/puzzle/verify", {
            key: key.value,
            offset: offsetServer,
        });

        if (response.data?.success) {
            const verifiedAnswer = String(response.data?.offset ?? offsetServer);
            status.value = "success";
            feedbackText.value = "✓ Verifikasi Berhasil!";

            emit("update:modelValue", verifiedAnswer);
            emit("verified", {
                key: key.value,
                offset: verifiedAnswer,
                answer: verifiedAnswer,
            });
        } else {
            handleVerificationFailure(response.data?.message);
        }
    } catch (err) {
        if (err?.response?.data?.expired) {
            await fetchChallenge();
            return;
        }
        handleVerificationFailure(err?.response?.data?.message);
    }
}

function handleVerificationFailure(msg) {
    status.value = "error";
    feedbackText.value = msg || "✕ Posisi belum tepat, silakan coba lagi.";
    emit("error", "Posisi belum tepat, silakan coba lagi.");

    setTimeout(() => {
        if (status.value === "error") {
            progressRatio.value = 0;
            status.value = "idle";
            feedbackText.value = "";
        }
    }, 1000);
}

onMounted(() => {
    updateDimensions();
    if (typeof ResizeObserver !== "undefined" && containerRef.value) {
        resizeObserver = new ResizeObserver(() => {
            updateDimensions();
        });
        resizeObserver.observe(containerRef.value);
    }
    window.addEventListener("resize", updateDimensions);
    window.addEventListener("mousemove", onDragMove);
    window.addEventListener("mouseup", onDragEnd);
    window.addEventListener("touchmove", onDragMove, { passive: false });
    window.addEventListener("touchend", onDragEnd);
    fetchChallenge();
});

onBeforeUnmount(() => {
    if (resizeObserver) {
        resizeObserver.disconnect();
        resizeObserver = null;
    }
    window.removeEventListener("resize", updateDimensions);
    window.removeEventListener("mousemove", onDragMove);
    window.removeEventListener("mouseup", onDragEnd);
    window.removeEventListener("touchmove", onDragMove);
    window.removeEventListener("touchend", onDragEnd);
});

defineExpose({
    refresh: fetchChallenge,
    reset: resetState,
    isValid,
    getKey: () => key.value,
    getAnswer: () => String(props.modelValue || ""),
});
</script>

<template>
    <div
        ref="containerRef"
        class="w-full max-w-full sm:max-w-[340px] mx-auto select-none transition-all duration-200"
        :class="props.disabled ? 'opacity-60 pointer-events-none' : ''"
    >
        <!-- Header: Label & Refresh Button -->
        <div class="flex items-center justify-between pb-2 px-0.5">
            <span class="text-xs font-bold uppercase tracking-wider text-neutral-700 flex items-center gap-1.5">
                <span class="inline-block h-2 w-2 rounded-full bg-isf-red" aria-hidden="true"></span>
                <span>Verifikasi Puzzle</span>
            </span>
            <button
                type="button"
                :disabled="loading || status === 'verifying'"
                title="Muat ulang puzzle baru"
                aria-label="Muat ulang gambar puzzle baru"
                class="inline-flex items-center gap-1 text-[11px] font-semibold text-neutral-500 hover:text-isf-red transition-colors cursor-pointer px-1.5 py-0.5 rounded-md hover:bg-neutral-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-isf-red"
                @click="fetchChallenge"
            >
                <svg
                    :class="['h-3.5 w-3.5', loading ? 'animate-spin' : '']"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2.5"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                    />
                </svg>
                <span>Muat Ulang</span>
            </button>
        </div>

        <!-- Puzzle Visual Card Container -->
        <div class="relative w-full rounded-xl border border-neutral-200 bg-white p-2.5 shadow-2xs overflow-hidden box-border">
            <!-- Loading Skeleton State -->
            <div
                v-if="loading && !key"
                class="flex h-[180px] sm:h-[200px] w-full flex-col items-center justify-center gap-2 rounded-lg bg-neutral-100 text-neutral-500"
            >
                <svg class="h-6 w-6 animate-spin text-isf-red" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span class="text-xs font-medium">Menyiapkan puzzle...</span>
            </div>

            <!-- Interactive Server-Cutout Puzzle -->
            <div v-else class="vue-puzzle-vcode inside_">
                <div class="vue-auth-box_ w-full flex flex-col items-center">
                    <div class="auth-body_ relative w-full overflow-hidden rounded-lg bg-neutral-900 shadow-xs aspect-[2/1]">
                        <img
                            v-if="bgImage"
                            :src="bgImage"
                            alt="Latar puzzle verifikasi"
                            draggable="false"
                            class="block h-full w-full object-fill pointer-events-none select-none"
                        />
                        <img
                            v-if="pieceImage"
                            :src="pieceImage"
                            alt="Kepingan puzzle"
                            draggable="false"
                            :style="pieceStyle"
                            class="absolute z-10 pointer-events-none select-none shadow-md"
                        />
                        <div
                            v-if="status === 'success' || status === 'error'"
                            :class="[
                                'info-box_ absolute inset-x-0 bottom-0 z-20 px-3 py-1.5 text-center text-xs font-semibold text-white',
                                status === 'success' ? 'show bg-emerald-600' : 'fail bg-red-600',
                            ]"
                        >
                            {{ feedbackText }}
                        </div>
                    </div>

                    <div class="auth-control_ w-full pt-2.5 pb-0.5">
                        <div
                            ref="sliderBoxRef"
                            class="range-box relative flex h-10 w-full items-center rounded-full border border-slate-200 bg-slate-50 overflow-hidden"
                        >
                            <span
                                v-if="progressRatio < 0.08 && status !== 'success'"
                                class="range-text pointer-events-none w-full text-center text-[11px] font-semibold text-slate-500 px-11"
                            >
                                Geser slider untuk melengkapi puzzle
                            </span>
                            <div
                                class="range-slider absolute inset-y-0 left-0 rounded-full"
                                :style="{
                                    width: `calc(${progressRatio * 100}% + ${40 - progressRatio * 40}px)`,
                                    backgroundColor: status === 'success' ? 'rgba(5, 150, 105, 0.2)' : 'rgba(185, 28, 28, 0.16)',
                                }"
                            >
                                <button
                                    type="button"
                                    aria-label="Geser slider puzzle"
                                    :disabled="loading || status === 'verifying' || status === 'success'"
                                    class="range-btn absolute right-0 top-0 flex h-10 w-10 items-center justify-center rounded-full border border-slate-300 bg-white shadow-xs transition-colors"
                                    :class="isDragging ? 'cursor-grabbing' : 'cursor-grab'"
                                    @mousedown.prevent="onDragStart"
                                    @touchstart.prevent="onDragStart"
                                >
                                    <span class="text-xs font-bold text-red-800">
                                        {{ status === 'success' ? '✓' : '→' }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
