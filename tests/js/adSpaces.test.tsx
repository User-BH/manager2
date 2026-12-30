import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactElement } from 'react'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  AdContractsPage,
  AdReportPage,
  AdSchedulePage,
  AdSpaceContractsPage,
  AdSpaceDetailPage,
  AdSpaceUnitsPage,
} from '@/features/operations/pages'
import { quote, sizeLabel, tariff } from '@/features/operations/ads/adParts'
import { api } from '@/shared/lib/api'
import { confirmAction, promptText } from '@/shared/lib/alert'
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
  confirmAction: vi.fn(),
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
  showDays: 'شنبه، یکشنبه',
  showHours: 'ساعت ۰۸:۰۰ تا ۱۴:۰۰',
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
  priceRial: 15_000_000,
  periodDays: 30,
  unitLimit: 1,
  dailyRial: 500_000,
  monthlyRial: 15_000_000,
  isActive: true,
  status: 'running',
  statusLabel: 'در حال نمایش',
  statusColor: 'sky',
  usedToday: 1,
  unitFree: 0,
  outsideFree: 1,
  outsideFreeFromLabel: '۱۴۰۵/۱۰/۰۸',
  sold30: 50,
  freeDays30: 30,
  files: [],
  booking: null,
}

const EMPTY = { data: [], meta: { currentPage: 1, lastPage: 1, total: 0 } }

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
  const price = { priceRial: 15_000_000, periodDays: 30 }

  it('ماهانه دقیقاً همان قیمت سی‌روزه است و بقیه به نسبت روز', () => {
    expect([tariff(price, 1), tariff(price, 30)]).toEqual([500_000, 15_000_000])
    // ۱ تا ۳۰ دی، فروردین ۳۱روزه، دی تا اسفند ۲۹روزه، یک ماه و پنج روز
    expect(quote(price, '2026-12-22', '2027-01-20')).toBe(15_000_000)
    expect(quote(price, '2026-03-21', '2026-04-20')).toBe(15_000_000)
    expect(quote(price, '2026-12-22', '2027-03-20')).toBe(45_000_000)
    expect(quote(price, '2026-12-22', '2027-01-25')).toBe(17_500_000)
    expect(quote(price, '2026-12-22', '2026-12-22')).toBe(500_000)
    expect(quote({ priceRial: 40_000_000, periodDays: 90 }, '2026-12-22', '2027-03-20')).toBe(
      40_000_000,
    )
  })

  it('بی قیمت یا با تاریخ برعکس مبلغی نمی‌گوید', () => {
    expect(quote({ priceRial: null, periodDays: null }, '2026-12-22', '2027-01-20')).toBeNull()
    expect(quote(price, '2026-12-22', '2026-12-21')).toBeNull()
    expect(sizeLabel({ widthCm: 300, heightCm: 150 })).toBe('۳ × ۱٫۵ متر')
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
    expect(within(card).getByText(/شنبه، یکشنبه، ساعت ۰۸:۰۰ تا ۱۴:۰۰/)).toBeInTheDocument()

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
    expect(await screen.findByTestId('where')).toHaveTextContent('/ad-spaces/2/contracts?edit=9')
  })

  it('تمدید همان برند و ساعت را می‌آورد و از فردای پایان شروع می‌شود', async () => {
    serve({
      '/ad-spaces/2/bookings': { message: 'شد' },
      '/ad-spaces/contracts': EMPTY,
      '/ad-spaces/2/contracts': { space, data: [contract] },
    })
    show(<AdSpaceContractsPage />, '/ad-spaces/:id/contracts', '/ad-spaces/2/contracts')
    await userEvent.click(await screen.findByRole('button', { name: 'تمدید قرارداد کافه' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText('نام برند')).toHaveValue('کافه')
    expect(within(dialog).getByLabelText('شماره قرارداد (اختیاری)')).toHaveValue('')
    // مبلغ جای نوشتن ندارد؛ از تعرفه می‌آید
    expect(within(dialog).queryByLabelText(/مبلغ/)).toBeNull()
    await userEvent.click(within(dialog).getByRole('button', { name: 'یک ماه' }))
    expect(within(dialog).getByText(/^۱۵.۰۰۰.۰۰۰ ریال$/)).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'ثبت قرارداد' }))
    await waitFor(() =>
      expect(posted('/ad-spaces/2/bookings')).toMatchObject([
        {
          starts_on: '2099-01-21',
          show_weekdays: [6, 0],
          show_from: '08:00',
          show_to: '14:00',
        },
      ]),
    )
    expect(posted('/ad-spaces/2/bookings')[0]).not.toHaveProperty('amount_rial')
  })

  it('فضای پر قرارداد تازه نمی‌پذیرد و می‌گوید کی خالی می‌شود', async () => {
    serve({
      '/ad-spaces/contracts': EMPTY,
      '/ad-spaces/2/contracts': { space: { ...space, outsideFree: 0 }, data: [contract] },
    })
    show(<AdSpaceContractsPage />, '/ad-spaces/:id/contracts', '/ad-spaces/2/contracts')
    const add = await screen.findByRole('button', { name: 'قرارداد تازه' })
    expect(add).toHaveAttribute('aria-disabled', 'true')
    expect(add).toHaveAttribute('title', 'فضا پر است و از ۱۴۰۵/۱۰/۰۸ خالی می‌شود.')
    await userEvent.click(add)
    expect(screen.queryByRole('dialog')).toBeNull()
    // قراردادِ برقرار دکمه‌ی حذف ندارد
    expect(screen.queryByRole('button', { name: 'حذف کارت کافه' })).toBeNull()
  })

  it('ورودی‌های قرارداد با الگو سنجیده می‌شوند و حرف در شماره نمی‌نشیند', async () => {
    serve({
      '/ad-spaces/contracts': EMPTY,
      '/ad-spaces/2/contracts': { space, data: [] },
    })
    show(<AdSpaceContractsPage />, '/ad-spaces/:id/contracts', '/ad-spaces/2/contracts')
    await userEvent.click(await screen.findByRole('button', { name: 'قرارداد تازه' }))
    const dialog = await screen.findByRole('dialog')
    const phone = within(dialog).getByLabelText('شماره موبایل یا شماره دفتر')
    await userEvent.type(phone, 'ab۰۹۱۲cd')
    expect(phone).toHaveValue('0912')
    await userEvent.type(within(dialog).getByLabelText('نام برند'), '1234')
    await userEvent.type(within(dialog).getByLabelText('نام رابط (اختیاری)'), 'سارا 1')
    await userEvent.click(within(dialog).getByRole('button', { name: 'ثبت قرارداد' }))
    expect(await within(dialog).findByText(/نام برند باید حرف داشته باشد/)).toBeInTheDocument()
    expect(within(dialog).getByText('نام را فقط با حروف بنویسید')).toBeInTheDocument()
    expect(within(dialog).getByText(/شماره موبایل \(مثل/)).toBeInTheDocument()
    expect(posted('/ad-spaces/2/bookings')).toEqual([])
  })

  it('کارت لغوشده حذف می‌شود ولی در تاریخچه می‌ماند', async () => {
    const cancelled = {
      ...contract,
      statusLabel: 'لغو شده',
      cancelReason: 'انصراف',
      canEdit: false,
      isOver: true,
    }
    serve({
      '/ad-spaces/bookings/9/card': { message: 'شد' },
      '/ad-spaces/contracts': { ...EMPTY, data: [cancelled] },
      '/ad-spaces/2/contracts': { space, data: [cancelled] },
    })
    vi.mocked(confirmAction).mockResolvedValue(true)
    show(<AdSpaceContractsPage />, '/ad-spaces/:id/contracts', '/ad-spaces/2/contracts')
    const history = await screen.findByRole('list', { name: 'تاریخچه' })
    expect(await within(history).findAllByText('کافه')).not.toHaveLength(0)
    expect(within(history).queryByRole('button', { name: 'حذف کارت کافه' })).toBeNull()
    await userEvent.click(await screen.findByRole('button', { name: 'حذف کارت کافه' }))
    await waitFor(() =>
      expect(api).toHaveBeenCalledWith('/ad-spaces/bookings/9/card', { method: 'DELETE' }),
    )
  })
})

describe('صفحه‌ی یک فضا', () => {
  it('فقط خلاصه‌ی دو بخش را دارد، نه کارت‌ها و فایل‌ها', async () => {
    serve({
      '/ad-spaces/2': {
        space: { ...space, capacity: 3, unitPlaces: 2, unitFree: 1 },
        outside: {
          total: 4,
          running: 1,
          upcoming: 0,
          amountRial: 45_000_000,
          owedRial: 0,
          nextEnd: { name: 'کافه', label: '۱۴۰۵/۱۰/۳۰' },
        },
        units: { bought: 0, waiting: 0, total: 0, paidRial: 0, refundRial: 0, nextEnd: null },
        history: [],
      },
    })
    show(<AdSpaceDetailPage />, '/ad-spaces/:id', '/ad-spaces/2')
    expect(await screen.findByText('۴ قرارداد')).toBeInTheDocument()
    expect(screen.getByText('۲ از ۳؛ ۱ برای واحدها؛ ۱ برای بیرون')).toBeInTheDocument()
    expect(screen.getByText(/^۱۵.۰۰۰.۰۰۰ ریال$/)).toBeInTheDocument()
    expect(screen.queryByText(/فایل‌های فضا/)).toBeNull()
    expect(screen.getByRole('link', { name: 'مشاهده کل جاهای واحدها و خریدارها' })).toHaveAttribute(
      'href',
      '/ad-spaces/2/units',
    )
    expect(screen.getByRole('link', { name: 'مشاهده قراردادهای بیرون از مجتمع' })).toHaveAttribute(
      'href',
      '/ad-spaces/2/contracts',
    )
  })

  it('خریدارها: تایید رسید و حذف کارت تمام‌شده', async () => {
    const row = {
      id: 5,
      spaceId: 2,
      spaceName: 'نمایشگر لابی',
      spaceRemoved: false,
      placeNo: 1,
      unitLabel: 'واحد ۲۱',
      person: 'علی',
      phone: null,
      status: 'review',
      statusLabel: 'منتظر تایید رسید',
      statusColor: 'sky',
      isLive: true,
      amountRial: 15_000_000,
      days: 30,
      title: null,
      note: null,
      startLabel: null,
      endLabel: null,
      closeReason: null,
      createdAt: '۱۴۰۵/۱۰/۰۱',
      orders: [],
    }
    const over = { ...row, id: 6, unitLabel: 'واحد ۲۲', isLive: false, status: 'confirmed' }
    serve({
      '/ad-spaces/reservations/': { message: 'شد' },
      '/ad-spaces/history': EMPTY,
      '/ad-spaces/2/reservations': {
        space,
        places: [{ no: 1, state: 'taken', untilLabel: null }],
        data: [row, { ...over, canRemove: true }],
      },
    })
    vi.mocked(confirmAction).mockResolvedValue(true)
    show(<AdSpaceUnitsPage />, '/ad-spaces/:id/units', '/ad-spaces/2/units')
    await userEvent.click(await screen.findByRole('button', { name: 'تایید رسید واحد ۲۱' }))
    await waitFor(() => expect(posted('/ad-spaces/reservations/5/approve')).toHaveLength(1))
    expect(screen.queryByRole('button', { name: 'حذف کارت واحد ۲۱' })).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: 'حذف کارت واحد ۲۲' }))
    await waitFor(() =>
      expect(api).toHaveBeenCalledWith('/ad-spaces/reservations/6/card', { method: 'DELETE' }),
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
            outsidePlaces: 1,
            outsideUsed: [1, 0],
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
      '/ad-spaces/2/contracts?book=1&from=2026-12-29',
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
