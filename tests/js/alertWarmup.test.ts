import { afterEach, describe, expect, it, vi } from 'vitest'

/*
 * پیش‌گرمِ sweetalert2 (`shared/lib/alert.ts`): بارگذاریِ ناموفق — مثلاً ناوبریِ کاملِ صفحه درست با همان کلیک — نه ردِ
 * بی‌گیرنده می‌سازد (WebKit آن را خطای صفحه گزارش می‌کرد) و نه کش می‌شود؛ هشدارِ بعدی دوباره بارگذاری می‌کند.
 */
let attempts = 0

vi.mock('sweetalert2', () => {
  attempts += 1
  if (attempts === 1) throw new TypeError('Importing a module script failed.')
  return {
    default: { mixin: () => ({ fire: () => Promise.resolve({ isConfirmed: true, value: '' }) }) },
  }
})

afterEach(() => vi.restoreAllMocks())

describe('پیش‌گرمِ هشدار', () => {
  it('شکستِ پیش‌گرم بی‌صداست و هشدارِ بعدی دوباره بارگذاری می‌کند', async () => {
    const unhandled: unknown[] = []
    const onUnhandled = (reason: unknown) => unhandled.push(reason)
    process.on('unhandledRejection', onUnhandled)

    const { confirmAction } = await import('@/shared/lib/alert')
    window.dispatchEvent(new Event('pointerdown'))
    await new Promise((resolve) => setTimeout(resolve, 20))

    expect(unhandled).toEqual([])
    vi.resetModules()
    await expect(confirmAction({ title: 'آزمون' })).resolves.toBe(true)
    expect(attempts, 'بارگذاریِ ناموفق دوباره تلاش نشد').toBe(2)
    process.off('unhandledRejection', onUnhandled)
  })
})
