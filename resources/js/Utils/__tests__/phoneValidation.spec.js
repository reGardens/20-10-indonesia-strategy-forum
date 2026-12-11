import { describe, expect, it, vi } from 'vitest'
import { blockNonNumericKeydown, sanitizeDigitsOnly } from '../phoneValidation'

describe('phoneValidation', () => {
  it('strips all non-digit characters and caps at 13 digits', () => {
    expect(sanitizeDigitsOnly('0812-3456-7890')).toBe('081234567890')
    expect(sanitizeDigitsOnly('+62 812 abc 789!')).toBe('62812789')
    expect(sanitizeDigitsOnly('08123456789012345')).toBe('0812345678901')
    expect(sanitizeDigitsOnly('')).toBe('')
    expect(sanitizeDigitsOnly(null)).toBe('')
  })

  it('blocks non-numeric key presses, enforces 13-digit limit, and allows digits and control keys', () => {
    const preventA = vi.fn()
    blockNonNumericKeydown({ key: 'a', ctrlKey: false, metaKey: false, altKey: false, preventDefault: preventA })
    expect(preventA).toHaveBeenCalledTimes(1)

    const preventPlus = vi.fn()
    blockNonNumericKeydown({ key: '+', ctrlKey: false, metaKey: false, altKey: false, preventDefault: preventPlus })
    expect(preventPlus).toHaveBeenCalledTimes(1)

    const prevent14th = vi.fn()
    blockNonNumericKeydown({
      key: '9',
      ctrlKey: false,
      metaKey: false,
      altKey: false,
      target: { value: '0812345678901', selectionStart: 13, selectionEnd: 13 },
      preventDefault: prevent14th,
    })
    expect(prevent14th).toHaveBeenCalledTimes(1)

    const preventDigit = vi.fn()
    blockNonNumericKeydown({ key: '8', ctrlKey: false, metaKey: false, altKey: false, preventDefault: preventDigit })
    expect(preventDigit).not.toHaveBeenCalled()

    const preventBackspace = vi.fn()
    blockNonNumericKeydown({ key: 'Backspace', ctrlKey: false, metaKey: false, altKey: false, preventDefault: preventBackspace })
    expect(preventBackspace).not.toHaveBeenCalled()

    const preventPaste = vi.fn()
    blockNonNumericKeydown({ key: 'v', ctrlKey: true, metaKey: false, altKey: false, preventDefault: preventPaste })
    expect(preventPaste).not.toHaveBeenCalled()
  })
})
