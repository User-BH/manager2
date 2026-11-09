import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, within } from '@testing-library/react'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { DashboardExplainer, DashboardPreviews } from '@/features/registrant/DashboardIntro'
import { PlanSummary } from '@/features/registrant/PlanSummary'
import { api } from '@/shared/lib/api'
import type { PlanCard } from '@/shared/ui/plans/types'

/** معرفیِ داشبوردها و کارت‌های پلن در داشبوردِ اولیه (۱۴/۱۰؛ سندِ اولیه ۵ تا ۷) */

vi.mock('@/shared/lib/api', () => ({ api: vi.fn(), ApiError: class extends Error {} }))

function wrap(node: ReactNode) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>{node}</MemoryRouter>
    </QueryClientProvider>,
  )
}

function plan(overrides: Partial<PlanCard>): PlanCard {
  return {
    slug: 'basic-res',
    name: 'پایه‌ی مسکونی',
    description: 'توضیحِ کاتالوگ',
    tagline: 'مدیریت ضروری مجتمع',
    badge: null,
    tier: 'basic',
    tierLabel: 'پایه',
    complexType: 'residential',
    capabilities: ['دفترچه تلفن'],
    upcoming: [],
    features: [],
    includesEverything: false,
    prices: [{ months: 1, price: 100000, priceLabel: '۱۰۰٬۰۰۰' }],
    isCurrent: false,
    ...overrides,
  }
}

describe('پیش‌نمایشِ داشبوردها', () => {
  it('هر دو پیش‌نمایش ابعادِ ثابت و متنِ جایگزین دارند و کیفِ پول وعده داده نمی‌شود', () => {
    const { container } = wrap(<DashboardPreviews />)

    const images = screen.getAllByRole('img')
    expect(images.map((image) => image.getAttribute('src'))).toEqual([
      '/images/tour/preview-manager.webp',
      '/images/tour/preview-unit.webp',
    ])
    for (const image of images) {
      expect(image.getAttribute('width')).toBe('960')
      expect(image.getAttribute('height')).toBe('540')
      expect(image.getAttribute('alt')).toContain('داده‌ی نمایشی')
    }
    expect(screen.getByRole('list', { name: 'امکاناتِ داشبوردِ مدیر' })).toBeTruthy()
    expect(screen.getByRole('list', { name: 'امکاناتِ داشبوردِ واحد' })).toBeTruthy()
    expect(container.textContent).not.toContain('کیف')
  })
})

describe('کارت‌های توضیح', () => {
  it('پیش از انتخاب محتوایی نیست؛ انتخاب جایگزین می‌کند و کارتِ دیگر انتخاب‌شدنی می‌ماند', () => {
    wrap(<DashboardExplainer />)
    const manager = screen.getByRole('button', { name: 'مشاهده توضیحات داشبوردِ مدیر' })
    const unit = screen.getByRole('button', { name: 'مشاهده توضیحات داشبوردِ واحد' })

    expect(screen.queryByRole('list', { name: 'کاربردهای داشبوردِ مدیر' })).toBeNull()
    expect(manager.getAttribute('aria-pressed')).toBe('false')

    fireEvent.click(manager)
    expect(screen.getByRole('list', { name: 'کاربردهای داشبوردِ مدیر' })).toBeTruthy()
    expect(manager.getAttribute('aria-pressed')).toBe('true')
    expect(screen.getByRole('link', { name: /پلن‌ها و ساختِ مجتمع/ })).toBeTruthy()

    fireEvent.click(unit)
    expect(screen.queryByRole('list', { name: 'کاربردهای داشبوردِ مدیر' })).toBeNull()
    expect(screen.getByRole('list', { name: 'کاربردهای داشبوردِ واحد' })).toBeTruthy()
    expect(manager.getAttribute('aria-pressed')).toBe('false')
    expect(unit.getAttribute('aria-pressed')).toBe('true')
    // واحد اشتراک نمی‌خرد؛ پیوندِ خرید در توضیحش نیست
    expect(screen.queryByRole('link', { name: /پلن‌ها و ساختِ مجتمع/ })).toBeNull()

    // بازگشت هم بی‌مانع است و درخواستِ شبکه‌ای نمی‌زند
    fireEvent.click(manager)
    expect(screen.getByRole('list', { name: 'کاربردهای داشبوردِ مدیر' })).toBeTruthy()
    expect(api).not.toHaveBeenCalled()
  })
})

describe('کارت‌های پلن', () => {
  beforeEach(() => vi.mocked(api).mockReset())

  it('متن و قیمت از کاتالوگ است؛ «به‌زودی» فعال نشان داده نمی‌شود و پیوند پلن را می‌برد', async () => {
    vi.mocked(api).mockResolvedValue({
      catalog: {
        residential: [
          plan({ badge: 'پرفروش', upcoming: ['قابلیتِ آینده'], features: ['متنِ آزادِ قدیمی'] }),
          plan({ slug: 'no-price', tierLabel: 'بی‌قیمت', tier: 'advanced', prices: [] }),
        ],
        commercial: [plan({ slug: 'basic-com', name: 'پایه‌ی تجاری', complexType: 'commercial' })],
      },
    })
    wrap(<PlanSummary />)

    const heading = await screen.findByRole('heading', { name: 'پایه — مدیریت ضروری مجتمع' })
    const card = heading.closest('article') as HTMLElement
    expect(within(card).getByText('پرفروش')).toBeTruthy()
    expect(within(card).getByText('توضیحِ کاتالوگ')).toBeTruthy()
    expect(within(card).getByText('۱۰۰٬۰۰۰')).toBeTruthy()

    const active = within(card).getByRole('list', { name: 'امکاناتِ پلنِ پایه' })
    expect(active.textContent).toContain('دفترچه تلفن')
    expect(active.textContent).not.toContain('قابلیتِ آینده')
    expect(active.textContent).not.toContain('متنِ آزادِ قدیمی')
    expect(within(card).getByRole('list', { name: 'به‌زودی در همین پلن' }).textContent).toContain(
      'قابلیتِ آینده (به‌زودی)',
    )

    expect(within(card).getByRole('link', { name: 'خریدِ پلنِ پایه' }).getAttribute('href')).toBe(
      '/create-complex?type=residential&plan=basic-res',
    )

    // پلنِ بی‌قیمت قابلِ خرید نیست
    expect(screen.queryByText(/^بی‌قیمت/)).toBeNull()

    // نوعِ دیگر بی‌بارگذاری و بی درخواستِ تازه
    fireEvent.click(screen.getByRole('button', { name: 'تجاری' }))
    expect(screen.getByText('پایه‌ی تجاری')).toBeTruthy()
    expect(screen.queryByText('پایه‌ی مسکونی')).toBeNull()
    expect(api).toHaveBeenCalledTimes(1)
  })

  it('کاتالوگِ خالی بخشِ خالی نمی‌سازد و خطا راهِ تلاشِ دوباره دارد', async () => {
    vi.mocked(api).mockResolvedValueOnce({ catalog: {} })
    const { container, unmount } = wrap(<PlanSummary />)
    await vi.waitFor(() => expect(api).toHaveBeenCalled())
    await vi.waitFor(() => expect(container.querySelector('section')).toBeNull())
    unmount()

    vi.mocked(api).mockRejectedValueOnce(new Error('خطا'))
    wrap(<PlanSummary />)
    expect(await screen.findByRole('button', { name: /تلاش/ })).toBeTruthy()
  })
})
