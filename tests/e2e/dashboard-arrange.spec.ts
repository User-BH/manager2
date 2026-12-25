import { expect, test, type Page } from '@playwright/test'

/**
 * جابه‌جاییِ کارت‌های داشبورد در مرورگرِ واقعی («جزئیات ۱»، بندِ ۱): کشیدن با ماوس، ماندنِ چینش پس از بارگذاریِ دوباره، و صفحه‌کلید.
 * منطقِ لمس و Escape در `sortableGrid.test.tsx` است.
 */
const MANAGER = '09120000000'

const order = (page: Page) =>
  page.locator('[data-tile]').evaluateAll((tiles) => tiles.map((tile) => tile.dataset.tile))

test('کارت کشیده می‌شود، همان‌جا می‌ماند و با صفحه‌کلید هم جابه‌جا می‌شود', async ({ page }) => {
  await page.goto('/auth')
  const status = await page.evaluate(async (phone) => {
    await fetch('/api/csrf-token', { credentials: 'include' })
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '')
    const send = (url: string, data: object) =>
      fetch(url, {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-XSRF-TOKEN': xsrf,
        },
        body: JSON.stringify(data),
      })
    const first = await send('/api/login', { phone })
    return (await send('/api/login/verify', { code: (await first.json()).dev_code })).status
  }, MANAGER)
  expect(status).toBe(200)

  await page.goto('/dashboard')
  await expect(page.locator('[data-tile]').nth(3)).toBeVisible({ timeout: 15_000 })
  await page.waitForLoadState('networkidle')
  const before = await order(page)
  const tile = (key?: string) => page.locator(`[data-tile="${key}"]`)

  // ── ماوس: کارتِ دوم روی کارتِ سوم ──
  await tile(before[1]).scrollIntoViewIfNeeded()
  const from = (await tile(before[1]).boundingBox())!
  const to = (await tile(before[2]).boundingBox())!
  const saved = page.waitForResponse((r) => r.url().endsWith('/dashboard/preferences/order'))
  await page.mouse.move(from.x + from.width / 2, from.y + 20)
  await page.mouse.down()
  await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 12 })
  await page.mouse.up()
  expect((await saved).status()).toBe(200)

  const after = await order(page)
  expect(after).not.toEqual(before)
  expect([...after].sort()).toEqual([...before].sort())
  // رها کردن کلیک نیست: کارت پیوند است و نباید صفحه را عوض کند
  await expect(page).toHaveURL(/\/dashboard$/)

  await page.reload()
  await expect(page.locator('[data-tile]').nth(3)).toBeVisible({ timeout: 15_000 })
  expect(await order(page)).toEqual(after)

  // ── صفحه‌کلید: برگشت به جای اول ──
  const again = page.waitForResponse((r) => r.url().endsWith('/dashboard/preferences/order'))
  await tile(after[1])
    .getByRole('button', { name: /جابه‌جا کردن/ })
    .focus()
  await page.keyboard.press('ArrowDown')
  expect((await again).status()).toBe(200)
  expect(await order(page)).not.toEqual(after)
})
