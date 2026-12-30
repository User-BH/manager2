import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AccountPage } from '@/features/account/AccountPage'
import type { ManageResponse, UnitsQuote } from '@/features/account/SubscriptionSettings'
import { alertInfo } from '@/shared/lib/alert'
import type { PaymentHistoryResponse } from '@/shared/ui/plans/types'

/**
 * «تنظیماتِ اشتراک» ِ مدیر (۱۶/۳؛ سندِ مدیر، بندِ ۲): پلنِ فعلی و مانده، تمدید، ویرایشِ تعدادِ واحد و خریدِ پلنِ جدید،
 * به‌علاوه‌ی تاریخچه. قاعده و مبلغِ واقعی در سرور است (`SubscriptionSettingsTest`)؛ این‌جا فقط آنچه رابط نشان می‌دهد و
 * می‌فرستد — و این‌که هیچ مبلغی به درگاه نمی‌رود.
 */

const quotes = (unitPrice: number, units: number) =>
  [1, 2, 3, 6, 9, 12].map((months) => {
    const discount = { 1: 0, 2: 10, 3: 20, 6: 30, 9: 40, 12: 50 }[months] ?? 0
    const list = unitPrice * units * months
    return {
      months,
      listAmount: list,
      discountPercent: discount,
      amount: (list * (100 - discount)) / 100,
    }
  })

const state = vi.hoisted(() => ({
  manage: {} as ManageResponse,
  quote: {} as UnitsQuote,
  history: {} as PaymentHistoryResponse,
  requested: [] as { path: string; body?: unknown }[],
}))

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn((path: string, options?: { body?: unknown }) => {
    state.requested.push({ path, body: options?.body })
    if (path.startsWith('/subscription/history')) return Promise.resolve(state.history)
    if (path.startsWith('/subscription/units/quote')) return Promise.resolve(state.quote)
    if (path === '/subscription/units')
      return Promise.resolve({ message: 'تعداد واحدهای اشتراک ۵ شد.', units: 5 })
    return Promise.resolve(state.manage)
  }),
}))
vi.mock('@/shared/lib/alert', () => ({
  alertInfo: vi.fn(),
  alertSuccess: vi.fn(),
  alertError: vi.fn(),
  confirmAction: vi.fn(() => Promise.resolve(true)),
  toastSuccess: vi.fn(),
}))

let submitted: Record<string, FormDataEntryValue>[] = []

function renderPage(path = '/account') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>
        <AccountPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

beforeEach(() => {
  submitted = []
  state.requested = []
  vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(function (
    this: HTMLFormElement,
  ) {
    submitted.push(Object.fromEntries(new FormData(this).entries()))
  })
  vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined)
  state.manage = {
    complexName: 'مجتمع مسکونی آفتاب',
    complexType: 'residential',
    complexTypeLabel: 'مسکونی',
    canManage: true,
    checkoutEnabled: true,
    checkoutAction: '/subscription/checkout',
    pending: false,
    current: {
      planSlug: 'basic',
      tier: 'basic',
      tierLabel: 'پایه',
      active: true,
      startsAt: '۱۴۰۵/۰۹/۰۱',
      endsAt: '۱۴۰۵/۱۰/۰۱',
      paidUntil: '۱۴۰۵/۱۰/۰۱',
      daysLeft: 20,
      paidUnits: 10,
    },
    units: { current: 10, registered: 8, max: 2000 },
    renewal: {
      slug: 'basic',
      tier: 'basic',
      name: 'پایه',
      unitPrice: 50000,
      units: 10,
      quotes: quotes(50000, 10),
    },
    upgrade: {
      units: 10,
      plans: [
        {
          slug: 'plus',
          tier: 'professional',
          name: 'حرفه‌ای',
          unitPrice: 80000,
          quotes: quotes(80000, 10),
        },
        {
          slug: 'business',
          tier: 'advanced',
          name: 'پیشرفته',
          unitPrice: 100000,
          quotes: quotes(100000, 10),
        },
      ],
    },
  }
  state.quote = {
    current: 10,
    target: 20,
    registered: 8,
    direction: 'increase',
    amount: 500000,
    listAmount: 500000,
    discountPercent: 0,
    needsPayment: true,
    coverageEnds: '۱۴۰۵/۱۰/۰۱',
    days: 30,
    planLabel: 'پایه',
    complexTypeLabel: 'مسکونی',
    tiers: [1, 2, 3, 6, 9, 12].map((months, i) => ({
      months,
      percent: i * 10,
      applied: months === 1,
    })),
    periods: [
      {
        paidUnits: 10,
        addedUnits: 10,
        days: 30,
        unitPrice: 50000,
        listAmount: 500000,
        endsAt: '۱۴۰۵/۱۰/۰۱',
      },
    ],
  }
})
afterEach(() => vi.restoreAllMocks())

describe('تنظیمات اشتراک مدیر', () => {
  it('بخش «الف»: پلن فعلی، روزهای مانده و سه دکمه‌ی سند', async () => {
    renderPage()

    const current = await screen.findByRole('article', { name: 'پلن فعلی' })
    expect(current).toHaveTextContent('پلن پایه')
    expect(current).toHaveTextContent('۲۰')
    expect(current).toHaveTextContent('روز باقی‌مانده')
    expect(current).toHaveTextContent('تا ۱۴۰۵/۱۰/۰۱')
    for (const name of ['تمدید پلن فعلی', 'ویرایش تعداد واحدها', 'خرید پلن جدید']) {
      expect(screen.getByRole('button', { name })).toBeInTheDocument()
    }
    expect(screen.getByRole('heading', { level: 1, name: 'تنظیمات اشتراک' })).toBeInTheDocument()
  })

  it('بخش «ب»: تمدید ← کارت‌های مدت ← پرداخت؛ به درگاه فقط پلن و مدت، نه مبلغ', async () => {
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'تمدید پلن فعلی' }))
    expect(screen.getByRole('heading', { name: 'تمدید پلن فعلی' })).toBeInTheDocument()
    // ۱۰ واحد × ۵۰٬۰۰۰ × ۱۲ = ۶٬۰۰۰٬۰۰۰ ← ۵۰٪
    const yearly = { name: 'اشتراک ۱۲ ماهه: ۳۰,۰۰۰,۰۰۰ ریال' }
    await user.click(screen.getByRole('button', yearly))

    // کارت‌های مدت می‌روند و فقط کارت پرداخت می‌ماند؛ «تغییر مدت» برشان می‌گرداند
    expect(screen.queryByRole('button', { name: /^اشتراک .* ماهه/ })).toBeNull()
    await user.click(screen.getByRole('button', { name: 'تغییر مدت' }))
    expect(screen.queryByRole('button', { name: 'پرداخت' })).toBeNull()
    await user.click(screen.getByRole('button', yearly))
    await user.click(screen.getByRole('button', { name: 'پرداخت' }))

    expect(submitted).toHaveLength(1)
    expect(submitted[0]).toMatchObject({ purpose: 'renewal', plan: 'basic', months: '12' })
    expect(submitted[0]).not.toHaveProperty('amount')
    expect(submitted[0]).not.toHaveProperty('confirm_change')

    await user.click(screen.getByRole('button', { name: 'بازگشت' }))
    expect(screen.getByRole('article', { name: 'پلن فعلی' })).toBeInTheDocument()
  })

  it('بخش «پ»: افزایش با توضیح دقیق محاسبه و پرداخت؛ فقط تعداد جدید به درگاه', async () => {
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'ویرایش تعداد واحدها' }))
    const input = screen.getByRole('textbox', { name: /تعداد کل واحدها بعد از تغییر/ })
    await user.clear(input)
    await user.type(input, 'ده')
    await user.click(screen.getByRole('button', { name: 'محاسبه‌ی مبلغ' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('تعداد واحد را با عدد بنویسید.')

    await user.clear(input)
    await user.type(input, '۲۰')
    await user.click(screen.getByRole('button', { name: 'محاسبه‌ی مبلغ' }))

    const note = await screen.findByRole('note')
    expect(note).toHaveTextContent('۱۰ واحد از قبل دارید و پولش پرداخت شده است')
    expect(note).toHaveTextContent('۱۰ واحد جدید اضافه می‌شود')
    expect(note).toHaveTextContent('۲۰ − ۱۰ = ۱۰ واحد')
    expect(note).toHaveTextContent('۱۰ واحد × ۵۰۰,۰۰۰ ریال × ۳۰ روز ÷ ۳۰۵,۰۰۰,۰۰۰ ریال')
    expect(note).toHaveTextContent('مبلغ قابل پرداخت برای ۱۰ واحد جدید۵,۰۰۰,۰۰۰ ریال')
    expect(within(note).getByRole('list', { name: 'تخفیف هر مدت' })).toHaveTextContent(
      'بیشتر از ۲۷۰ روز: ۵۰٪',
    )
    expect(note).toHaveTextContent('تاریخ پایان اشتراک عوض نمی‌شود')
    expect(state.requested.map((r) => r.path)).toContain('/subscription/units/quote?units=20')

    await user.click(screen.getByRole('button', { name: 'پرداخت' }))
    expect(submitted).toEqual([expect.objectContaining({ purpose: 'units', units: '20' })])
    expect(submitted[0]).not.toHaveProperty('amount')
  })

  it('بخش «پ»: کاهش بدون پرداخت ثبت می‌شود و هشدار واحدهای ثبت‌شده‌ی اضافه را می‌دهد', async () => {
    const user = userEvent.setup()
    state.quote = {
      ...state.quote,
      target: 5,
      direction: 'decrease',
      amount: 0,
      listAmount: 0,
      needsPayment: false,
      coverageEnds: null,
      periods: [],
    }
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'ویرایش تعداد واحدها' }))
    const input = screen.getByRole('textbox', { name: /تعداد کل واحدها بعد از تغییر/ })
    await user.clear(input)
    await user.type(input, '5')
    await user.click(screen.getByRole('button', { name: 'محاسبه‌ی مبلغ' }))

    const note = await screen.findByRole('note')
    expect(note).toHaveTextContent('مبلغی هم بازگردانده نمی‌شود')
    expect(note).toHaveTextContent('۸ واحد در داشبورد ثبت شده است')
    expect(screen.queryByRole('button', { name: 'پرداخت' })).toBeNull()

    await user.click(screen.getByRole('button', { name: 'ثبت ۵ واحد' }))
    await waitFor(() =>
      expect(state.requested).toContainEqual({ path: '/subscription/units', body: { units: 5 } }),
    )
    expect(submitted).toHaveLength(0)
  })

  it('بخش «ت»: دو کارت دیگر (نه پلن فعلی)، متن جایگزینی سر جایش، و تأیید تغییر به درگاه', async () => {
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'خرید پلن جدید' }))
    expect(screen.getByText(/پلن فعلی و مدت باقی‌مانده‌اش از بین می‌رود/)).toBeInTheDocument()
    expect(screen.queryByRole('article', { name: 'پلن پایه' })).toBeNull()
    expect(screen.getByRole('article', { name: 'پلن حرفه‌ای' })).toBeInTheDocument()

    await user.click(
      within(screen.getByRole('article', { name: 'پلن پیشرفته' })).getByRole('button', {
        name: 'انتخاب پلن پیشرفته',
      }),
    )
    expect(screen.getByText(/پلن فعلی و مدت باقی‌مانده‌اش از بین می‌رود/)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'اشتراک ۱ ماهه: ۱۰,۰۰۰,۰۰۰ ریال' }))
    await user.click(screen.getByRole('button', { name: 'پرداخت' }))

    expect(submitted[0]).toMatchObject({ plan: 'business', months: '1', confirm_change: '1' })
    expect(submitted[0]).not.toHaveProperty('amount')
  })

  it('لینک صفحه‌ی بلورین پلن (`?view=upgrade`) مستقیم به «خرید پلن جدید» می‌آید', async () => {
    renderPage('/account?view=upgrade')

    expect(await screen.findByRole('heading', { name: 'خرید پلن جدید' })).toBeInTheDocument()
    expect(screen.getByRole('article', { name: 'پلن حرفه‌ای' })).toBeInTheDocument()
  })

  it('مدیر فرعی فقط پلن و مانده را می‌بیند؛ دکمه‌ی خرید ندارد', async () => {
    state.manage = { ...state.manage, canManage: false }
    renderPage('/account?view=upgrade')

    expect(await screen.findByRole('article', { name: 'پلن فعلی' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'خرید پلن جدید' })).toBeNull()
    expect(screen.getByRole('note')).toHaveTextContent('فقط مدیر اصلی مجتمع')
  })

  it('پرداخت افزایش واحدی که اعمال نشد: نه «مجتمع ساخته نشد» و نه «مبلغی کسر نشد»', async () => {
    renderPage('/account?checkout=review&kind=units')

    await waitFor(() => expect(alertInfo).toHaveBeenCalledTimes(1))
    expect(alertInfo).toHaveBeenCalledWith(
      'پرداخت تأیید شد ولی واحدی افزوده نشد.',
      expect.stringContaining('دوباره پرداخت نکنید'),
    )
  })

  it('«تاریخچه‌ی پرداخت‌ها» نوع خرید و تعداد واحد را دارد و صفحه‌بندی دارد', async () => {
    const user = userEvent.setup()
    state.history = {
      data: [
        {
          id: 'subscription-2',
          planLabel: 'پایه',
          tierLabel: 'پایه',
          complexTypeLabel: 'مسکونی',
          complexName: 'مجتمع مسکونی آفتاب',
          kindLabel: 'افزایش تعداد واحد',
          units: 20,
          months: 0,
          amountLabel: '۵۰۰,۰۰۰',
          date: '۲۵ آذر ۱۴۰۵',
          time: '14:35',
          status: 'applied',
          statusLabel: 'اعمال شد',
          trackingCode: '1',
        },
        {
          id: 'subscription-1',
          planLabel: 'حرفه‌ای',
          tierLabel: 'حرفه‌ای',
          complexTypeLabel: 'مسکونی',
          complexName: 'مجتمع مسکونی آفتاب',
          months: 3,
          amountLabel: '۳,۵۰۰,۰۰۰',
          date: '۲۵ مهر ۱۴۰۵',
          time: '14:35',
          status: 'active',
          statusLabel: 'موفق',
          trackingCode: '1',
        },
      ],
      meta: { currentPage: 1, lastPage: 2, total: 16 },
    }
    renderPage('/account/history')

    expect(
      await screen.findByRole('heading', { level: 1, name: 'تاریخچه پرداخت‌ها' }),
    ).toBeInTheDocument()
    expect(await screen.findByText('افزایش تعداد واحد · پایه — ۲۰ واحد')).toBeInTheDocument()
    expect(screen.getByText('حرفه‌ای — ۳ ماهه')).toBeInTheDocument()
    expect(screen.getByText(/۲۵ مهر ۱۴۰۵ ساعت 14:35/)).toBeInTheDocument()
    expect(screen.getByText('اعمال شد')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /بعدی/ }))
    await waitFor(() =>
      expect(state.requested.map((r) => r.path)).toContain('/subscription/history?page=2'),
    )
  })
})
