import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { formatMoney } from '@/shared/lib/format'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * هزینه‌ها، درآمدها و اجاره‌بها (مرحلهٔ ۱۶ · فاز ۹). مرزِ دفترها، مبلغ و «هر ماه یک اجاره» در سرور سنجیده می‌شود
 * (`LedgerTest`، `RentTest`)؛ این‌جا این‌که رابط دفترِ درست را صدا می‌زند و چه چیزی می‌فرستد.
 */
const calls = vi.hoisted((): { path: string; init?: { method?: string; body?: unknown } }[] => [])
const routes = vi.hoisted((): { map: Record<string, unknown> } => ({ map: {} }))
const entitlements = vi.hoisted(() => ({ list: ['expenses', 'incomes', 'reports'] }))
const confirmAction = vi.hoisted(() => vi.fn(() => Promise.resolve(true)))
const promptText = vi.hoisted(() => vi.fn(() => Promise.resolve<string | null>('تکراری بود')))

vi.mock('@/shared/lib/api', () => ({
  ApiError: class ApiError extends Error {},
  api: vi.fn((path: string, init?: { method?: string; body?: unknown }) => {
    calls.push({ path, init })
    const key = Object.keys(routes.map)
      .filter((k) => path.startsWith(k))
      .sort((a, b) => b.length - a.length)[0]
    return Promise.resolve(key ? routes.map[key] : { message: 'شد' })
  }),
}))
vi.mock('@/shared/lib/alert', () => ({
  alertInfo: vi.fn(() => Promise.resolve()),
  alertError: vi.fn(),
  toastSuccess: vi.fn(),
  confirmAction,
  promptText,
}))
vi.mock('@/shared/layout/DashboardGuards', () => ({
  useEntitlement: (key: string) => entitlements.list.includes(key),
  UpgradeNotice: ({ label }: { label: string }) => <p>قفل: {label}</p>,
}))

const { ExpensesPage, MyIncomesPage } = await import('@/features/billing/ledger/LedgerPage')
const { dayShares, daysBetween } = await import('@/features/billing/ledger/ledgerData')
const { TypeDonut, MonthBars } = await import('@/shared/ui/MoneyCharts')
const { RentIssueFormPage } = await import('@/features/billing/rent/RentIssuePage')
const { RentAmountsPage } = await import('@/features/billing/rent/RentAmountsPage')
const { RentEditPage } = await import('@/features/billing/rent/RentEditPage')

const meta = { currentPage: 1, lastPage: 1, total: 1 }
const entry = {
  id: 7,
  title: 'مالیات فصل',
  amount: 70000,
  type: 'tax',
  typeLabel: 'مالیات',
  description: null,
  date: '۱۴۰۵/۱۰/۰۲',
  dateIso: '2026-12-23',
  periodLabel: 'دی ۱۴۰۵',
  typeNote: null,
  revisions: [{ at: '۱۴۰۵/۱۰/۰۲', by: 'مدیر', text: 'مبلغ: ۵ ← ۷' }],
  removeReason: null,
}
const ledger = {
  currency: 'ریال',
  types: [{ value: 'tax', label: 'مالیات' }],
  summary: {
    count: 1,
    total: 70000,
    types: [{ key: 'tax', label: 'مالیات', total: 70000, count: 1 }],
    months: [
      { period: '1405-09', label: 'آذر ۱۴۰۵', total: 0 },
      { period: '1405-10', label: 'دی ۱۴۰۵', total: 70000 },
    ],
  },
  items: [entry],
  meta,
}

function show(node: React.ReactNode, at = '/', path = '*') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path={path} element={node} />
          <Route path="/rent/issue" element={<p>فهرست اجاره‌ها</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

const sent = (method: string) => calls.filter((call) => call.init?.method === method)

beforeEach(() => {
  calls.length = 0
  routes.map = {}
  entitlements.list = ['expenses', 'incomes', 'reports']
})

describe('هزینه‌ها و درآمدها', () => {
  it('مدیر و واحد هرکدام دفتر خودش را می‌خواند', async () => {
    routes.map['/ledger/expenses'] = ledger
    routes.map['/my-ledger/incomes'] = ledger
    const { unmount } = show(<ExpensesPage />)
    await screen.findByText('مالیات فصل')
    expect(calls.every((call) => call.path.startsWith('/ledger/expenses'))).toBe(true)
    unmount()

    calls.length = 0
    show(<MyIncomesPage />)
    await screen.findByText('مالیات فصل')
    expect(calls.every((call) => call.path.startsWith('/my-ledger/incomes'))).toBe(true)
  })

  it('بدون قابلیت پلن، دفتر را صدا نمی‌زند', () => {
    entitlements.list = []
    show(<ExpensesPage />)
    expect(screen.getByText('قفل: هزینه‌ها')).toBeInTheDocument()
    expect(calls).toHaveLength(0)
  })

  it('جستجویی که با آدرس آمده همه‌ی ماه‌های امسال را می‌گردد', async () => {
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />, '/expenses?q=مالیات', '/expenses/*')
    await screen.findByText('مالیات فصل')
    const params = new URLSearchParams(calls[0].path.split('?')[1])
    expect(params.get('q')).toBe('مالیات')
    expect(params.get('period')).toMatch(/^\d{4}$/)
  })

  it('بازگشت از ویرایش همان ماه و فیلتر را نگه می‌دارد', async () => {
    const user = userEvent.setup()
    routes.map['/ledger/expenses'] = ledger
    routes.map['/ledger/expenses/7'] = { types: ledger.types, item: entry, days: [] }
    show(<ExpensesPage />, '/expenses?period=1405-03', '/expenses/*')
    expect(screen.queryByText('ماه قبل از آن')).not.toBeInTheDocument()

    await user.click(await screen.findByRole('link', { name: 'ویرایش مالیات فصل' }))
    await user.click(await screen.findByRole('link', { name: 'بازگشت' }))
    await screen.findByText('مالیات فصل')
    expect(screen.getByLabelText('ماه')).toHaveValue('3')
    expect(calls.at(-1)?.path).toContain('period=1405-03')
  })

  it('ویرایش صفحه‌ی خودش را دارد و حذف دلیل می‌خواهد', async () => {
    const user = userEvent.setup()
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />)

    const edit = await screen.findByRole('link', { name: 'ویرایش مالیات فصل' })
    expect(edit).toHaveAttribute('href', '/expenses/7/edit')

    promptText.mockResolvedValueOnce(null)
    await user.click(screen.getByRole('button', { name: 'حذف مالیات فصل' }))
    expect(sent('DELETE')).toHaveLength(0)
    await user.click(screen.getByRole('button', { name: 'حذف مالیات فصل' }))
    await waitFor(() => expect(sent('DELETE')).toHaveLength(1))
    expect(sent('DELETE')[0].init?.body).toEqual({ reason: 'تکراری بود' })
  })

  it('«همه‌ی ماه‌ها» یک آیتم از ماه است و حذف‌شده‌ها دکمه‌ای بالای صفحه', async () => {
    const user = userEvent.setup()
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />)
    await screen.findByText('مالیات فصل')
    const month = screen.getByLabelText('ماه')
    expect(within(month).getAllByRole('option')).toHaveLength(13)
    await user.selectOptions(month, 'همه‌ی ماه‌ها')
    // همه‌ی ماه‌های همان سال؛ سال باز می‌ماند و عوض می‌شود
    await waitFor(() => expect(calls.at(-1)?.path).toMatch(/period=\d{4}(&|$)/))
    const year = screen.getByLabelText('سال')
    expect(year).toBeEnabled()
    await user.selectOptions(year, '۱۴۰۵')
    await waitFor(() => expect(calls.at(-1)?.path).toMatch(/period=1405(&|$)/))

    await user.click(screen.getByRole('button', { name: 'حذف‌شده‌ها' }))
    await waitFor(() => expect(calls.at(-1)?.path).toContain('removed=1'))
  })

  const form = { types: [...ledger.types, { value: 'other', label: 'سایر' }] }

  it('ثبت برای چند روز دلخواه با تقسیم دلخواه؛ جمع نادرست فرستاده نمی‌شود', async () => {
    const user = userEvent.setup()
    // چند ثبتِ دلخواه: ویرایشِ ثبتی که سه روز دارد همان فرم با همان سه روز است
    routes.map['/ledger/expenses/7'] = {
      ...form,
      item: { ...entry, type: 'other', typeNote: 'خرید گل' },
      days: [
        { date: '2026-12-20', amount: 10000 },
        { date: '2026-12-23', amount: 60000 },
      ],
    }
    show(<ExpensesPage />, '/expenses/7/edit', '/expenses/*')

    expect(await screen.findByLabelText('نام دسته')).toHaveValue('خرید گل')
    expect(screen.getByLabelText('این هزینه برای چه روزی است؟')).toHaveValue('picked')
    expect(screen.getByLabelText('مبلغ (ریال)')).toHaveValue('70000')
    const first = screen.getByLabelText('۲۹ آذر ۱۴۰۵ (ریال)')
    await user.clear(first)
    await user.type(first, '20000')
    expect(screen.getByText(/۱۰[,٬]۰۰۰ ریال بیشتر از مبلغ کل است/)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'ذخیره‌ی تغییرات' }))
    expect(await screen.findByText('جمع مبلغ روزها باید با مبلغ کل یکی باشد')).toBeInTheDocument()
    expect(sent('PUT')).toHaveLength(0)

    await user.selectOptions(screen.getByLabelText('روش تقسیم'), 'equal')
    await user.click(screen.getByRole('button', { name: 'ذخیره‌ی تغییرات' }))
    await waitFor(() => expect(sent('PUT')).toHaveLength(1))
    expect(sent('PUT')[0]).toMatchObject({
      path: '/ledger/expenses/7',
      init: {
        body: {
          amount: 70000,
          type_note: 'خرید گل',
          dates: ['2026-12-20', '2026-12-23'],
          spread: 'equal',
          amounts: null,
        },
      },
    })
  })

  it('تعداد روز بیش از ۱۵ نمی‌شود و به همان تعداد تاریخ باز می‌شود', async () => {
    const user = userEvent.setup()
    routes.map['/my-ledger/incomes/form'] = form
    show(<MyIncomesPage />, '/my-incomes/new', '/my-incomes/*')
    await user.selectOptions(
      await screen.findByLabelText('این درآمد برای چه روزی است؟'),
      'چند روز دلخواه',
    )
    await user.type(screen.getByLabelText(/^تعداد روزها/), '40')
    expect(screen.getByLabelText(/^تعداد روزها/)).toHaveValue(15)
    expect(screen.getAllByLabelText(/^روز /)).toHaveLength(15)
  })

  it('تاریخچه‌ی ویرایش دیده می‌شود', async () => {
    const user = userEvent.setup()
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />)
    await user.click(await screen.findByRole('button', { name: 'تاریخچه‌ی مالیات فصل' }))
    expect(await screen.findByText('مبلغ: ۵ ← ۷')).toBeInTheDocument()
  })
})

describe('سهم روزها', () => {
  it('جمع سهم‌ها همیشه همان مبلغ است و بازه‌ی وارونه خالی', () => {
    const days = daysBetween('2026-12-20', '2026-12-26')
    expect(days).toHaveLength(7)
    const shares = dayShares(days, 1000, 'equal')
    expect(shares.reduce((a, b) => a + b)).toBe(1000)
    expect(Math.max(...shares) - Math.min(...shares)).toBeLessThanOrEqual(1)
    expect(daysBetween('2026-12-26', '2026-12-20')).toEqual([])
  })
})

describe('نمودارها', () => {
  it('بیش از شش دسته در «بقیه» جمع می‌شود و هر رنگ نام و مبلغ دارد', () => {
    const rows = Array.from({ length: 9 }, (_, i) => ({
      key: String(i),
      label: `دسته ${i}`,
      total: 100 - i,
      count: 1,
    }))
    show(<TypeDonut rows={rows} currency="ریال" />)
    const items = screen.getAllByRole('listitem')
    expect(items).toHaveLength(7)
    expect(items[6]).toHaveTextContent('بقیه‌ی دسته‌ها')
    expect(items[6]).toHaveTextContent('۲۷۹')
  })

  it('مبلغ هر ماه با زدن یا صفحه‌کلید خوانده می‌شود', async () => {
    const user = userEvent.setup()
    show(<MonthBars months={ledger.summary.months} currency="ریال" />)
    expect(screen.getByRole('status')).toHaveTextContent('دی ۱۴۰۵')
    await user.click(screen.getByRole('button', { name: /آذر ۱۴۰۵/ }))
    expect(screen.getByRole('status')).toHaveTextContent('آذر ۱۴۰۵')
  })
})

describe('اجاره‌بها', () => {
  const candidates = {
    currency: 'ریال',
    rialRate: 10,
    penalties: [{ value: 'fixed', label: 'مبلغ ثابت' }],
    units: [
      { unitId: 1, unitNumber: '1', amount: 5000000, payer: 'سارا', problem: null },
      { unitId: 2, unitNumber: '2', amount: 3000000, payer: 'رضا', problem: null },
      { unitId: 3, unitNumber: '3', amount: 0, payer: null, problem: 'مبلغ اجاره تعیین نشده است' },
    ],
  }

  it('جمع واحدهای آماده و دلیل بقیه را نشان می‌دهد و بدون مهلت چیزی نمی‌فرستد', async () => {
    const user = userEvent.setup()
    routes.map['/rents/candidates'] = candidates
    show(<RentIssueFormPage />)

    expect(await screen.findByText('۲ واحد')).toBeInTheDocument()
    expect(screen.getByText(formatMoney(80000000))).toBeInTheDocument()
    expect(screen.getByText(/واحد ۳: مبلغ اجاره تعیین نشده است/)).toBeInTheDocument()

    expect(screen.queryByRole('checkbox')).toBeNull()
    await user.selectOptions(screen.getByLabelText('واحدها'), 'واحدهای انتخابی')
    const list = screen.getByRole('group', { name: /^انتخاب واحدها/ })
    await user.click(within(list).getAllByRole('checkbox')[1])
    expect(await screen.findByText('۱ واحد')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'صدور اجاره‌بها' }))
    expect(await screen.findByText('مهلت پرداخت را انتخاب کنید')).toBeInTheDocument()
    expect(sent('POST')).toHaveLength(0)
  })

  it('واحدی که مبلغش خالی شود از اجاره کنار می‌رود', async () => {
    const user = userEvent.setup()
    routes.map['/bill-batches/4'] = {
      currency: 'ریال',
      rialRate: 10,
      penalties: [],
      batch: {
        id: 4,
        isVoid: false,
        periodLabel: 'دی ۱۴۰۵',
        description: null,
        payer: 'tenant',
        dueOn: '2027-01-10',
        penaltyType: null,
        penaltyValue: 0,
        units: [
          { unitId: 1, label: 'واحد ۱', amount: 5000000, paid: 0 },
          { unitId: 2, label: 'واحد ۲', amount: 3000000, paid: 0 },
        ],
      },
      history: [],
    }
    show(<RentEditPage />, '/rent/issue/4/edit', '/rent/issue/:batchId/edit')

    // مبلغ به ریال دیده و فرستاده می‌شود؛ سرور یک بار تبدیل می‌کند
    expect(await screen.findByLabelText('واحد ۱')).toHaveValue('50000000')
    await user.clear(screen.getByLabelText('واحد ۲'))
    await user.click(screen.getByRole('button', { name: 'ذخیره‌ی تغییرات' }))
    expect(await screen.findByText('فهرست اجاره‌ها')).toBeInTheDocument()
    expect(sent('PUT')[0]).toMatchObject({
      path: '/rents/batches/4',
      init: {
        body: { amounts_in: 'rial', amounts: { '1': 50000000 }, acknowledge_payments: false },
      },
    })
  })

  describe('تعیین اجاره‌بها', () => {
    const contract = (amountRial: number, person: string) => ({ amountRial, person })
    const row = {
      unitId: 5,
      unitNumber: '20 ب',
      business: 'کافه',
      owner: 'سارا',
      tenant: null,
      amountRial: null,
      ownerContract: contract(70000000, 'سارا'),
      tenantContract: null,
    }

    beforeEach(() => {
      confirmAction.mockClear()
      confirmAction.mockResolvedValue(true)
      routes.map['/rents?'] = { items: [row], meta }
      routes.map['/rents/from-contracts'] = { message: 'اعمال شد', without: ['7'] }
    })

    it('ستون‌ها و خط تیره‌ی خانه‌های خالی', async () => {
      show(<RentAmountsPage />)
      const cells = (await screen.findAllByRole('row'))[1]
      expect(screen.getAllByRole('columnheader').map((h) => h.textContent)).toEqual([
        'واحد',
        'کسب و کار',
        'مالک',
        'مستأجر',
        'اجاره ماهانه (ریال)',
        'ویرایش',
      ])
      expect(
        within(cells)
          .getAllByRole('cell')
          .slice(0, 5)
          .map((c) => c.textContent),
      ).toEqual(['۲۰ ب', 'کافه', 'سارا', '—', '—'])
    })

    it('هر سه دکمه اول تایید می‌گیرد و منبع خودش را می‌فرستد', async () => {
      const user = userEvent.setup()
      show(<RentAmountsPage />)
      const buttons = {
        'اعمال اجاره‌بها': 'any',
        'اعمال اجاره‌بها مالک': 'owner',
        'اعمال اجاره‌بها مستأجر': 'tenant',
      }
      confirmAction.mockResolvedValueOnce(false)
      await user.click(await screen.findByRole('button', { name: 'اعمال اجاره‌بها' }))
      expect(sent('POST')).toHaveLength(0)

      for (const [name, source] of Object.entries(buttons)) {
        await user.click(screen.getByRole('button', { name }))
        await waitFor(() => expect(sent('POST').at(-1)?.init?.body).toEqual({ source }))
        await waitFor(() => expect(screen.getByRole('button', { name })).toBeEnabled())
      }
      expect(confirmAction).toHaveBeenCalledTimes(4)
    })

    it('پنجره‌ی ویرایش: قرارداد بدون تایید می‌نشیند و فیلد فقط رقم می‌پذیرد', async () => {
      const user = userEvent.setup()
      show(<RentAmountsPage />)
      await user.click(await screen.findByRole('button', { name: 'ویرایش اجاره‌ی واحد ۲۰ ب' }))
      const dialog = within(await screen.findByRole('dialog'))
      expect(dialog.getAllByRole('textbox')).toHaveLength(1)
      const amount = dialog.getByLabelText('اجاره ماهانه (ریال)')

      await user.type(amount, 'a۱۲سه-3.')
      expect(amount).toHaveValue('123')

      expect(dialog.getByRole('button', { name: /^اعمال اجاره‌بها مستأجر/ })).toBeDisabled()
      await user.click(dialog.getByRole('button', { name: /^اعمال اجاره‌بها مالک/ }))
      expect(amount).toHaveValue('70000000')
      expect(confirmAction).not.toHaveBeenCalled()
      await user.click(dialog.getByRole('button', { name: 'ذخیره' }))
      await waitFor(() => expect(sent('PUT')).toHaveLength(1))
      expect(sent('PUT')[0]).toMatchObject({
        path: '/rents/units/5',
        init: { body: { amount_rial: 70000000 } },
      })
    })
  })
})
