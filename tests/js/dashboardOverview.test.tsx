import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { DashboardPage } from '@/features/dashboard/DashboardPage'
import { api } from '@/shared/lib/api'

/** کارت‌های نمای کلی (۱۴/۱۱؛ سندِ مدیر ۳.۴، سندِ واحد ۹) و چینشِ خودِ کاربر (۱۶/۵) */

vi.mock('@/shared/lib/api', () => ({ api: vi.fn(), ApiError: class extends Error {} }))

function show() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <DashboardPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

/** `/dashboard` ِ مدیر با همان کلیدهایی که کارت دارد، مگر آزمون چینشِ دیگری بدهد */
function serve(
  data: Record<string, unknown>,
  cards: ({ key: string } & Record<string, unknown>)[] | Error,
) {
  vi.mocked(api).mockImplementation((path: string) => {
    if (path === '/dashboard/overview')
      return cards instanceof Error
        ? Promise.reject(cards)
        : Promise.resolve({ locked: false, cards })
    return Promise.resolve({
      type: 'admin',
      periodLabel: 'دی',
      currency: 'تومان',
      income: null,
      expense: null,
      totalDebt: null,
      statusCounts: null,
      trend: null,
      debtors: null,
      widgets: cards instanceof Error ? ['bills'] : cards.map((card) => card.key),
      ...data,
    })
  })
}

const base = { to: null, message: null, lines: [], items: [] }

describe('کارت‌های نمای کلی', () => {
  beforeEach(() => vi.mocked(api).mockReset())

  it('هر حالتِ کارت متنِ سرور را نشان می‌دهد و بی مجوز پیوند ندارد', async () => {
    serve({}, [
      {
        ...base,
        key: 'payments',
        title: 'بررسی پرداخت‌ها',
        state: 'ready',
        to: '/payments',
        lines: [{ label: 'در انتظارِ بررسی', value: '۳' }],
      },
      { ...base, key: 'sms', title: 'پیامک', state: 'denied', message: 'دسترسی ندارید' },
      {
        ...base,
        key: 'fund',
        title: 'صندوق',
        state: 'plan',
        to: '/account',
        message: 'در پلن نیست',
      },
      {
        ...base,
        key: 'info',
        title: 'اطلاعات',
        state: 'setup',
        to: '/settings',
        message: 'ناقص است',
      },
      { ...base, key: 'bills', title: 'قبوض', state: 'failed', message: 'بارگذاری نشد' },
    ])
    show()

    const payments = await screen.findByRole('link', { name: 'بررسی پرداخت‌ها' })
    expect(payments.getAttribute('href')).toBe('/payments')
    expect(screen.getByText('۳')).toBeTruthy()

    const denied = screen.getByText('پیامک').closest('article') as HTMLElement
    expect(within(denied).getByText('دسترسی ندارید')).toBeTruthy()
    expect(within(denied).queryByRole('link')).toBeNull()

    const failed = screen.getByText('قبوض').closest('article') as HTMLElement
    expect(failed.getAttribute('data-state')).toBe('failed')
    expect(failed.textContent).not.toContain('۰')
    expect(screen.getByRole('link', { name: 'صندوق' }).getAttribute('href')).toBe('/account')
  })

  it('پیوندِ ردیف و آیتم جدا از پیوندِ کارت است و نمودار از سرور می‌آید', async () => {
    serve({}, [
      {
        ...base,
        key: 'incidents',
        title: 'حوادث',
        state: 'ready',
        to: '/incidents',
        lines: [{ label: 'جدید', value: '۱', to: '/incidents?status=registered' }],
        items: [{ title: 'نشتی', meta: 'ثبت‌شده', to: '/incidents/9' }],
        bars: [{ label: 'هزینه', value: 10, tone: 'warning' }],
      },
    ])
    show()

    expect((await screen.findByRole('link', { name: 'جدید' })).getAttribute('href')).toBe(
      '/incidents?status=registered',
    )
    expect(screen.getByRole('link', { name: 'نشتی' }).getAttribute('href')).toBe('/incidents/9')
  })

  it('خطای کارت‌ها صفر نمی‌شود و بقیه‌ی داشبورد را نمی‌برد', async () => {
    serve({ widgets: ['bills', 'debtors'], debtors: [] }, new Error('خطا'))
    show()
    expect(await screen.findByRole('button', { name: /تلاش/ })).toBeTruthy()
    expect(screen.getByText('بدهکاران')).toBeInTheDocument()
  })

  it('واحدِ ناقص راهِ تکمیل را می‌بیند', async () => {
    serve(
      {
        type: 'resident',
        unitCount: 0,
        totalDebt: 0,
        units: [],
        informationCompleted: false,
        informationPercent: 0,
        informationMissing: ['متراژ'],
        widgets: [],
      },
      [],
    )
    show()
    expect((await screen.findByRole('link', { name: /تکمیل/ })).getAttribute('href')).toBe(
      '/my-unit',
    )
    expect(screen.getByText(/متراژ/)).toBeInTheDocument()
  })
})

describe('چینشِ داشبورد (۱۶/۵)', () => {
  beforeEach(() => vi.mocked(api).mockReset())

  it('نماها به ترتیبِ کاربرند؛ نمای پنهان و کارتی که سرور نداده جایی نمی‌گیرد', async () => {
    serve(
      {
        widgets: ['services', 'finance-summary', 'bills', 'debtors', 'polls'],
        totalDebt: 5,
        debtors: [],
      },
      [
        { ...base, key: 'bills', title: 'قبوض', state: 'ready' },
        { ...base, key: 'services', title: 'سرویس‌ها', state: 'ready' },
        { ...base, key: 'sms', title: 'پیامک', state: 'ready' },
      ],
    )
    const { container } = show()

    await screen.findByText('سرویس‌ها')
    const text = container.textContent ?? ''
    const places = ['سرویس‌ها', 'بدهی کل ساکنین', 'قبوض', 'بدهکاران'].map((t) => text.indexOf(t))
    expect(places.every((place) => place >= 0)).toBe(true)
    expect(places).toEqual([...places].sort((x, y) => x - y))
    expect(text).not.toContain('پیامک')
    expect(text).not.toContain('درآمد این ماه')
  })

  it('همه پنهان: راهِ برگرداندن گفته می‌شود', async () => {
    serve({ widgets: [] }, [])
    show()
    expect(await screen.findByText(/تنظیمات داشبورد/)).toBeInTheDocument()
  })
})
