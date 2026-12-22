/**
 * Helper global untuk menentukan `object-position` CSS foto profil Sosok
 * berdasarkan `photo_focal` ({ x: 0..100, y: 0..100 }).
 * Default: `50% 18%` agar bagian kepala/peci di area atas tidak terpotong.
 */
export function normalizeFocalPoint(raw) {
  const xVal = Number(raw?.x)
  const yVal = Number(raw?.y)
  return {
    x: Number.isFinite(xVal) ? Math.min(100, Math.max(0, Math.round(xVal))) : 50,
    y: Number.isFinite(yVal) ? Math.min(100, Math.max(0, Math.round(yVal))) : 18,
  }
}

export function tokohFocalPosition(tokohOrFocal) {
  const raw = tokohOrFocal && ('x' in tokohOrFocal || 'y' in tokohOrFocal)
    ? tokohOrFocal
    : (tokohOrFocal?.photo_focal || tokohOrFocal?.photoFocal)
  const { x, y } = normalizeFocalPoint(raw)
  return `${x}% ${y}%`
}
