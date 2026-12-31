import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PricingPage, PurchasesPage } from '@/features/system/billing/pages'
import { ApiError } from '@/shared/lib/apiError'
import { renderWithQuery } from './helpers/renderWithQuery'

/** «تنظیمات حساب» و «خریدها» ِ سوپر ادمین (۱۶/۱۲) */

const api = vi.hoisted(() => vi.fn())
const alerts = vi.hoisted(() => ({
  alertError: vi.fn(),
  toastSuccess: vi.fn(),
  confirmAction: vi.fn(),
  promptText: vi.fn(),
}))
vi.mock('@/shared/lib/api', async (original) => ({ ...(await original()), api }))
vi.mock('@/shared/lib/alert', () => alerts)

const pricing = {
  version: 'v1',
  types: [
    {
      type: 'residential',
      label: 'مسکونی',
      plans: [
        { tier: 'basic', label: 'پایه', unitPrice: 50000 },
        { tier: 'advanced', label: 'پیشرفته', unitPrice: 100000 },
      ],
    },
    {
      type: 'commercial',
      label: 'تجاری',
      plans: [{ tier: 'basic', label: 'پایه', unitPrice: 100000 }],
    },
  ],
  discounts: [
    { months: 1, percent: 0 },
    { months: 12, percent: 50 },
  ],
  limits: { minPrice: 1000, maxPrice: 1000000, maxPercent: 95 },
}

const row = (id: string, extra: object = {}) => ({
  id,
  buyerName: 'سارا کاظمی',
  buyerPhone: '09125550001',
  complexName: 'مجتمع نسترن',
  complexTypeLabel: 'مسکونی',
  kindLabel: 'تمدید',
  planLabel: 'حرفه‌ای',
  units: 40,
  months: 6,
  listAmountLabel: '۱۹٬۲۰۰٬۰۰۰',
  discountPercent: 30,
  discountLabel: '۵٬۷۶۰٬۰۰۰',
  amountLabel: '۱۳٬۴۴۰٬۰۰۰',
  date: '۱۴۰۵/۰۹/۱۹',
  time: '۰۹:۳۵',
  transactionId: 'TRK-77',
  state: 'paid',
  stateLabel: 'موفق',
  receiptUrl: null,
  ...extra,
})

const overview = {
  year: 1405,
  years: [1405, 1404],
  currentPeriod: '1405-10',
  months: [
    { period: '1405-09', label: 'آذر', count: 1, total: 1000, totalLabel: '۱٬۰۰۰' },
    { period: '1405-10', label: 'دی', count: 0, total: 0, totalLabel: '۰' },
  ],
  count: 1,
  totalLabel: '۱٬۰۰۰',
  kinds: [{ value: 'renewal', label: 'تمدید' }],
  states: [{ value: 'paid', label: 'موفق' }],
  attention: [] as object[],
}

const calls = (part: string) =>
  api.mock.calls.map(([path]) => String(path)).filter((path) => path.includes(part))

beforeEach(() => {
  api.mockReset()
  Object.values(alerts).forEach((mock) => mock.mockReset())
})

describe('تنظیمات حساب', () => {
  const serve = (put: () => Promise<unknown>) =>
    api.mockImplementation((path: string, init?: { method?: string }) => {
      if (path === '/system/pricing') return init?.method ? put() : Promise.resolve(pricing)
      if (path.startsWith('/system/complexes'))
        return Promise.resolve({ data: [], meta: { currentPage: 1, lastPage: 1, total: 0 } })
      return Promise.resolve({ plans: [] })
    })

  it('هر دوازده عدد را با نسخه‌ی دیده‌شده می‌فرستد؛ رقم فارسی و جداکننده هم پذیرفته می‌شود', async () => {
    serve(() => Promise.resolve({ ...pricing, version: 'v2', message: 'ذخیره شد' }))
    renderWithQuery(<PricingPage />)

    const residential = (await screen.findByText('قیمت هر واحد — مسکونی')).closest('section')!
    fireEvent.change(within(residential).getByLabelText('پایه'), { target: { value: '۵۵۰٬۰۰۰' } })
    expect(await within(residential).findByText('۵۵۰,۰۰۰ ریال')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('۱۲ ماهه'), { target: { value: '۴۵' } })
    fireEvent.click(screen.getByRole('button', { name: 'ذخیره‌ی قیمت‌ها' }))

    await waitFor(() => expect(alerts.toastSuccess).toHaveBeenCalledWith('ذخیره شد'))
    const put = api.mock.calls.find(([, init]) => (init as { method?: string })?.method === 'PUT')
    expect((put?.[1] as { body: unknown }).body).toEqual({
      version: 'v1',
      prices: { residential: { basic: 55000, advanced: 100000 }, commercial: { basic: 100000 } },
      discounts: { '1': 0, '12': 45 },
    })
  })

  it('عدد نادرست قبل از فرستادن گفته می‌شود و دکمه تا تغییر خاموش است', async () => {
    serve(() => Promise.reject(new Error('نباید فرستاده شود')))
    renderWithQuery(<PricingPage />)

    const save = await screen.findByRole('button', { name: 'ذخیره‌ی قیمت‌ها' })
    expect(save).toHaveProperty('disabled', true)
    fireEvent.change(screen.getByLabelText('۱ ماهه'), { target: { value: '100' } })
    await waitFor(() => expect(save).toHaveProperty('disabled', false))
    fireEvent.click(save)

    expect(await screen.findByText('عدد صحیح از ۰ تا ۹۵')).toBeTruthy()
    expect(api.mock.calls.every(([, init]) => !(init as { method?: string }).method)).toBe(true)
  })

  it('خطای سرور زیر همان فیلد می‌نشیند و نسخه‌ی کهنه صفحه را جدید می‌کند', async () => {
    let reply = () =>
      Promise.reject(new ApiError('نادرست', 422, { 'discounts.12': ['تخفیف زیاد است'] }))
    serve(() => reply())
    renderWithQuery(<PricingPage />)

    fireEvent.change(await screen.findByLabelText('۱۲ ماهه'), { target: { value: '60' } })
    fireEvent.click(screen.getByRole('button', { name: 'ذخیره‌ی قیمت‌ها' }))
    expect(await screen.findByText('تخفیف زیاد است')).toBeTruthy()

    const stale = new ApiError('عوض شده', 409)
    stale.code = 'pricing.stale'
    reply = () => Promise.reject(stale)
    const reads = calls('/system/pricing').length
    fireEvent.change(screen.getByLabelText('۱۲ ماهه'), { target: { value: '61' } })
    fireEvent.click(screen.getByRole('button', { name: 'ذخیره‌ی قیمت‌ها' }))
    await waitFor(() => expect(alerts.alertError).toHaveBeenCalled())
    await waitFor(() => expect(calls('/system/pricing').length).toBe(reads + 2))
  })
})

describe('خریدها', () => {
  const serve = (attention: object[] = []) =>
    api.mockImplementation((path: string) => {
      if (path.startsWith('/system/purchases/overview'))
        return Promise.resolve({ ...overview, attention })
      if (path.startsWith('/system/purchases'))
        return Promise.resolve({
          periodLabel: path.includes('1405-09') ? 'آذر ۱۴۰۵' : 'دی ۱۴۰۵',
          summary: { count: 1, totalLabel: '۱۳٬۴۴۰٬۰۰۰', discountLabel: '۵٬۷۶۰٬۰۰۰' },
          data: [row('subscription-1')],
          meta: { currentPage: 1, lastPage: 2, total: 21 },
        })
      return Promise.resolve({})
    })

  it('از ماه جاری شروع می‌کند و با انتخاب هر ماه یا کل سال همان بازه را می‌خواند', async () => {
    serve()
    renderWithQuery(<PurchasesPage />)

    expect(await screen.findByText('جمع خرید دی ۱۴۰۵')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /آذر/ }))
    expect(await screen.findByText('جمع خرید آذر ۱۴۰۵')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /کل سال/ }))
    await waitFor(() => expect(calls('period=1405&').length).toBe(1))
  })

  it('همه‌ی ستون‌های سند را نشان می‌دهد و هیچ دکمه‌ی پاک‌کردن ندارد', async () => {
    serve()
    renderWithQuery(<PurchasesPage />)

    const item = (await screen.findByText('تمدید · مجتمع نسترن')).closest('li')!
    for (const text of [
      'سارا کاظمی · 09125550001',
      'مسکونی',
      'حرفه‌ای',
      '۴۰',
      '۶ ماه',
      '۱۹٬۲۰۰٬۰۰۰ ریال',
      '۳۰٪ (۵٬۷۶۰٬۰۰۰ ریال)',
      '۱۳٬۴۴۰٬۰۰۰ ریال',
      '۱۴۰۵/۰۹/۱۹ · ۰۹:۳۵',
      'TRK-77',
      'موفق',
    ])
      expect(within(item).getByText(text)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /حذف|پاک/ })).toBeNull()
  })

  it('فیلتر از صفحه‌ی اول شروع می‌شود', async () => {
    serve()
    renderWithQuery(<PurchasesPage />)

    fireEvent.click(await screen.findByRole('button', { name: 'بعدی' }))
    await waitFor(() => expect(calls('page=2').length).toBe(1))
    fireEvent.change(screen.getByLabelText('نوع خرید'), { target: { value: 'renewal' } })
    await waitFor(() => expect(calls('page=1&kind=renewal').length).toBe(1))
  })

  it('پول بی‌نتیجه بالای صفحه است و بازپرداختش با مرجع بانکی ثبت می‌شود', async () => {
    serve([
      {
        id: 'abc',
        refundable: true,
        problem: 'پرداخت شد ولی مجتمع ساخته نشد',
        title: 'مجتمع جدید · پایه',
        buyerName: 'سارا',
        buyerPhone: null,
        amountLabel: '۷۰٬۰۰۰',
        transactionId: 'T1',
        reason: null,
        at: '۱۴۰۵/۱۰/۰۱ ۱۰:۰۰',
      },
    ])
    alerts.promptText.mockResolvedValue('BANK-9')
    renderWithQuery(<PurchasesPage />)

    fireEvent.click(await screen.findByRole('button', { name: 'ثبت بازپرداخت' }))
    await waitFor(() =>
      expect(api).toHaveBeenCalledWith('/system/checkouts/abc/refund', {
        method: 'POST',
        body: { reference: 'BANK-9' },
      }),
    )
  })
})
