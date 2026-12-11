import { ref, computed } from 'vue'

/**
 * Shared batch multiple-select state & helpers for CMS index tables.
 */
export function useCmsBatchSelection() {
  const selectionMode = ref(false)
  const selectedIds = ref([])
  const batchBusy = ref(false)

  const selectedCount = computed(() => selectedIds.value.length)

  function toggleSelectionMode() {
    selectionMode.value = !selectionMode.value
    if (!selectionMode.value) {
      selectedIds.value = []
    }
  }

  function clearSelection() {
    selectedIds.value = []
  }

  function exitSelectionMode() {
    selectionMode.value = false
    selectedIds.value = []
  }

  function isSelected(id) {
    return selectedIds.value.includes(id)
  }

  function toggleRow(id) {
    if (isSelected(id)) {
      selectedIds.value = selectedIds.value.filter((item) => item !== id)
    } else {
      selectedIds.value = [...selectedIds.value, id]
    }
  }

  function isAllSelected(ids = []) {
    if (!ids.length) return false
    return ids.every((id) => selectedIds.value.includes(id))
  }

  function toggleSelectAll(ids = []) {
    if (!ids.length) return
    if (isAllSelected(ids)) {
      const idSet = new Set(ids)
      selectedIds.value = selectedIds.value.filter((id) => !idSet.has(id))
    } else {
      const merged = new Set([...selectedIds.value, ...ids])
      selectedIds.value = Array.from(merged)
    }
  }

  return {
    selectionMode,
    selectedIds,
    selectedCount,
    batchBusy,
    toggleSelectionMode,
    clearSelection,
    exitSelectionMode,
    isSelected,
    toggleRow,
    isAllSelected,
    toggleSelectAll,
  }
}
