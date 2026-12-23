import { readFileSync } from 'node:fs'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { DashboardSettingsPage } from '@/features/information/pages'
import { api } from '@/shared/lib/api'
import { surfaceTheme } from '@/shared/stores/authStore'

/** «تنظیمات داشبورد» (مرحلهٔ ۱۶ · فاز ۵): چینش، تمِ چهار سطح، و خواناییِ هر رنگ */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn(),
  setCsrfToken: vi.fn(),
  ApiError: class extends Error {},
}))
vi.mock('@/shared/lib/alert', () => ({ toastSuccess: vi.fn(), alertError: vi.fn() }))

const theme = { accent: 'sakena', background: 'plain' }
const themes = { dashboard: theme, calendar: theme, messenger: theme, assistant: theme }
const preferences = {
  widgets: [
    { key: 'bills', label: 'قبوض', visible: true },
    { key: 'services', label: 'سرویس‌ها', visible: true },
    { key: 'sms', label: 'پیامک', visible: false },
  ],
  themes,
  surfaces: [
    { key: 'dashboard', label: 'کل داشبورد' },
    { key: 'calendar', label: 'تقویم' },
    { key: 'messenger', label: 'پیام‌رسان' },
    { key: 'assistant', label: 'دستیار هوش مصنوعی' },
  ],
  accents: [
    { key: 'sakena', label: 'سبز ساکنا' },
    { key: 'ocean', label: 'آبی اقیانوس' },
  ],
  backgrounds: [
    { key: 'plain', label: 'ساده' },
    { key: 'tinted', label: 'هم‌رنگ تم' },
  ],
}

describe('صفحه‌ی تنظیمات داشبورد', () => {
  beforeEach(() => vi.mocked(api).mockReset().mockResolvedValue(preferences))

  it('ترتیب، دیده‌شدن و تمِ هر سطح جدا ذخیره می‌شود', async () => {
    const user = userEvent.setup()
    render(
      <QueryClientProvider
        client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
      >
        <MemoryRouter>
          <DashboardSettingsPage />
        </MemoryRouter>
      </QueryClientProvider>,
    )

    expect(await screen.findByRole('button', { name: 'بالا بردن قبوض' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'پایین بردن پیامک' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'بالا بردن سرویس‌ها' }))
    await user.click(screen.getByLabelText('قبوض'))
    const calendar = screen.getByRole('group', { name: 'تقویم' })
    await user.click(within(calendar).getByRole('radio', { name: 'آبی اقیانوس' }))
    await user.click(within(calendar).getByRole('radio', { name: 'هم‌رنگ تم' }))
    // پیش‌نمایش پیش از ذخیره
    expect(calendar).toHaveAttribute('data-accent', 'ocean')
    await user.click(screen.getByRole('button', { name: 'ذخیره تنظیمات' }))

    await waitFor(() =>
      expect(api).toHaveBeenCalledWith('/dashboard/preferences', {
        method: 'PUT',
        body: {
          widgets: [
            { key: 'services', visible: true },
            { key: 'bills', visible: false },
            { key: 'sms', visible: false },
          ],
          themes: { ...themes, calendar: { accent: 'ocean', background: 'tinted' } },
        },
      }),
    )
  })

  it('تقویم و پیام‌رسان تمِ خودشان را دارند و بقیه‌ی صفحه‌ها تمِ داشبورد', () => {
    const all = {
      ...themes,
      calendar: { accent: 'rose', background: 'tinted' },
      messenger: { accent: 'ocean', background: 'plain' },
    }
    expect(surfaceTheme(all, '/calendar/history')).toEqual({
      'data-accent': 'rose',
      'data-backdrop': 'tinted',
    })
    expect(surfaceTheme(all, '/messenger/4')).toEqual({
      'data-accent': 'ocean',
      'data-backdrop': 'plain',
    })
    expect(surfaceTheme(all, '/bills')).toEqual({
      'data-accent': 'sakena',
      'data-backdrop': 'plain',
    })
    expect(surfaceTheme(undefined, '/bills')).toEqual({})
  })
})

/** oklch ← sRGB ِ خطی (ماتریس‌های استانداردِ Oklab) */
function luminance(l: number, c: number, h: number): { y: number; inGamut: boolean } {
  const a = c * Math.cos((h * Math.PI) / 180)
  const b = c * Math.sin((h * Math.PI) / 180)
  const [L, M, S] = [
    l + 0.3963377774 * a + 0.2158037573 * b,
    l - 0.1055613458 * a - 0.0638541728 * b,
    l - 0.0894841775 * a - 1.291485548 * b,
  ].map((v) => v ** 3)
  const rgb = [
    4.0767416621 * L - 3.3077115913 * M + 0.2309699292 * S,
    -1.2684380046 * L + 2.6097574011 * M - 0.3413193965 * S,
    -0.0041960863 * L - 0.7034186147 * M + 1.707614701 * S,
  ]
  const [r, g, bl] = rgb.map((v) => Math.min(1, Math.max(0, v)))
  return {
    y: 0.2126 * r + 0.7152 * g + 0.0722 * bl,
    inGamut: rgb.every((v) => v > -0.02 && v < 1.02),
  }
}

describe('رنگ‌های تم', () => {
  const css = readFileSync('resources/css/app.css', 'utf8')
  const php = readFileSync('app/Support/Dashboard/DashboardThemes.php', 'utf8')
  const block = php.slice(php.indexOf('const ACCENTS'), php.indexOf('const BACKGROUNDS'))
  const accents = [...block.matchAll(/'([a-z]+)' => /g)]
    .map((m) => m[1])
    .filter((k) => k !== 'sakena')

  it('هر رنگِ سرور در CSS هست و متنِ سفید رویش دستِ‌کم ۴٫۵ به ۱ تضاد دارد', () => {
    expect(accents.length).toBe(7)
    const lightness = Number(/--color-brand-500: oklch\(([\d.]+)/.exec(css)?.[1])
    for (const key of accents) {
      const rule = new RegExp(
        `\\[data-accent='${key}'\\] \\{\\s*--accent-h: ([\\d.]+);\\s*--accent-c: ([\\d.]+);`,
      ).exec(css)
      expect(rule, key).not.toBeNull()
      const { y, inGamut } = luminance(lightness, Number(rule![2]), Number(rule![1]))
      expect(1.05 / (y + 0.05), key).toBeGreaterThanOrEqual(4.5)
      expect(inGamut, `${key}: بیرون از sRGB، مرورگر رنگِ دیگری نشان می‌دهد`).toBe(true)
    }
  })
})
