import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
// @ts-expect-error اسکریپتِ ساده‌ی نود، بی نوع
import { buildIndex } from '../../scripts/assistant-index.mjs'

/**
 * دستیار نامِ دکمه‌ها، فیلدها و ستون‌ها را از `resources/assistant/ui.json` می‌گوید («جزئیات ۵»، بندِ ۱۵). هر صفحه‌ای که عوض شود این
 * فهرست هم باید تازه شود: `npm run assistant:index`.
 */
describe('فهرستِ رابط برای دستیار', () => {
  it('با رابطِ امروز یکی است', () => {
    const saved = readFileSync(resolve(__dirname, '../../resources/assistant/ui.json'), 'utf8')
    expect(buildIndex() === saved, 'کهنه است؛ npm run assistant:index را بزنید').toBe(true)
  }, 60_000)
})
