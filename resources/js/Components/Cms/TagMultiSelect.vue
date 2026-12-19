<script setup>
import { ref, computed, watch, onMounted } from "vue";
import { cmsResources } from "@/api/services/isfCmsService";
import { generateSlug } from "@/Utils/slugify";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    newTags: {
        type: Array,
        default: () => [],
    },
    initialTags: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: "Ketik tag lalu tekan Tab, Enter, atau klik saran...",
    },
});

const emit = defineEmits(["update:modelValue", "update:newTags"]);

const topTags = ref([]);
const searchSuggestions = ref([]);
const tagMetaById = ref({});
const inputText = ref("");
const isFocused = ref(false);
const activeIndex = ref(0);
const loading = ref(false);
const inputRef = ref(null);
let searchTimer = null;

const selectedIds = computed(() =>
    Array.isArray(props.modelValue)
        ? Array.from(
              new Set(
                  props.modelValue
                      .map((v) => Number(v))
                      .filter((v) => Number.isInteger(v) && v > 0),
              ),
          )
        : [],
);

const pendingNewTags = computed(() =>
    Array.isArray(props.newTags)
        ? props.newTags.map((t) => String(t || "").trim()).filter(Boolean)
        : [],
);

const selectedChips = computed(() => {
    const existing = selectedIds.value.map((id) => {
        const meta = tagMetaById.value[id];
        return {
            key: `id-${id}`,
            id,
            name: meta?.name || `Tag #${id}`,
            isNew: false,
        };
    });
    const added = pendingNewTags.value.map((name) => ({
        key: `new-${name.toLowerCase()}`,
        id: null,
        name,
        isNew: true,
    }));
    return [...existing, ...added];
});

const totalTagChars = computed(() => {
    const chipsChars = selectedChips.value.reduce(
        (sum, chip) => sum + String(chip?.name || "").length,
        0,
    );
    return chipsChars + String(inputText.value || "").length;
});

function rememberRows(rows = []) {
    if (!Array.isArray(rows) || rows.length === 0) return;
    const next = { ...tagMetaById.value };
    for (const row of rows) {
        const id = Number(row?.id);
        if (Number.isInteger(id) && id > 0) {
            next[id] = row;
        }
    }
    tagMetaById.value = next;
}

async function fetchOptions(params = {}) {
    if (typeof cmsResources?.artikel?.tagOptions === "function") {
        return cmsResources.artikel.tagOptions(params);
    }
    if (typeof cmsResources?.tags?.options === "function") {
        return cmsResources.tags.options(params);
    }
    return { data: [] };
}

async function loadTopTags() {
    loading.value = true;
    try {
        const res = await fetchOptions({ per_page: 10 });
        const rows = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : [];
        rememberRows(rows);
        topTags.value = rows.slice(0, 10);
    } catch {
        topTags.value = [];
    } finally {
        loading.value = false;
    }
}

async function searchTags(keyword) {
    const q = String(keyword || "").trim();
    if (!q) {
        searchSuggestions.value = [];
        activeIndex.value = 0;
        return;
    }
    loading.value = true;
    try {
        const res = await fetchOptions({ q, per_page: 10 });
        const rows = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : [];
        rememberRows(rows);
        searchSuggestions.value = rows;
        activeIndex.value = 0;
    } catch {
        searchSuggestions.value = [];
    } finally {
        loading.value = false;
    }
}

async function hydrateMissing() {
    const missing = selectedIds.value.filter((id) => !tagMetaById.value[id]);
    if (missing.length === 0) return;
    try {
        const res = await fetchOptions({ ids: missing.join(",") });
        const rows = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : [];
        rememberRows(rows);
    } catch {
        // fallback label
    }
}

function isTagAlreadyChosen(tag) {
    const id = Number(tag?.id);
    if (Number.isInteger(id) && selectedIds.value.includes(id)) return true;
    const norm = String(tag?.name || "").trim().toLowerCase();
    return pendingNewTags.value.some((n) => n.toLowerCase() === norm);
}

const availableSuggestions = computed(() => {
    const q = inputText.value.trim();
    const base = q ? searchSuggestions.value : topTags.value;
    return base.filter((t) => !isTagAlreadyChosen(t)).slice(0, 10);
});

const canCreateTypedTag = computed(() => {
    const raw = inputText.value.trim();
    if (!raw) return false;
    const rawSlug = generateSlug(raw);
    if (!rawSlug) return false;
    const norm = raw.toLowerCase();
    if (pendingNewTags.value.some((n) => n.toLowerCase() === norm)) return false;
    const chosenExisting = selectedIds.value.some((id) => {
        const meta = tagMetaById.value[id];
        return meta && (String(meta.name).toLowerCase() === norm || meta.slug === rawSlug);
    });
    if (chosenExisting) return false;
    const exactInList = availableSuggestions.value.some(
        (t) => String(t.name).toLowerCase() === norm || t.slug === rawSlug,
    );
    return !exactInList;
});

const dropdownItems = computed(() => {
    const list = availableSuggestions.value.map((t) => ({
        type: "existing",
        key: `opt-${t.id}`,
        tag: t,
        label: t.name,
        count: Number(t.articles_count ?? 0),
    }));
    if (canCreateTypedTag.value) {
        list.push({
            type: "create",
            key: `create-${inputText.value.trim().toLowerCase()}`,
            name: inputText.value.trim(),
            label: inputText.value.trim(),
        });
    }
    return list;
});

function selectExistingTag(tag) {
    const id = Number(tag?.id);
    if (!Number.isInteger(id) || id <= 0) return;
    rememberRows([tag]);
    if (!selectedIds.value.includes(id)) {
        emit("update:modelValue", [...selectedIds.value, id]);
    }
    inputText.value = "";
    searchSuggestions.value = [];
    activeIndex.value = 0;
}

function addNewTagName(rawName) {
    const clean = String(rawName || "").trim().replace(/^#+/, "").slice(0, 500).trim();
    if (!clean || !generateSlug(clean)) return;

    const allKnown = [...topTags.value, ...searchSuggestions.value];
    const matched = allKnown.find(
        (t) =>
            String(t.name).toLowerCase() === clean.toLowerCase() ||
            t.slug === generateSlug(clean),
    );
    if (matched) {
        selectExistingTag(matched);
        return;
    }

    if (!pendingNewTags.value.some((n) => n.toLowerCase() === clean.toLowerCase())) {
        emit("update:newTags", [...pendingNewTags.value, clean]);
    }
    inputText.value = "";
    searchSuggestions.value = [];
    activeIndex.value = 0;
}

function pickItem(item) {
    if (!item) return;
    if (item.type === "existing") {
        selectExistingTag(item.tag);
    } else {
        addNewTagName(item.name);
    }
}

function removeChip(chip) {
    if (chip.isNew) {
        emit(
            "update:newTags",
            pendingNewTags.value.filter((n) => n.toLowerCase() !== chip.name.toLowerCase()),
        );
    } else {
        emit(
            "update:modelValue",
            selectedIds.value.filter((id) => id !== Number(chip.id)),
        );
    }
}

function onInputChange() {
    clearTimeout(searchTimer);
    const val = inputText.value;
    if (val.endsWith(",")) {
        const cleaned = val.slice(0, -1).trim();
        if (cleaned) {
            addNewTagName(cleaned);
        } else {
            inputText.value = "";
        }
        return;
    }
    searchTimer = setTimeout(() => {
        searchTags(val);
    }, 180);
}

function onKeyDown(e) {
    const items = dropdownItems.value;
    if (e.key === "ArrowDown") {
        if (items.length > 0) {
            e.preventDefault();
            activeIndex.value = (activeIndex.value + 1) % items.length;
        }
        return;
    }
    if (e.key === "ArrowUp") {
        if (items.length > 0) {
            e.preventDefault();
            activeIndex.value = (activeIndex.value - 1 + items.length) % items.length;
        }
        return;
    }
    if (e.key === "Enter") {
        if (inputText.value.trim() || (isFocused.value && items.length > 0)) {
            e.preventDefault();
            if (items[activeIndex.value]) {
                pickItem(items[activeIndex.value]);
            } else if (inputText.value.trim()) {
                addNewTagName(inputText.value.trim());
            }
        }
        return;
    }
    if (e.key === "Tab") {
        if (inputText.value.trim() && items.length > 0) {
            e.preventDefault();
            pickItem(items[activeIndex.value] || items[0]);
        } else if (inputText.value.trim()) {
            e.preventDefault();
            addNewTagName(inputText.value.trim());
        } else if (isFocused.value && items.length > 0 && activeIndex.value >= 0) {
            e.preventDefault();
            pickItem(items[activeIndex.value]);
        }
        return;
    }
    if (e.key === "Backspace" && !inputText.value && selectedChips.value.length > 0) {
        const last = selectedChips.value[selectedChips.value.length - 1];
        removeChip(last);
    }
}

function handleBlur() {
    setTimeout(() => {
        isFocused.value = false;
    }, 160);
}

watch(
    () => props.initialTags,
    (rows) => {
        rememberRows(rows);
    },
    { immediate: true, deep: true },
);

watch(() => props.modelValue, hydrateMissing, { immediate: true, deep: true });

onMounted(() => {
    loadTopTags();
    hydrateMissing();
});
</script>

<template>
    <div class="space-y-2">
        <!-- YouTube-style Inline Tag Input + Selected Chips -->
        <div class="flex items-center justify-end text-[11px] text-muted-foreground tabular-nums">
            <span>{{ totalTagChars }}/500 karakter</span>
        </div>
        <div class="relative">
            <div
                @click="inputRef?.focus()"
                class="min-h-[44px] w-full rounded-lg border border-input bg-background px-2.5 py-2 flex flex-wrap items-center gap-1.5 cursor-text focus-within:ring-1 focus-within:ring-ring transition"
            >
                <span
                    v-for="chip in selectedChips"
                    :key="chip.key"
                    :class="[
                        'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold border transition',
                        chip.isNew
                            ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30'
                            : 'bg-red-500/10 text-red-700 dark:text-red-300 border-red-500/25',
                    ]"
                >
                    <span>#{{ chip.name }}</span>
                    <span
                        v-if="chip.isNew"
                        class="text-[9.5px] uppercase tracking-wider opacity-80"
                        title="Tag baru akan dibuat otomatis saat artikel disimpan"
                    >
                        (Baru)
                    </span>
                    <button
                        type="button"
                        @click.stop="removeChip(chip)"
                        class="hover:text-foreground ml-0.5 cursor-pointer"
                        :aria-label="`Hapus tag ${chip.name}`"
                    >
                        <IconComponent name="X" :size="12" />
                    </button>
                </span>

                <input
                    ref="inputRef"
                    v-model="inputText"
                    type="text"
                    maxlength="500"
                    @focus="isFocused = true"
                    @blur="handleBlur"
                    @input="onInputChange"
                    @keydown="onKeyDown"
                    :placeholder="selectedChips.length === 0 ? placeholder : 'Tambah tag lain...'"
                    class="flex-1 min-w-[180px] bg-transparent text-xs text-foreground placeholder:text-muted-foreground focus:outline-none py-0.5"
                />
            </div>

            <!-- Autocomplete Saran Dropdown -->
            <div
                v-if="isFocused && dropdownItems.length > 0"
                class="mt-1.5 rounded-lg border border-border bg-popover text-popover-foreground shadow-lg overflow-hidden z-30"
            >
                <div class="px-3 py-1.5 bg-muted/40 border-b border-border/60 text-[10.5px] font-semibold text-muted-foreground flex items-center justify-between">
                    <span>
                        {{ inputText.trim() ? 'Suggestion (Klik atau tekan Tab / Enter)' : 'Suggestion' }}
                    </span>
                    <span v-if="loading">Memuat...</span>
                </div>
                <div class="max-h-56 overflow-y-auto divide-y divide-border/50">
                    <button
                        v-for="(item, idx) in dropdownItems"
                        :key="item.key"
                        type="button"
                        @mousedown.prevent="pickItem(item)"
                        :class="[
                            'w-full px-3 py-2 text-left text-xs flex items-center justify-between gap-2 transition cursor-pointer',
                            idx === activeIndex ? 'bg-accent text-accent-foreground' : 'hover:bg-accent/50',
                        ]"
                    >
                        <span class="flex items-center gap-2 min-w-0">
                            <IconComponent
                                :name="item.type === 'create' ? 'Plus' : 'Tag'"
                                :size="13"
                                :class="item.type === 'create' ? 'text-emerald-500 shrink-0' : 'text-red-500 shrink-0'"
                            />
                            <span class="font-medium truncate">
                                <template v-if="item.type === 'create'">
                                    Tambah tag baru "<strong>#{{ item.label }}</strong>"
                                </template>
                                <template v-else>
                                    #{{ item.label }}
                                </template>
                            </span>
                        </span>
                        <span
                            v-if="item.type === 'existing'"
                            class="text-[10.5px] text-muted-foreground shrink-0"
                        >
                            {{ item.count }} artikel
                        </span>
                        <span
                            v-else
                            class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 shrink-0"
                        >
                            Tab / Enter
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
