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
const { TypeDonut, MonthBars } = await import('@/features/billing/ledger/LedgerCharts')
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
  revisions: [{ at: '۱۴۰۵/۱۰/۰۲', by: 'مدیر', text: 'مبلغ: ۵ ← ۷' }],
  removeReason: null,
}
const ledger = {
  currency: 'تومان',
  types: [{ value: 'tax', label: 'مالیات' }],
  summary: {
    count: 1,
    total: 70000,
    previous: 0,
    collected: null,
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

  it('جستجویی که با آدرس آمده همه‌ی ماه‌ها را می‌شود', async () => {
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />, '/expenses?q=مالیات')
    await screen.findByText('مالیات فصل')
    const params = new URLSearchParams(calls[0].path.split('?')[1])
    expect(params.get('q')).toBe('مالیات')
    expect(params.has('period')).toBe(false)
  })

  it('ویرایش همان ردیف را می‌فرستد و حذف دلیل می‌خواهد', async () => {
    const user = userEvent.setup()
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />)

    await user.click(await screen.findByRole('button', { name: 'ویرایش مالیات فصل' }))
    const amount = await screen.findByLabelText('مبلغ (تومان)')
    await user.clear(amount)
    await user.type(amount, '90000')
    await user.click(screen.getByRole('button', { name: 'ذخیره‌ی تغییرات' }))
    await waitFor(() => expect(sent('PUT')).toHaveLength(1))
    expect(sent('PUT')[0]).toMatchObject({
      path: '/ledger/expenses/7',
      init: { body: { amount: 90000, type: 'tax', date: '2026-12-23' } },
    })

    promptText.mockResolvedValueOnce(null)
    await user.click(screen.getByRole('button', { name: 'حذف مالیات فصل' }))
    expect(sent('DELETE')).toHaveLength(0)
    await user.click(screen.getByRole('button', { name: 'حذف مالیات فصل' }))
    await waitFor(() => expect(sent('DELETE')).toHaveLength(1))
    expect(sent('DELETE')[0].init?.body).toEqual({ reason: 'تکراری بود' })
  })

  it('تاریخچه‌ی ویرایش دیده می‌شود', async () => {
    const user = userEvent.setup()
    routes.map['/ledger/expenses'] = ledger
    show(<ExpensesPage />)
    await user.click(await screen.findByRole('button', { name: 'تاریخچه‌ی مالیات فصل' }))
    expect(await screen.findByText('مبلغ: ۵ ← ۷')).toBeInTheDocument()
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
    show(<TypeDonut rows={rows} currency="تومان" />)
    const items = screen.getAllByRole('listitem')
    expect(items).toHaveLength(7)
    expect(items[6]).toHaveTextContent('بقیه‌ی دسته‌ها')
    expect(items[6]).toHaveTextContent('۲۷۹')
  })

  it('مبلغ هر ماه با زدن یا صفحه‌کلید خوانده می‌شود', async () => {
    const user = userEvent.setup()
    show(<MonthBars months={ledger.summary.months} currency="تومان" />)
    expect(screen.getByRole('status')).toHaveTextContent('دی ۱۴۰۵')
    await user.click(screen.getByRole('button', { name: /آذر ۱۴۰۵/ }))
    expect(screen.getByRole('status')).toHaveTextContent('آذر ۱۴۰۵')
  })
})

describe('اجاره‌بها', () => {
  const candidates = {
    currency: 'تومان',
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
      currency: 'تومان',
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
