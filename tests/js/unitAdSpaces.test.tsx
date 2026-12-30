import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  AdHistoryPage,
  AdSpaceDetailPage,
  AdSpaceFormPage,
  AdSpacesHome,
} from '@/features/operations/pages'
import { api } from '@/shared/lib/api'
import { alertInfo } from '@/shared/lib/alert'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/** خریدِ جای تبلیغ توسطِ واحد («جزئیات ۴»، بندِ ۱۰): انتخاب، شمارشِ معکوس، رها شدن، درگاه و رسید، و تاریخچه */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn(),
  ApiError: class extends Error {
    errors = {}
  },
}))
vi.mock('@/shared/lib/alert', async (original) => ({
  ...(await original<typeof import('@/shared/lib/alert')>()),
  alertInfo: vi.fn(),
  toastSuccess: vi.fn(),
}))

const space = {
  id: 5,
  name: 'نمایشگر لابی',
  kindLabel: 'نمایشگر دیجیتال',
  code: null,
  location: 'لابی',
  floor: null,
  widthCm: null,
  heightCm: null,
  isLit: true,
  description: null,
  cover: null,
  files: [],
  priceRial: 12_000_000,
  periodDays: 30,
  unitLimit: 1,
  places: [
    { no: 1, state: 'free', untilLabel: null },
    { no: 2, state: 'busy', untilLabel: null },
    { no: 3, state: 'taken', untilLabel: '۱۴۰۵/۱۱/۰۱' },
  ],
  freePlaces: 1,
  freeFromLabel: '۱۴۰۵/۱۱/۰۱',
}
const detail = {
  space,
  units: [{ id: 7, label: 'واحد ۴', left: 1 }],
  held: null as unknown,
  mine: [],
  onlineEnabled: true,
  card: { number: '6037991111111111', holder: 'مدیر', bank: 'ملی' },
}
const held = {
  id: 31,
  placeNo: 1,
  unitId: 7,
  title: null,
  secondsLeft: 600,
  onlineAction: '/ad-reservations/31/online',
}

let answers: Record<string, unknown> = {}

function show(at: string, role = 'owner') {
  useAuthStore.setState({
    user: { id: 1, role, managerPermissions: [] } as unknown as CurrentUser,
    isLoading: false,
  })
  return render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path="/ad-spaces" element={<AdSpacesHome />} />
          <Route path="/ad-spaces/history" element={<AdHistoryPage />} />
          <Route path="/ad-spaces/new" element={<AdSpaceFormPage />} />
          <Route path="/ad-spaces/:id" element={<AdSpaceDetailPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

const sent = (method: string) =>
  vi
    .mocked(api)
    .mock.calls.filter(([, init]) => (init as RequestInit | undefined)?.method === method)
    .map(([path, init]) => [path, (init as unknown as { body?: unknown }).body])

beforeEach(() => {
  answers = {
    '/my-ad-spaces/history': {
      data: [],
      meta: { currentPage: 1, lastPage: 1, total: 0 },
      summary: { paidRial: 0, refundDueRial: 0 },
      spaces: [{ value: 5, label: 'نمایشگر لابی' }],
    },
    '/my-ad-spaces/5': detail,
    '/my-ad-spaces': { data: [space] },
  }
  vi.mocked(alertInfo).mockReset()
  vi.mocked(api).mockReset()
  vi.mocked(api).mockImplementation((path: string, init) => {
    if ((init as RequestInit | undefined)?.method) return Promise.resolve({ message: 'شد' })
    const key = Object.keys(answers).find((k) => path.startsWith(k))
    return key ? Promise.resolve(answers[key]) : Promise.reject(new Error(path))
  })
  window.scrollTo = vi.fn()
})

describe('فضاهای تبلیغاتی', () => {
  it('مدیر دقیقاً دو کارت می‌بیند و واحد مستقیم خود فضاها را', async () => {
    const manager = show('/ad-spaces', 'complex_admin')
    expect(screen.getAllByRole('listitem')).toHaveLength(2)
    expect(screen.getByRole('link', { name: /ایجاد فضای تبلیغاتی/ })).toHaveAttribute(
      'href',
      '/ad-spaces/manage',
    )
    manager.unmount()

    show('/ad-spaces')
    const card = await screen.findByRole('link', { name: /نمایشگر لابی/ })
    expect(card).toHaveTextContent('۱ از ۳ جا خالی')
    expect(card).toHaveTextContent('برای ۳۰ روز')
    expect(screen.getByRole('link', { name: 'تاریخچه' })).toHaveAttribute(
      'href',
      '/ad-spaces/history',
    )
  })

  it('فقط جای خالی انتخاب می‌شود و همان لحظه برای واحد نگه داشته می‌شود', async () => {
    show('/ad-spaces/5')
    const places = await screen.findByRole('list', { name: 'جاها' })
    expect(within(places).getByRole('button', { name: /جای ۲، واحد دیگری/ })).toBeDisabled()
    expect(within(places).getByRole('button', { name: /جای ۳، گرفته شده/ })).toBeDisabled()

    answers['/my-ad-spaces/5'] = { ...detail, held }
    await userEvent.click(within(places).getByRole('button', { name: /جای ۱، خالی/ }))
    expect(sent('POST')).toEqual([['/my-ad-spaces/5/hold', { place: 1, unit_id: 7 }]])
    expect(await screen.findByRole('timer', { name: 'مهلت پرداخت' })).toHaveTextContent(
      /۱۰:۰۰|۰۹:۵/,
    )
    const pay = screen.getByRole('button', { name: /پرداخت ۱۲.۰۰۰.۰۰۰ ریال/ })
    expect(pay.closest('form')).toHaveAttribute('action', '/ad-reservations/31/online')
  })

  it('رفتن از صفحه جا را آزاد می‌کند، ولی پس از فرستادن رسید نه', async () => {
    answers['/my-ad-spaces/5'] = { ...detail, held }
    const page = show('/ad-spaces/5')
    await screen.findByRole('timer')
    page.unmount()
    await waitFor(() =>
      expect(sent('DELETE')).toEqual([['/my-ad-spaces/reservations/31', undefined]]),
    )

    vi.mocked(api).mockClear()
    const again = show('/ad-spaces/5')
    await userEvent.click(await screen.findByRole('button', { name: /کارت‌به‌کارت و رسید/ }))
    expect(screen.getByText('6037991111111111')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'فرستادن رسید برای مدیر' }))
    expect(screen.getByRole('alert')).toHaveTextContent('فایل رسید را انتخاب کنید.')
    await userEvent.upload(
      screen.getByLabelText('فایل رسید'),
      new File(['x'], 'resid.png', { type: 'image/png' }),
    )
    await userEvent.click(screen.getByRole('button', { name: 'فرستادن رسید برای مدیر' }))
    await waitFor(() => expect(sent('POST')).toHaveLength(1))
    expect(sent('POST')[0][0]).toBe('/my-ad-spaces/reservations/31/receipt')
    again.unmount()
    await new Promise((done) => setTimeout(done, 400))
    expect(sent('DELETE')).toEqual([])
  })

  it('با پایان مهلت به صفحه‌ی کارت‌ها برمی‌گردد و می‌گوید چرا', async () => {
    answers['/my-ad-spaces/5'] = { ...detail, held: { ...held, secondsLeft: 1 } }
    show('/ad-spaces/5')
    await screen.findByRole('timer')
    await act(() => new Promise((done) => setTimeout(done, 1600)))
    expect(await screen.findByRole('list', { name: 'فضاها' })).toBeInTheDocument()
    expect(alertInfo).toHaveBeenCalledWith('مهلت پرداخت تمام شد.', expect.any(String))
  })

  it('تاریخچه با سلکت‌ها و جستجو صدا زده می‌شود', async () => {
    show('/ad-spaces/history')
    await screen.findByText('هنوز رزرو یا خریدی ثبت نشده است.')
    await userEvent.selectOptions(screen.getByLabelText('سال'), '1405')
    await userEvent.selectOptions(screen.getByLabelText('ماه'), '7')
    await userEvent.selectOptions(screen.getByLabelText('روش پرداخت'), 'receipt')
    await userEvent.selectOptions(screen.getByLabelText('فضا'), '5')
    await waitFor(() =>
      expect(vi.mocked(api).mock.calls.at(-1)?.[0]).toBe(
        '/my-ad-spaces/history?q=&space=5&status=&method=receipt&period=1405-07&page=1',
      ),
    )
  })

  it('فرم مدیر سهم بیرون و تعرفه را خودش حساب می‌کند و قیمت همیشه لازم است', async () => {
    answers = {
      '/ad-spaces': { data: [], kinds: [{ value: 'billboard', label: 'بیلبورد' }] },
    }
    show('/ad-spaces/new', 'complex_admin')
    const total = await screen.findByLabelText('تعداد کل جاها')
    await userEvent.clear(total)
    await userEvent.type(total, '5')
    const units = screen.getByLabelText('چند جا برای واحدهای مجتمع')
    await userEvent.clear(units)
    await userEvent.type(units, '2')
    expect(screen.getByText('۳ جا')).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('نام فضا'), 'تابلو')
    await userEvent.selectOptions(screen.getByLabelText('نوع فضا'), 'billboard')
    await userEvent.click(screen.getByRole('button', { name: 'ایجاد فضا' }))
    expect(await screen.findByText('قیمت هر جا را بنویسید')).toBeInTheDocument()

    await userEvent.clear(units)
    await userEvent.type(units, '0')
    // یک قیمت برای همه؛ روزانه و ماهانه نوشته نمی‌شود، حساب می‌شود
    await userEvent.type(screen.getByLabelText('قیمت هر جا به ریال'), '15000000')
    const rates = screen.getByLabelText('تعرفه')
    expect(rates).toHaveTextContent(/روزانه:۵۰۰.۰۰۰ ریال/)
    expect(rates).toHaveTextContent(/ماهانه.*:۱۵.۰۰۰.۰۰۰ ریال/)
    expect(screen.queryByLabelText('هر واحد حداکثر چند جا')).not.toBeInTheDocument()
    expect(screen.getByText(/کارت این فضا برای واحدها فرستاده نمی‌شود/)).toBeInTheDocument()
  })
})
