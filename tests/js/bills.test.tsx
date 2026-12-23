import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * «صورت‌حساب‌های من» (مرحلهٔ ۱۶ · فاز ۸). مبلغ و مالکیتِ قبض در سرور سنجیده می‌شود (`BillPaymentTest`)؛ این‌جا این‌که رابط
 * فقط انتخاب‌شده‌ها را به درگاه می‌فرستد، قبضِ رسیددار را دوباره پرداختنی نمی‌کند و بی درگاه دکمه‌ی آنلاین ندارد.
 */
const routes = vi.hoisted((): { map: Record<string, unknown> } => ({ map: {} }))
const alertInfo = vi.hoisted(() => vi.fn(() => Promise.resolve()))

vi.mock('@/shared/lib/api', () => ({
  ApiError: class ApiError extends Error {},
  api: vi.fn((path: string) => {
    const key = Object.keys(routes.map)
      .filter((k) => path.startsWith(k))
      .sort((a, b) => b.length - a.length)[0]
    return Promise.resolve(key ? routes.map[key] : {})
  }),
}))
vi.mock('@/shared/lib/alert', () => ({
  alertInfo,
  alertSuccess: vi.fn(() => Promise.resolve()),
  alertError: vi.fn(),
  toastSuccess: vi.fn(),
  confirmAction: vi.fn(),
  promptText: vi.fn(),
}))

const { MyBillsPage } = await import('@/features/billing/my-bills/MyBillsPage')

const bill = (id: number, over: object = {}) => ({
  id,
  name: `قبض ${id}`,
  description: null,
  issuedAt: '۱۴۰۵/۱۰/۰۱',
  unitLabel: 'واحد ۱',
  periodLabel: 'دی ۱۴۰۵',
  penaltyAmount: 0,
  totalAmount: id * 1000,
  paidAmount: 0,
  remaining: id * 1000,
  isOverdue: false,
  status: 'unpaid',
  statusLabel: 'پرداخت‌نشده',
  dueDate: '۱۴۰۵/۱۰/۱۲',
  pdfUrl: '#',
  payPath: `/pay/${id}`,
  receiptWaiting: false,
  ...over,
})

function bills(onlineEnabled: boolean) {
  routes.map['/my-bills?state=open'] = {
    data: [bill(1), bill(2), bill(3, { receiptWaiting: true })],
    meta: { currentPage: 1, lastPage: 1, total: 3 },
    currency: 'تومان',
    totalDebt: 6000,
    onlineEnabled,
    refundsOwed: [],
  }
}

function show(at = '/my-bills') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <MyBillsPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

beforeEach(() => {
  routes.map = {}
  alertInfo.mockClear()
})

describe('پرداختِ یکی، چند تا یا همه', () => {
  it('جمعِ انتخاب‌شده‌ها دیده می‌شود و فرمِ درگاه فقط همان‌ها را می‌برد', async () => {
    bills(true)
    const user = userEvent.setup()
    const { container } = show()

    await user.click(await screen.findByLabelText('انتخاب قبض 2 دی ۱۴۰۵'))
    const chosen = () =>
      [...container.querySelectorAll<HTMLInputElement>('input[name="bill_ids[]"]')].map(
        (input) => input.value,
      )
    expect(chosen()).toEqual(['2'])
    expect(container.querySelector('form')).toHaveAttribute('action', '/pay/online')
    expect(container.querySelector('form')).toHaveAttribute('method', 'POST')

    await user.click(screen.getByLabelText('انتخاب همه'))
    expect(chosen()).toEqual(['1', '2'])
    expect(screen.getByRole('status')).toHaveTextContent('۲ صورت‌حساب، جمعاً ۳,۰۰۰ تومان')

    await user.click(screen.getByLabelText('انتخاب همه'))
    expect(chosen()).toEqual([])
  })

  it('قبضِ رسیددار نه انتخاب می‌شود نه دوباره پرداخت', async () => {
    bills(true)
    show()

    expect(await screen.findByText('رسید در انتظار تایید مدیر')).toBeInTheDocument()
    expect(screen.queryByLabelText('انتخاب قبض 3 دی ۱۴۰۵')).not.toBeInTheDocument()
    expect(screen.getAllByRole('link', { name: 'پرداخت یا ارسال رسید' })).toHaveLength(2)
  })

  it('بی درگاهِ فعال، انتخاب و پرداختِ آنلاین نیست؛ راهِ رسید هست', async () => {
    bills(false)
    show()

    expect(await screen.findAllByRole('link', { name: 'پرداخت یا ارسال رسید' })).toHaveLength(2)
    expect(screen.queryByRole('checkbox')).not.toBeInTheDocument()
  })
})

it('پیامِ «پرداخت آغاز نشد» یک بار نشان داده می‌شود', async () => {
  bills(true)
  show('/my-bills?error=' + encodeURIComponent('این قبض تسویه شده است.'))

  await waitFor(() =>
    expect(alertInfo).toHaveBeenCalledWith('پرداخت آغاز نشد.', 'این قبض تسویه شده است.'),
  )
  expect(alertInfo).toHaveBeenCalledTimes(1)
})
