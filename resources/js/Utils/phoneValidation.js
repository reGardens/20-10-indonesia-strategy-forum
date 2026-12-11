/**
 * Utility untuk membatasi input nomor WhatsApp / telepon agar hanya menerima angka (0-9)
 * dengan panjang maksimal sesuai standar nomor seluler Indonesia (13 digit).
 */

export const MAX_WHATSAPP_DIGITS = 13

const ALLOWED_CONTROL_KEYS = new Set([
    'Backspace',
    'Delete',
    'Tab',
    'Escape',
    'Enter',
    'ArrowLeft',
    'ArrowRight',
    'ArrowUp',
    'ArrowDown',
    'Home',
    'End',
])

export function sanitizeDigitsOnly(value, maxDigits = MAX_WHATSAPP_DIGITS) {
    const digits = String(value ?? '').replace(/\D+/g, '')
    return maxDigits > 0 ? digits.slice(0, maxDigits) : digits
}

export function blockNonNumericKeydown(event, maxDigits = MAX_WHATSAPP_DIGITS) {
    if (event.ctrlKey || event.metaKey || event.altKey) {
        return
    }
    if (ALLOWED_CONTROL_KEYS.has(event.key)) {
        return
    }
    if (!/^\d$/.test(event.key)) {
        event.preventDefault()
        return
    }
    const target = event?.target
    if (target && maxDigits > 0 && typeof target.value === 'string') {
        const hasSelection =
            typeof target.selectionStart === 'number' &&
            typeof target.selectionEnd === 'number' &&
            target.selectionEnd > target.selectionStart
        const currentDigits = target.value.replace(/\D+/g, '')
        if (!hasSelection && currentDigits.length >= maxDigits) {
            event.preventDefault()
        }
    }
}

export function handleNumericInput(event, assignFn, maxDigits = MAX_WHATSAPP_DIGITS) {
    const raw = event?.target?.value ?? ''
    const cleaned = sanitizeDigitsOnly(raw, maxDigits)
    if (event?.target && event.target.value !== cleaned) {
        event.target.value = cleaned
    }
    if (typeof assignFn === 'function') {
        assignFn(cleaned)
    }
    return cleaned
}
