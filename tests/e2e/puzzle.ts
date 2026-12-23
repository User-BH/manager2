import { expect, type Page } from '@playwright/test'

/**
 * پازلِ فرمِ ورود با رویدادِ نشانگر حل می‌شود، نه با کشیدنِ ماوسِ Playwright.
 *
 * ⚠️ کشیدن در سه موتور شکننده است (`financial-journey`) و ادعای این آزمون‌ها درباره‌ی پازل نیست؛ جای حفره را از خودِ
 * صفحه می‌خوانیم و دسته را همان‌جا رها می‌کنیم — همان رویدادهایی که دستِ کاربر می‌سازد.
 */
export async function solvePuzzle(page: Page) {
  const solved = await page.evaluate(async () => {
    const handle = [
      ...document.querySelectorAll<HTMLElement>('button[aria-label="کشیدن برای حل پازل"]'),
    ].find((b) => b.offsetParent !== null)!
    const track = handle.parentElement!
    const gap = [...track.previousElementSibling!.querySelectorAll<HTMLElement>('*')].find(
      (e) => e.style.left,
    )!
    const x = track.getBoundingClientRect().left + parseFloat(gap.style.left) + 20
    const y = handle.getBoundingClientRect().top + 5
    const init = { bubbles: true, pointerId: 1, pointerType: 'mouse', isPrimary: true }

    handle.dispatchEvent(new PointerEvent('pointerdown', { ...init, clientX: x, clientY: y }))
    window.dispatchEvent(new PointerEvent('pointermove', { ...init, clientX: x, clientY: y }))
    await new Promise((r) => setTimeout(r, 50))
    window.dispatchEvent(new PointerEvent('pointerup', { ...init, clientX: x, clientY: y }))
    await new Promise((r) => setTimeout(r, 200))

    return document.body.innerText.includes('ربات نیستید')
  })
  expect(solved).toBe(true)
}
