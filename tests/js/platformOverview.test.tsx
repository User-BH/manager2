import { screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PlatformOverviewPanel } from '@/features/system/panel/PlatformOverviewPanel'
import { renderWithQuery } from './helpers/renderWithQuery'

/** چینشِ نمای کلیِ سوپر ادمین (۱۶/۱۲؛ سند: «امکان تنظیمات و چینش آیتم داشبورد») */

const api = vi.hoisted(() => vi.fn())
vi.mock('@/shared/lib/api', async (original) => ({ ...(await original()), api }))

const card = (key: string, label: string) => ({
  key,
  label,
  value: 3,
  money: false,
  definition: `تعریفِ ${label}`,
  link: '/system/stats',
})

beforeEach(() => {
  api.mockReset()
})

describe('نمای کلیِ سوپر ادمین', () => {
  it('ترتیبِ کارت‌ها و جای فهرستِ مجتمع‌ها همان است که سرور از تنظیمات داده', async () => {
    api.mockResolvedValue({
      rangeLabel: '۳۰ روز',
      widgets: ['errors', 'complexes', 'users_total'],
      cards: [card('users_total', 'کلِ کاربران'), card('errors', 'خطا در بازه')],
      complexes: [{ id: 7, name: 'مجتمع نسترن', units: 12, users: 20 }],
    })
    const { container } = renderWithQuery(<PlatformOverviewPanel />)

    expect((await screen.findByRole('link', { name: /مجتمع نسترن/ })).getAttribute('href')).toBe(
      '/system/complexes/7',
    )
    const text = container.textContent ?? ''
    const places = ['خطا در بازه', 'مجتمع نسترن', 'کلِ کاربران'].map((t) => text.indexOf(t))
    expect(places).toEqual([...places].sort((x, y) => x - y))
    expect(places[0]).toBeGreaterThan(-1)
  })

  it('اگر همه پنهان باشند، راهِ برگرداندنشان گفته می‌شود', async () => {
    api.mockResolvedValue({ rangeLabel: '۳۰ روز', widgets: [], cards: [], complexes: [] })
    renderWithQuery(<PlatformOverviewPanel />)
    expect(await screen.findByText('همه‌ی نماهای داشبورد پنهان‌اند.')).toBeTruthy()
  })
})
