<script setup>
/**
 * CmsBatchToolbar — tombol "Batch" + popup aksi massal untuk tabel CMS.
 *
 * Tombol:
 * - Belum mode batch           : "Batch"        → emit('start') (halaman menampilkan checkbox kolom #).
 * - Mode batch, belum memilih  : "Batal Batch"  → emit('close') (keluar mode batch).
 * - Mode batch, ada yang dipilih: "Dipilih (n)" → buka popup.
 *
 * Popup: tabel data yang dipilih, bagian "Pindah" (slot #move-controls), dan footer kanan berisi
 * tombol Hapus + Pindahkan (popup ditutup lewat tombol X). Popup ditutup dulu sebelum aksi agar dialog konfirmasi
 * (SweetAlert) bisa diklik.
 */
import { computed, nextTick, ref, watch } from "vue";
import {
    Button,
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

const props = defineProps({
    selectionMode: { type: Boolean, default: false },
    selectedCount: { type: Number, default: 0 },
    /** Data yang dipilih untuk tabel popup: [{ id, title, meta? }]. */
    selectedItems: { type: Array, default: () => [] },
    /** Nama jenis data untuk teks popup (mis. "artikel", "pengguna"). */
    itemLabel: { type: String, default: "item" },
    /** Judul kolom keterangan pada tabel popup. */
    metaLabel: { type: String, default: "Keterangan" },
    busy: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: true },
    canMove: { type: Boolean, default: false },
    moveDisabled: { type: Boolean, default: false },
    moveLabel: { type: String, default: "Pindahkan" },
    /** Judul bagian pindah di popup (mis. "Pindah Kategori"). */
    moveTitle: { type: String, default: "Pindah Kategori" },
});
const emit = defineEmits(["start", "move", "delete", "close"]);

const open = ref(false);

const buttonLabel = computed(() => {
    if (!props.selectionMode) return "Batch";
    return props.selectedCount > 0
        ? `Dipilih (${props.selectedCount})`
        : "Batal Batch";
});
const buttonTitle = computed(() => {
    if (!props.selectionMode)
        return "Pilih beberapa data sekaligus untuk aksi batch";
    return props.selectedCount > 0
        ? "Buka aksi batch untuk data yang dipilih"
        : "Centang data pada kolom #, atau klik untuk keluar dari mode batch";
});

// Mode batch dimatikan halaman (mis. setelah aksi berhasil) atau pilihan kosong → popup ikut tertutup.
watch(
    () => [props.selectionMode, props.selectedCount],
    ([active, count]) => {
        if (!active || count === 0) open.value = false;
    },
);

function onButtonClick() {
    if (!props.selectionMode) return emit("start");
    if (props.selectedCount === 0) return emit("close");
    open.value = true;
}

async function runAction(event) {
    open.value = false;
    await nextTick();
    emit(event);
}
</script>

<template>
    <div class="shrink-0">
        <Button
            type="button"
            :variant="selectionMode ? 'default' : 'outline'"
            size="sm"
            :class="[
                'h-9 px-3 text-xs font-semibold inline-flex items-center gap-1.5 shrink-0',
                selectionMode ? 'bg-red-600 hover:bg-red-700 text-white' : '',
            ]"
            :title="buttonTitle"
            :aria-haspopup="
                selectionMode && selectedCount > 0 ? 'dialog' : undefined
            "
            data-testid="cms-batch-button"
            @click="onButtonClick"
        >
            <IconComponent
                :name="selectionMode && selectedCount === 0 ? 'X' : 'Check'"
                :size="14"
            />
            <span>{{ buttonLabel }}</span>
        </Button>

        <Dialog :open="open" @update:open="open = $event">
            <DialogContent class="max-w-2xl gap-0 p-0 overflow-hidden">
                <!-- Header -->
                <DialogHeader class="px-5 pt-5 pb-4 border-b border-border">
                    <DialogTitle class="text-base">Aksi Batch</DialogTitle>
                    <DialogDescription class="text-xs">
                        <strong class="text-foreground"
                            >{{ selectedCount }} {{ itemLabel }}</strong
                        >
                        dipilih. Pilih aksi yang akan diterapkan ke semua data
                        di bawah ini.
                    </DialogDescription>
                </DialogHeader>

                <div class="px-5 py-4 space-y-4 max-h-[70vh] overflow-y-auto">
                    <!-- Data yang dipilih -->
                    <section aria-label="Data yang dipilih">
                        <h3
                            class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground mb-2"
                        >
                            Data yang dipilih
                        </h3>
                        <div
                            class="rounded-lg border border-border overflow-hidden"
                        >
                            <div class="max-h-52 overflow-y-auto">
                                <table
                                    class="w-full text-left text-xs"
                                    data-testid="cms-batch-selected-table"
                                >
                                    <thead
                                        class="sticky top-0 bg-muted text-muted-foreground"
                                    >
                                        <tr>
                                            <th
                                                class="w-10 px-3 py-2 text-center font-semibold"
                                            >
                                                #
                                            </th>
                                            <th class="px-3 py-2 font-semibold">
                                                Nama / Judul
                                            </th>
                                            <th
                                                class="px-3 py-2 font-semibold w-2/5"
                                            >
                                                {{ metaLabel }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border">
                                        <tr
                                            v-for="(row, idx) in selectedItems"
                                            :key="row.id"
                                            class="bg-card"
                                        >
                                            <td
                                                class="px-3 py-2 text-center font-mono text-muted-foreground"
                                            >
                                                {{ idx + 1 }}
                                            </td>
                                            <td
                                                class="px-3 py-2 font-medium text-foreground"
                                            >
                                                <span class="line-clamp-2">{{
                                                    row.title || `#${row.id}`
                                                }}</span>
                                            </td>
                                            <td
                                                class="px-3 py-2 text-muted-foreground"
                                            >
                                                <span class="line-clamp-2">{{
                                                    row.meta || "-"
                                                }}</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- Pindah -->
                    <section
                        v-if="canMove"
                        aria-label="Pindah"
                        class="rounded-lg border border-border bg-muted/30 p-3.5 space-y-3"
                        data-testid="cms-batch-move"
                    >
                        <div class="flex items-center gap-2">
                            <IconComponent
                                name="Category"
                                :size="15"
                                class="text-red-600"
                            />
                            <h3 class="text-xs font-semibold text-foreground">
                                {{ moveTitle }}
                            </h3>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <slot name="move-controls" />
                        </div>
                    </section>
                </div>

                <!-- Footer: aksi di kanan (Hapus, lalu aksi utama Pindahkan); popup ditutup lewat tombol X. -->
                <div
                    v-if="canDelete || canMove"
                    class="px-5 py-3.5 border-t border-border bg-muted/20 flex flex-wrap items-center justify-end gap-2"
                >
                    <Button
                        v-if="canDelete"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9 px-3 text-xs font-semibold text-red-600 border-red-500/40 hover:bg-red-600 hover:text-white"
                        :disabled="busy || selectedCount === 0"
                        @click="runAction('delete')"
                    >
                        <IconComponent name="Trash" :size="14" class="mr-1" />
                        Hapus {{ selectedCount }} {{ itemLabel }}
                    </Button>
                    <Button
                        v-if="canMove"
                        type="button"
                        size="sm"
                        class="h-9 px-4 text-xs font-semibold bg-red-600 hover:bg-red-700 text-white"
                        :disabled="busy || selectedCount === 0 || moveDisabled"
                        @click="runAction('move')"
                    >
                        <IconComponent name="Check" :size="14" class="mr-1" />
                        {{ moveLabel }}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
