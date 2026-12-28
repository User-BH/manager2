import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactElement } from 'react'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  AdContractsPage,
  AdIdentifyPage,
  AdReportPage,
  AdSchedulePage,
  AdSpaceDetailPage,
} from '@/features/operations/pages'
import { quote, sizeLabel } from '@/features/operations/ads/adParts'
import { api } from '@/shared/lib/api'
import { promptText } from '@/shared/lib/alert'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/** فضاهای تبلیغاتیِ کامل («جزئیات ۳»، بندِ ۱۹): بهای تعرفه، شناسایی، قرارداد و دریافتی، زمان‌بندی و گزارش */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn(),
  ApiError: class extends Error {
    errors = {}
  },
}))
vi.mock('@/shared/lib/alert', async (original) => ({
  ...(await original<typeof import('@/shared/lib/alert')>()),
  promptText: vi.fn(),
  toastSuccess: vi.fn(),
}))

const contract = {
  id: 9,
  brand: 'کافه',
  contractNo: '12',
  contactName: 'سارا',
  contactPhone: '09121110000',
  amountRial: 90_000_000,
  startsOn: '2026-12-22',
  endsOn: '2099-01-20',
  startLabel: '۱۴۰۵/۱۰/۰۱',
  endLabel: '۱۴۷۷/۱۰/۳۰',
  days: 30,
  showWeekdays: [6, 0],
  showFrom: '08:00',
  showTo: '14:00',
  showLabel: 'شنبه، یکشنبه؛ ۰۸:۰۰ تا ۱۴:۰۰',
  note: null,
  statusLabel: 'در حال نمایش',
  statusColor: 'sky',
  canEdit: true,
  cancelReason: null,
  paidRial: 60_000_000,
  leftRial: 30_000_000,
  payments: [
    { id: 3, amountRial: 60_000_000, date: '۱۴۰۵/۱۰/۰۱', note: 'چک', voidReason: null },
    { id: 2, amountRial: 10_000, date: '۱۴۰۵/۱۰/۰۱', note: null, voidReason: 'اشتباه' },
  ],
}
const space = {
  id: 2,
  name: 'نمایشگر لابی',
  kind: 'screen',
  kindLabel: 'نمایشگر دیجیتال',
  capacity: 2,
  unitPlaces: 0,
  priceRial: null,
  periodDays: null,
  unitLimit: 1,
  dailyRial: 1_000_000,
  monthlyRial: 20_000_000,
  isActive: true,
  status: 'running',
  statusLabel: 'در حال نمایش',
  statusColor: 'sky',
  usedToday: 1,
  sold30: 50,
  freeDays30: 30,
  files: [],
  booking: null,
}

function Where() {
  const { pathname, search } = useLocation()
  return <p data-testid="where">{pathname + search}</p>
}

function show(page: ReactElement, path = '/x', at = path) {
  useAuthStore.setState({
    user: { id: 1, role: 'complex_admin', managerPermissions: [] } as unknown as CurrentUser,
    isLoading: false,
  })
  return render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path={path} element={page} />
          <Route path="*" element={<Where />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

const serve = (answers: Record<string, unknown>) =>
  vi.mocked(api).mockImplementation((path: string) => {
    const key = Object.keys(answers).find((k) => path.startsWith(k))
    return key ? Promise.resolve(answers[key]) : Promise.reject(new Error(path))
  })
const posted = (path: string) =>
  vi
    .mocked(api)
    .mock.calls.filter(([p, init]) => p === path && (init as RequestInit)?.method === 'POST')
    .map(([, init]) => (init as unknown as { body: unknown }).body)

beforeEach(() => {
  vi.mocked(api).mockReset()
  vi.mocked(promptText).mockReset()
})

describe('تعرفه', () => {
  const rates = { dailyRial: 1_000_000, monthlyRial: 20_000_000 }

  it('ماه‌های کامل شمسی با ماهانه و بقیه با روزانه', () => {
    // ۱ دی تا ۳۰ دی ۱۴۰۵، یک ماه کامل
    expect(quote(rates, '2026-12-22', '2027-01-20')).toBe(20_000_000)
    expect(quote(rates, '2026-12-22', '2027-01-25')).toBe(25_000_000)
    expect(quote(rates, '2026-12-22', '2026-12-26')).toBe(5_000_000)
    // ۲۹ روز از یک ماه کامل گران‌تر نمی‌شود
    expect(quote(rates, '2026-12-22', '2027-01-19')).toBe(20_000_000)
  })

  it('بی تعرفه یا با تاریخ برعکس مبلغی نمی‌گوید', () => {
    expect(quote({ dailyRial: null, monthlyRial: null }, '2026-12-22', '2027-01-20')).toBeNull()
    expect(quote(rates, '2026-12-22', '2026-12-21')).toBeNull()
    expect(quote({ dailyRial: null, monthlyRial: 30_000_000 }, '2026-12-22', '2026-12-23')).toBe(
      2_000_000,
    )
    expect(sizeLabel({ widthCm: 300, heightCm: 150 })).toBe('۳ × ۱٫۵ متر')
  })
})

describe('شناسایی فضاها', () => {
  it('تعداد هر نوع با هم فرستاده می‌شود', async () => {
    serve({
      '/ad-spaces/identify': { message: 'شد' },
      '/ad-spaces': {
        data: [space],
        kinds: [
          { value: 'elevator', label: 'آسانسور' },
          { value: 'screen', label: 'نمایشگر دیجیتال' },
        ],
      },
    })
    show(<AdIdentifyPage />)
    expect(await screen.findByText('۱ تا ثبت شده')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'تعداد فضاها را بنویسید' })).toBeDisabled()
    const more = screen.getByRole('button', { name: 'یک آسانسور بیشتر' })
    await userEvent.click(more)
    await userEvent.click(more)
    await userEvent.click(screen.getByRole('button', { name: 'ایجاد ۲ فضا' }))
    await waitFor(() =>
      expect(posted('/ad-spaces/identify')).toEqual([{ items: [{ kind: 'elevator', count: 2 }] }]),
    )
    expect(await screen.findByTestId('where')).toHaveTextContent('/ad-spaces/list')
  })
})

describe('قراردادها', () => {
  const row = { ...contract, spaceId: 2, spaceName: 'نمایشگر لابی', spaceRemoved: false }

  it('حساب هر قرارداد، ثبت دریافتی مانده و باطل کردن با دلیل', async () => {
    serve({
      '/ad-spaces/bookings/9/payments': { message: 'شد' },
      '/ad-spaces/payments/3/void': { message: 'شد' },
      '/ad-spaces/contracts': { data: [row], meta: { currentPage: 1, lastPage: 1, total: 1 } },
    })
    show(<AdContractsPage />)
    const card = await screen.findByRole('listitem', { name: 'کافه' })
    expect(within(card).getByText(/مانده ۳۰.۰۰۰.۰۰۰ ریال/)).toBeInTheDocument()
    expect(within(card).getByText('باطل شده: اشتباه')).toBeInTheDocument()
    expect(within(card).getByText(/شنبه، یکشنبه؛ ۰۸:۰۰ تا ۱۴:۰۰/)).toBeInTheDocument()

    await userEvent.click(within(card).getByRole('button', { name: 'ثبت دریافتی کافه' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText('مبلغ به ریال')).toHaveValue('30000000')
    await userEvent.click(within(dialog).getByRole('button', { name: 'ثبت دریافتی' }))
    await waitFor(() =>
      expect(posted('/ad-spaces/bookings/9/payments')).toMatchObject([
        { amount_rial: 30_000_000, note: null },
      ]),
    )

    vi.mocked(promptText).mockResolvedValue('برگشت خورد')
    await userEvent.click(within(card).getByRole('button', { name: /باطل کردن دریافتی/ }))
    await waitFor(() =>
      expect(posted('/ad-spaces/payments/3/void')).toEqual([{ reason: 'برگشت خورد' }]),
    )
  })

  it('فیلتر وضعیت از سرور می‌پرسد و ویرایش به همان فضا می‌رود', async () => {
    serve({
      '/ad-spaces/contracts': { data: [row], meta: { currentPage: 1, lastPage: 1, total: 1 } },
    })
    show(<AdContractsPage />)
    await screen.findByRole('listitem', { name: 'کافه' })
    await userEvent.click(screen.getByRole('button', { name: 'مانده‌دار' }))
    await waitFor(() =>
      expect(api).toHaveBeenCalledWith(
        '/ad-spaces/contracts?q=&status=owed&page=1',
        expect.anything(),
      ),
    )
    await userEvent.click(await screen.findByRole('button', { name: 'ویرایش قرارداد کافه' }))
    expect(await screen.findByTestId('where')).toHaveTextContent('/ad-spaces/2?edit=9')
  })

  it('تمدید همان برند و ساعت را می‌آورد و از فردای پایان شروع می‌شود', async () => {
    serve({
      '/ad-spaces/2/bookings': { message: 'شد' },
      '/ad-spaces/2': { space, places: [], reservations: [], bookings: [contract], history: [] },
    })
    show(<AdSpaceDetailPage />, '/ad-spaces/:id', '/ad-spaces/2')
    await userEvent.click(await screen.findByRole('button', { name: 'تمدید قرارداد کافه' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText('نام برند')).toHaveValue('کافه')
    expect(within(dialog).getByLabelText('شماره قرارداد (اختیاری)')).toHaveValue('')
    await userEvent.click(within(dialog).getByRole('button', { name: 'یک ماه' }))
    await userEvent.click(within(dialog).getByRole('button', { name: 'ثبت قرارداد' }))
    await waitFor(() =>
      expect(posted('/ad-spaces/2/bookings')).toMatchObject([
        {
          starts_on: '2099-01-21',
          show_weekdays: [6, 0],
          show_from: '08:00',
          show_to: '14:00',
          amount_rial: 20_000_000,
        },
      ]),
    )
  })
})

describe('زمان‌بندی نمایش', () => {
  it('از امروز شروع می‌شود و روز دیگر تبلیغ‌ها و جای خالی همان روز را نشان می‌دهد', async () => {
    serve({
      '/ad-spaces/schedule': {
        month: '1405-10',
        label: 'دی ۱۴۰۵',
        dates: ['2026-12-28', '2026-12-29'],
        today: '2026-12-28',
        spaces: [
          {
            id: 2,
            name: 'نمایشگر لابی',
            kindLabel: 'نمایشگر دیجیتال',
            capacity: 1,
            isActive: true,
            used: [1, 0],
            bookings: [{ ...contract, shows: ['2026-12-28'] }],
          },
        ],
      },
    })
    show(<AdSchedulePage />)
    const list = await screen.findByRole('list', { name: 'تبلیغ‌های این روز' })
    expect(within(list).getByText('کافه')).toBeInTheDocument()
    expect(within(list).queryByRole('link')).toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'سه‌شنبه ۸ دی' }))
    expect(within(list).queryByText('کافه')).toBeNull()
    expect(within(list).getByRole('link', { name: /قرارداد از این روز/ })).toHaveAttribute(
      'href',
      '/ad-spaces/2?book=1&from=2026-12-29',
    )

    await userEvent.click(screen.getByRole('button', { name: 'ماه بعد' }))
    await waitFor(() =>
      expect(api).toHaveBeenCalledWith('/ad-spaces/schedule?month=1405-11', expect.anything()),
    )
  })
})

describe('گزارش', () => {
  it('جمع‌ها، اشغال هر فضا و جابه‌جایی نمودار بین درآمد و دریافتی', async () => {
    serve({
      '/ad-spaces/report': {
        year: 1405,
        totals: {
          contractedRial: 90_000_000,
          receivedRial: 60_000_000,
          owedRial: 30_000_000,
          contracts: 1,
          occupancy: 40,
          missedRial: 0,
        },
        months: [
          {
            period: '1405-10',
            label: 'دی ۱۴۰۵',
            contractedRial: 90_000_000,
            receivedRial: 60_000_000,
          },
        ],
        spaces: [
          {
            id: 2,
            name: 'نمایشگر لابی',
            kindLabel: 'نمایشگر دیجیتال',
            removed: false,
            contracts: 1,
            occupancy: 40,
            contractedRial: 90_000_000,
            receivedRial: 60_000_000,
            missedRial: 0,
          },
        ],
        kinds: [{ label: 'نمایشگر دیجیتال', total: 90_000_000 }],
        brands: [{ brand: 'کافه', contracts: 1, contractedRial: 90_000_000 }],
      },
    })
    show(<AdReportPage />)
    const table = await screen.findByRole('region', { name: 'عملکرد هر فضا' })
    expect(within(table).getByText('۴۰٪')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /دی ۱۴۰۵: ۹۰.۰۰۰.۰۰۰/ })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'پول دریافت‌شده' }))
    expect(screen.getByRole('button', { name: /دی ۱۴۰۵: ۶۰.۰۰۰.۰۰۰/ })).toBeInTheDocument()
  })
})
