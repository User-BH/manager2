import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * فرمِ قبض، تاریخچه و رسید («جزئیات ۲»، بندهای ۱۴ تا ۱۶). حسابِ سهم‌ها و پرداخت‌کننده در سرور سنجیده می‌شود
 * (`BillIssueTest`)؛ این‌جا این‌که بی پیش‌نمایش چیزی صادر نمی‌شود و همان چیزی فرستاده می‌شود که مدیر دیده است.
 */
const calls = vi.hoisted((): { path: string; method: string; body: unknown }[] => [])
const routes = vi.hoisted((): { map: Record<string, unknown> } => ({ map: {} }))
const alertInfo = vi.hoisted(() => vi.fn(() => Promise.resolve()))
const promptText = vi.hoisted(() => vi.fn(() => Promise.resolve<string | null>('')))

vi.mock('@/shared/lib/api', () => ({
  ApiError: class ApiError extends Error {
    errors = {}
  },
  api: vi.fn((path: string, init?: { method?: string; body?: unknown }) => {
    calls.push({ path, method: init?.method ?? 'GET', body: init?.body })
    const key = Object.keys(routes.map)
      .filter((k) => path.startsWith(k))
      .sort((a, b) => b.length - a.length)[0]
    return Promise.resolve(key ? routes.map[key] : { message: 'شد' })
  }),
}))
vi.mock('@/shared/lib/alert', () => ({
  alertInfo,
  alertError: vi.fn(),
  toastSuccess: vi.fn(),
  confirmAction: vi.fn(() => Promise.resolve(true)),
  promptText,
}))

const { BillFormPage } = await import('@/features/billing/manage/BillFormPage')
const { IssuedBillsPage } = await import('@/features/billing/manage/IssuedBillsPage')
const { PayBillPage } = await import('@/features/billing/my-bills/PayBillPage')

const options = {
  currency: 'تومان',
  rialRate: 10,
  types: [{ value: 'water', label: 'آب' }],
  payers: [
    { value: 'tenant', label: 'مستأجر' },
    { value: 'owner', label: 'مالک' },
    { value: 'owner_first', label: 'مالک؛ اگر نبود مستأجر' },
    { value: 'tenant_first', label: 'مستأجر؛ اگر نبود مالک' },
  ],
  splitMethods: [
    { value: 'equal', label: 'مساوی', hint: 'به یک اندازه' },
    { value: 'area', label: 'متراژ', hint: 'متراژ از اطلاعات واحد می‌آید' },
  ],
  coefficients: {},
  penalties: [{ value: 'fixed', label: 'مبلغ ثابت' }],
  units: [
    { value: 1, label: 'واحد ۱' },
    { value: 2, label: 'واحد ۲' },
  ],
}
const batch = {
  id: 4,
  name: 'آب',
  isVoid: false,
  type: 'water',
  title: null,
  description: null,
  splitTotal: 300,
  splitMethod: 'area',
  splitLabel: 'متراژ',
  coefficients: {},
  allUnits: true,
  units: [
    { unitId: 1, label: 'واحد ۱', amount: 20000, paid: 0 },
    { unitId: 2, label: 'واحد ۲', amount: 10000, paid: 0 },
  ],
  payer: 'owner_first',
  dueOn: '2027-01-10',
  penaltyType: 'fixed',
  penaltyValue: 500,
  files: [],
}

function show(node: React.ReactNode, at: string, path: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path={path} element={node} />
          <Route path="/bills" element={<p>فهرست قبض‌ها</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

const posts = () => calls.filter((call) => call.method === 'POST')
const fields = (body: unknown) => Object.fromEntries([...(body as FormData).entries()])

beforeEach(() => {
  calls.length = 0
  alertInfo.mockClear()
  promptText.mockClear()
  routes.map = { '/bill-batches/options': options }
})

describe('ویرایش قبض', () => {
  beforeEach(() => {
    routes.map['/bill-batches/4'] = { ...options, batch, history: [] }
  })
  const open = () => show(<BillFormPage />, '/bills/4/edit', '/bills/:batchId/edit')
  const save = () => screen.getByRole('button', { name: 'ذخیره‌ی تغییرات' })

  it('مبلغ همه‌ی واحدها به ریال دیده می‌شود و بدون تغییر، روش تقسیم همان می‌ماند', async () => {
    const user = userEvent.setup()
    open()
    expect(await screen.findByLabelText('واحد ۱')).toHaveValue('200000')
    expect(screen.getByLabelText('واحد ۲')).toHaveValue('100000')
    await user.click(save())
    expect(await screen.findByText('فهرست قبض‌ها')).toBeInTheDocument()
    expect(fields(posts()[0].body)).toMatchObject({
      amounts_in: 'rial',
      split_method: 'area',
      total_amount: '3000',
      all_units: '1',
      payer: 'owner_first',
      penalty_value: '5000',
    })
  })

  it('مبلغ تازه‌ی یک واحد و کنار گذاشتن واحد دیگر', async () => {
    const user = userEvent.setup()
    open()
    const first = await screen.findByLabelText('واحد ۱')
    await user.clear(first)
    await user.type(first, '۲۵۰۰۰۰')
    await user.clear(screen.getByLabelText('واحد ۲'))
    expect(screen.getByRole('status')).toHaveTextContent('جمع ۱ واحد: ۲۵۰,۰۰۰ ریال')
    await user.click(save())
    await waitFor(() => expect(posts()).toHaveLength(1))
    const body = posts()[0].body as FormData
    expect(fields(body)).toMatchObject({
      split_method: 'custom',
      total_amount: '250000',
      all_units: '0',
      'shares[1]': '250000',
    })
    expect(body.getAll('unit_ids[]')).toEqual(['1'])
    expect(body.has('shares[2]')).toBe(false)
  })

  it('تقسیم دوباره هم پیش‌نمایش می‌خواهد و واحدهایش نام برده می‌شود', async () => {
    const user = userEvent.setup()
    routes.map['/bill-batches/preview'] = { rows: [] }
    open()
    await user.click(await screen.findByRole('button', { name: /تقسیم دوباره/ }))
    const total = screen.getByLabelText('مبلغ کل (ریال)')
    await user.clear(total)
    await user.type(total, '400000')
    await user.click(save())
    await waitFor(() => expect(alertInfo).toHaveBeenCalledTimes(1))
    expect(posts()).toHaveLength(0)

    await user.click(screen.getByRole('button', { name: 'پیش‌نمایش سهم‌ها' }))
    await screen.findByText(/سهم‌ها را پایین ببینید/)
    await user.click(save())
    await waitFor(() => expect(posts()).toHaveLength(2))
    const [previewed, saved] = posts().map((call) => call.body as FormData)
    expect(saved.getAll('unit_ids[]')).toEqual(['1', '2'])
    expect([...saved.entries()]).toEqual([...previewed.entries()])
  })
})

describe('صدور قبض', () => {
  it('بدون پیش‌نمایش یا با مقدار عوض‌شده صادر نمی‌شود', async () => {
    const user = userEvent.setup()
    routes.map['/bill-batches/4'] = { ...options, batch, history: [] }
    routes.map['/bill-batches/preview'] = {
      rows: [
        {
          unitId: 1,
          unitNumber: '1',
          basis: 'مساوی',
          amount: 15000,
          payer: 'سارا',
          payerLabel: 'مالک',
        },
      ],
    }
    show(<BillFormPage />, '/bills/4/edit', '/bills/:batchId/edit')
    await user.click(await screen.findByRole('button', { name: /تقسیم دوباره/ }))
    const total = screen.getByLabelText('مبلغ کل (ریال)')
    fireEvent.change(total, { target: { value: '300000' } })
    await user.click(screen.getByRole('button', { name: 'پیش‌نمایش سهم‌ها' }))
    const table = await screen.findByRole('table', { name: 'پیش‌نمایش سهم‌ها' })
    expect(within(table).getByText('۱۵۰,۰۰۰')).toBeInTheDocument()

    // یک صفر بیشتر پس از پیش‌نمایش: جدولِ کهنه می‌رود و دکمه چیزی نمی‌فرستد
    fireEvent.change(total, { target: { value: '3000000' } })
    expect(screen.queryByRole('table', { name: 'پیش‌نمایش سهم‌ها' })).toBeNull()
    await user.click(screen.getByRole('button', { name: 'ذخیره‌ی تغییرات' }))
    await waitFor(() => expect(alertInfo).toHaveBeenCalled())
    expect(posts()).toHaveLength(1)
  })

  it('چهار پرداخت‌کننده، منبع عدد هر روش و انتخاب واحدها', async () => {
    const user = userEvent.setup()
    show(<BillFormPage />, '/bills/new', '/bills/new')
    const payer = await screen.findByLabelText('پرداخت‌کننده')
    expect(within(payer).getAllByRole('option')).toHaveLength(4)
    expect(screen.getByText('به یک اندازه')).toBeInTheDocument()
    await user.selectOptions(screen.getByLabelText('روش تقسیم'), 'area')
    expect(screen.getByText('متراژ از اطلاعات واحد می‌آید')).toBeInTheDocument()
    expect(screen.queryByRole('checkbox')).toBeNull()
    await user.selectOptions(screen.getByLabelText('واحدها'), 'واحدهای انتخابی')
    expect(screen.getAllByRole('checkbox')).toHaveLength(2)
    await user.click(screen.getByRole('button', { name: 'صدور قبض' }))
    expect(await screen.findByText('مبلغ کل را وارد کنید')).toBeInTheDocument()
    expect(screen.getByText('حداقل یک واحد را انتخاب کنید')).toBeInTheDocument()
    expect(posts()).toHaveLength(0)
  })
})

describe('تاریخچه‌ی قبوض', () => {
  const card = {
    id: 9,
    name: 'گاز',
    typeLabel: 'گاز',
    periodLabel: 'دی ۱۴۰۵',
    issuedAt: '۱۴۰۵/۱۰/۰۱',
    dueDate: '۱۴۰۵/۱۰/۱۰',
    isOverdue: false,
    payerLabel: 'مالک',
    totalAmount: 1000,
    collected: 0,
    unitsCount: 2,
    paidCount: 0,
    unpaidCount: 2,
    waitingCount: 0,
    isVoid: false,
    removed: null,
  }

  it('قبض حذف‌شده با دلیلش می‌ماند و دکمه‌ای ندارد؛ حذف دلیل اجباری نمی‌خواهد', async () => {
    const user = userEvent.setup()
    routes.map['/bill-batches?'] = {
      period: '1405-10',
      periodLabel: 'دی ۱۴۰۵',
      currency: 'تومان',
      items: [
        card,
        {
          ...card,
          id: 8,
          name: 'آب',
          unitsCount: 0,
          isVoid: true,
          removed: { at: '۱۴۰۵/۱۰/۰۲', by: 'مدیر', reason: 'اشتباه بود', unitsCount: 2 },
        },
      ],
      meta: { currentPage: 1, lastPage: 1, total: 2 },
    }
    show(<IssuedBillsPage />, '/x', '/x')
    expect(await screen.findByText('حذف شده')).toBeInTheDocument()
    expect(screen.getByText(/اشتباه بود/)).toBeInTheDocument()
    expect(calls[0].path).toContain('with_removed=1')
    expect(screen.queryByRole('button', { name: 'حذف آب' })).toBeNull()

    const years = within(screen.getByLabelText('سال')).getAllByRole('option')
    expect(years[0]).toHaveTextContent('۱۴۰۵')

    await user.click(screen.getByRole('button', { name: 'حذف گاز' }))
    await waitFor(() => expect(calls.at(-1)).toBeTruthy())
    expect(promptText).toHaveBeenCalledWith(expect.not.objectContaining({ required: true }))
    const removal = calls.find((call) => call.method === 'DELETE')
    expect(removal).toMatchObject({ path: '/bill-batches/9', body: { reason: null } })
  })
})

describe('رسید واریز', () => {
  it('چند فایل از نوع‌های گفته‌شده فرستاده می‌شود و بیش از پنج یا نوع دیگر نه', async () => {
    const user = userEvent.setup()
    routes.map['/pay/7'] = {
      bill: {
        id: 7,
        name: 'آب',
        unitLabel: 'واحد ۱',
        periodLabel: 'دی ۱۴۰۵',
        totalAmount: 5000,
        paidAmount: 0,
        remaining: 5000,
        statusLabel: 'پرداخت‌نشده',
        dueDate: null,
      },
      currency: 'تومان',
      onlineEnabled: false,
      onlineAction: '#',
      card: null,
    }
    routes.map['/pay/7/receipt'] = { message: 'رسید فرستاده شد' }
    show(<PayBillPage />, '/pay/7', '/pay/:billId')
    expect(await screen.findByRole('link', { name: /بازگشت/ })).toHaveAttribute('href', '/my-bills')

    await user.click(screen.getByRole('button', { name: 'ثبت رسید' }))
    expect(await screen.findByText('فایل رسید را انتخاب کنید.')).toBeInTheDocument()

    const input = screen.getByLabelText('فایل رسید')
    const pick = (...names: string[]) =>
      fireEvent.change(input, { target: { files: names.map((name) => new File(['x'], name)) } })
    pick('run.exe')
    expect(screen.getByRole('alert')).toHaveTextContent('run.exe')
    pick('a.xlsx', 'b.docx', 'c.pptx', 'd.pdf', 'e.jpg', 'f.jpg')
    expect(screen.getByRole('alert')).toHaveTextContent('حداکثر ۵ فایل')
    expect(input).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'برداشتن e.jpg' }))

    await user.click(screen.getByRole('button', { name: 'ثبت رسید' }))
    expect(await screen.findByText('رسید فرستاده شد')).toBeInTheDocument()
    const sent = (posts()[0].body as FormData).getAll('receipts[]') as File[]
    expect(sent.map((file) => file.name)).toEqual(['a.xlsx', 'b.docx', 'c.pptx', 'd.pdf'])
  })
})
