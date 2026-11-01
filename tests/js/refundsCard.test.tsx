import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { RefundsCard, type RefundRow } from '@/features/payments/review/RefundsCard'

/**
 * بازپرداخت‌های معوق (۲۰۲۶-۱۱-۰۱، جایگزینِ کیف پول).
 *
 * حساس‌ترین رفتار: «بازپرداخت شد» بی‌مرجع ثبت نمی‌شود، و انصراف از پنجره‌ی مرجع هیچ درخواستی نمی‌فرستد — وگرنه
 * طلبِ ساکن بی‌آن‌که پولی برگشته باشد بسته می‌شود.
 */
const call = vi.fn()
const prompt = vi.fn()

vi.mock('@/shared/lib/api', () => ({
  api: (...args: unknown[]) => call(...args),
  ApiError: class extends Error {},
}))

vi.mock('@/shared/lib/alert', () => ({
  promptText: (...args: unknown[]) => prompt(...args),
  toastSuccess: vi.fn(),
}))

const pending: RefundRow = {
  id: 4,
  amount: 30000,
  reason: 'surplus',
  reasonLabel: 'مازادِ پرداخت',
  status: 'pending',
  note: null,
  unitLabel: 'واحد ۱',
  payerName: 'سارا',
  payerPhone: '09121111102',
  createdAt: '۱۴۰۵/۰۸/۱۰',
  paidAt: null,
  paidBy: null,
  paidReference: null,
}

function renderCard() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <RefundsCard />
    </QueryClientProvider>,
  )
}

beforeEach(() => {
  call.mockReset()
  prompt.mockReset()
  call.mockImplementation((path: string) =>
    path === '/refunds'
      ? Promise.resolve({
          currency: 'تومان',
          refunds: [pending],
          refundsTotal: 30000,
          refunded: [],
        })
      : Promise.resolve({ refund: { ...pending, status: 'paid' } }),
  )
})

afterEach(() => {
  vi.clearAllMocks()
})

describe('RefundsCard', () => {
  it('طلبِ معوق را با پرداخت‌کننده، علت و جمع نشان می‌دهد', async () => {
    renderCard()

    expect(await screen.findByText(/سارا/)).toBeInTheDocument()
    expect(screen.getByText(/مازادِ پرداخت · واحد ۱/)).toBeInTheDocument()
    expect(screen.getByText(/باید به پرداخت‌کنندگان برگردد/)).toBeInTheDocument()
  })

  it('با مرجع ثبت می‌شود و فهرست دوباره خوانده می‌شود', async () => {
    prompt.mockResolvedValue('TR-98765')
    renderCard()

    await userEvent.click(await screen.findByRole('button', { name: /بازپرداخت شد/ }))

    expect(prompt).toHaveBeenCalledWith(expect.objectContaining({ required: true }))
    await waitFor(() =>
      expect(call).toHaveBeenCalledWith('/refunds/4/paid', {
        method: 'POST',
        body: { reference: 'TR-98765' },
      }),
    )
    await waitFor(() => expect(call.mock.calls.filter(([p]) => p === '/refunds')).toHaveLength(2))
  })

  it('انصراف از پنجره‌ی مرجع چیزی نمی‌فرستد', async () => {
    prompt.mockResolvedValue(null)
    renderCard()

    await userEvent.click(await screen.findByRole('button', { name: /بازپرداخت شد/ }))

    await waitFor(() => expect(prompt).toHaveBeenCalled())
    expect(call).not.toHaveBeenCalledWith('/refunds/4/paid', expect.anything())
  })

  it('بی‌طلب، حالتِ خالی', async () => {
    call.mockResolvedValue({ currency: 'تومان', refunds: [], refundsTotal: 0, refunded: [] })
    renderCard()

    expect(await screen.findByText('بازپرداختِ معوقی نیست.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /بازپرداخت شد/ })).toBeNull()
  })
})
