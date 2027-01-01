import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactElement } from 'react'
import { MemoryRouter, Route, Routes, useNavigate } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  AdSpaceContractsPage,
  AdSpacesPage,
  ContractPersonPage,
  ContractsPage,
} from '@/features/operations/pages'
import { endAfter } from '@/features/operations/ads/BookingForm'
import { api } from '@/shared/lib/api'
import { promptText } from '@/shared/lib/alert'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/** قراردادها و فضاهای تبلیغاتی (۱۶/۱۱): جدولِ افراد یا پوشه‌های خودِ واحد، فرمِ مبالغ، و رزرو. قاعده‌ها در PHPUnit‌اند. */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn(),
  ApiError: class extends Error {
    errors = {}
  },
}))
vi.mock('@/shared/lib/alert', async (original) => ({
  ...(await original<typeof import('@/shared/lib/alert')>()),
  confirmAction: vi.fn(() => Promise.resolve(true)),
  promptText: vi.fn(),
  toastSuccess: vi.fn(),
}))

function show(page: ReactElement, path: string, at: string, role: CurrentUser['role']) {
  useAuthStore.setState({
    user: { id: 1, role, managerPermissions: [] } as unknown as CurrentUser,
    isLoading: false,
  })
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path={path} element={page} />
          <Route path="*" element={<p>جای دیگر</p>} />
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

const sent = (method: string) =>
  vi
    .mocked(api)
    .mock.calls.filter(([, init]) => (init as RequestInit | undefined)?.method === method)
    .map(([path, init]) => [path, (init as { body?: unknown }).body])

const emptyShelf = { path: [], folders: [], files: [] }

beforeEach(() => {
  vi.mocked(api).mockReset()
  vi.mocked(promptText).mockReset()
})

describe('قراردادها', () => {
  it('مدیر جدول افراد را می‌بیند و هر نفر به صفحه‌ی خودش می‌رود', async () => {
    serve({
      '/contracts/people': {
        data: [
          {
            id: 9,
            name: 'رها احمدی',
            phone: '09121112233',
            unit: 'واحد ۴',
            relation: 'مستاجر',
            ended: true,
            rentRial: 500_000_000,
          },
        ],
        meta: { currentPage: 1, lastPage: 1, total: 1 },
      },
    })
    show(<ContractsPage />, '/contracts', '/contracts', 'complex_admin')

    const link = await screen.findByRole('link', { name: 'رها احمدی' })
    expect(link).toHaveAttribute('href', '/contracts/people/9')
    expect(screen.getByText('رفته')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'قراردادهای دیگر' })).toHaveAttribute(
      'href',
      '/contracts/general',
    )
  })

  it('واحد فقط پوشه‌های خودش را دارد؛ پوشه‌ی جدید در همان پوشه‌ی باز ساخته می‌شود', async () => {
    serve({
      '/contracts/shelves/mine?folder=5': { ...emptyShelf, path: [{ id: 5, name: 'اجاره' }] },
      '/contracts/shelves/mine': { ...emptyShelf, folders: [{ id: 5, name: 'اجاره', items: 2 }] },
    })
    vi.mocked(promptText).mockResolvedValue('۱۴۰۵')
    show(<ContractsPage />, '/contracts', '/contracts', 'tenant')

    await userEvent.click(await screen.findByRole('button', { name: 'بازکردن پوشه‌ی اجاره' }))
    expect(await screen.findByText('این پوشه خالی است.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'اجاره' })).toHaveAttribute('aria-current', 'page')

    await userEvent.click(screen.getByRole('button', { name: 'پوشه‌ی جدید' }))
    await waitFor(() =>
      expect(sent('POST')).toEqual([
        ['/contracts/shelves/mine/folders', { name: '۱۴۰۵', parent_id: 5 }],
      ]),
    )
    expect(vi.mocked(api).mock.calls.some(([path]) => path.includes('/people'))).toBe(false)
  })

  /** «جزئیات ۸»، بندِ ۸: آیکون، نامِ پوشه در مسیر و دکمه‌ی بازگشتِ گوشی همه یک تاریخچه را می‌پیمایند */
  describe('بازگشت و جلو در پوشه‌ها', () => {
    const level = (ids: number[], child?: number) => ({
      ...emptyShelf,
      path: ids.map((id) => ({ id, name: `پوشه ${id}` })),
      folders: child ? [{ id: child, name: `پوشه ${child}`, items: 0 }] : [],
    })
    const shelves = {
      '/contracts/shelves/mine?folder=1': level([1], 2),
      '/contracts/shelves/mine?folder=2': level([1, 2], 3),
      '/contracts/shelves/mine?folder=3': level([1, 2, 3]),
      '/contracts/shelves/mine': level([], 1),
    }
    /** دکمه‌ی بازگشتِ گوشی یا مرورگر */
    let browser: ReturnType<typeof useNavigate>
    function Spy() {
      browser = useNavigate()
      return null
    }
    const current = (name: string) =>
      waitFor(() =>
        expect(
          within(screen.getByRole('navigation', { name: 'مسیر پوشه' })).getByRole('button', {
            current: 'page',
          }),
        ).toHaveTextContent(name),
      )
    const back = () => screen.getByRole('button', { name: 'بازگشت به پوشه‌ی قبلی' })
    const forward = () => screen.getByRole('button', { name: 'رفتن به پوشه‌ی بعدی' })
    const enter = async (id: number) =>
      userEvent.click(await screen.findByRole('button', { name: `بازکردن پوشه‌ی پوشه ${id}` }))

    function start(entries: string[]) {
      serve(shelves)
      useAuthStore.setState({
        user: { id: 1, role: 'owner', managerPermissions: [] } as unknown as CurrentUser,
        isLoading: false,
      })
      render(
        <QueryClientProvider
          client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
        >
          <MemoryRouter initialEntries={entries}>
            <Spy />
            <Routes>
              <Route path="/contracts" element={<ContractsPage />} />
              <Route path="*" element={<p>جای دیگر</p>} />
            </Routes>
          </MemoryRouter>
        </QueryClientProvider>,
      )
    }

    it('آیکون‌ها یک پوشه عقب و جلو می‌روند و در دو سر مسیر خاموش‌اند', async () => {
      start(['/contracts'])
      await current('همه‌ی پوشه‌ها')
      expect(back()).toBeDisabled()
      expect(forward()).toBeDisabled()

      await enter(1)
      await enter(2)
      await current('پوشه 2')
      await userEvent.click(back())
      await current('پوشه 1')
      await userEvent.click(forward())
      await current('پوشه 2')
      expect(forward()).toBeDisabled()
      await userEvent.click(back())
      await userEvent.click(back())
      await current('همه‌ی پوشه‌ها')
      expect(back()).toBeDisabled()
      expect(forward()).toBeEnabled()
    })

    it('دکمه‌ی بازگشت گوشی اول تا ابتدای مسیر می‌رود و بعد از صفحه بیرون', async () => {
      start(['/home', '/contracts'])
      await enter(1)
      await enter(2)
      await enter(3)
      await current('پوشه 3')
      // پرش با نامِ پوشه گامِ تازه نمی‌سازد
      await userEvent.click(screen.getByRole('button', { name: 'پوشه 1' }))
      await current('پوشه 1')
      await act(async () => browser(-1))
      await current('همه‌ی پوشه‌ها')
      await act(async () => browser(-1))
      expect(await screen.findByText('جای دیگر')).toBeInTheDocument()
    })

    it('پوشه‌ای که با نشانی مستقیم باز شده هم پله‌پله برمی‌گردد', async () => {
      start(['/home', '/contracts?folder=3'])
      await waitFor(() => expect(back()).toBeEnabled())
      await current('پوشه 3')
      await act(async () => browser(-1))
      await current('پوشه 2')
      await act(async () => browser(-2))
      await current('همه‌ی پوشه‌ها')
      await act(async () => browser(-1))
      expect(await screen.findByText('جای دیگر')).toBeInTheDocument()
    })
  })

  it('هر فایل با توضیح خودش فرستاده می‌شود', async () => {
    serve({ '/contracts/shelves/mine': emptyShelf })
    const { container } = show(<ContractsPage />, '/contracts', '/contracts', 'owner')
    await screen.findByText('هنوز پوشه یا فایلی نیست.')

    const input = container.querySelector('input[type=file]') as HTMLInputElement
    await userEvent.upload(input, [
      new File(['a'], 'a.pdf', { type: 'application/pdf' }),
      new File(['b'], 'b.pdf', { type: 'application/pdf' }),
    ])
    await userEvent.type(screen.getByLabelText('توضیح b.pdf'), 'ضامن')
    await userEvent.click(screen.getByRole('button', { name: 'بارگذاری ۲ فایل' }))

    await waitFor(() => expect(sent('POST')).toHaveLength(2))
    const bodies = sent('POST').map(([, body]) => body as FormData)
    expect(bodies.map((b) => [(b.get('file') as File).name, b.get('description')])).toEqual([
      ['a.pdf', null],
      ['b.pdf', 'ضامن'],
    ])
  })

  it('فرم مبالغ پایان قبل از شروع و مبلغ ناقص را نمی‌فرستد', async () => {
    serve({
      '/contracts/shelves': emptyShelf,
      '/contracts/people/9/terms': { message: 'ثبت شد.' },
      '/contracts/people/9': {
        person: { id: 9, name: 'رها احمدی', phone: '09121112233' },
        units: [{ unitId: 3, label: 'واحد ۴', relation: 'مستاجر', current: true, terms: null }],
      },
    })
    show(<ContractPersonPage />, '/contracts/people/:id', '/contracts/people/9', 'complex_admin')
    await userEvent.type(await screen.findByLabelText('اجاره‌بهای ماهانه (ریال)'), '500000')
    await userEvent.click(screen.getByRole('button', { name: 'افزودن مبلغ دیگر' }))
    await userEvent.click(screen.getByRole('button', { name: 'ذخیره‌ی مبالغ' }))
    expect(await screen.findByText('عنوان را بنویسید')).toBeInTheDocument()
    expect(sent('PUT')).toHaveLength(0)

    await userEvent.type(screen.getByLabelText('عنوان مبلغ'), 'ودیعه')
    await userEvent.type(screen.getByLabelText('مبلغ (ریال)'), '900000')
    await userEvent.click(screen.getByRole('button', { name: 'ذخیره‌ی مبالغ' }))
    await waitFor(() => expect(sent('PUT')).toHaveLength(1))
    expect(sent('PUT')[0]).toEqual([
      '/contracts/people/9/terms',
      {
        unit_id: 3,
        rent_rial: 500000,
        increase_rial: null,
        extras: [{ label: 'ودیعه', amount: 900000 }],
        starts_on: null,
        ends_on: null,
        note: null,
      },
    ])
  })
})

const space = {
  id: 2,
  name: 'بیلبورد ورودی',
  kind: 'billboard',
  kindLabel: 'بیلبورد',
  code: null,
  location: 'لابی',
  floor: null,
  widthCm: 300,
  heightCm: 150,
  isLit: true,
  description: null,
  capacity: 1,
  unitPlaces: 0,
  unitLimit: 1,
  dailyRial: null,
  priceRial: 20_000_000,
  periodDays: 30,
  monthlyRial: 20_000_000,
  isActive: true,
  usedToday: 0,
  unitFree: 0,
  outsideFree: 1,
  outsideFreeFromLabel: '۱۴۰۵/۱۰/۰۷',
  freeFrom: '2026-12-28',
  freeFromLabel: '۱۴۰۵/۱۰/۰۷',
  sold30: 0,
  freeDays30: 30,
  status: 'free',
  statusLabel: 'آزاد',
  statusColor: 'emerald',
  cover: null,
  files: [],
  booking: null,
}

describe('فضاهای تبلیغاتی', () => {
  it('پایان دوره روز قبل از همان روز ماه شمسی بعد است', () => {
    // ۱ فروردین ۱۴۰۵ + یک سال = ۲۹ اسفند ۱۴۰۵
    expect(endAfter('2026-03-21', 12)).toBe('2027-03-20')
    // ۳۱ شهریور ← مهرِ ۳۰ روزه
    expect(endAfter('2026-09-22', 1)).toBe('2026-10-21')
  })

  it('فهرست با وضعیت پالایش می‌شود', async () => {
    serve({
      '/ad-spaces': {
        kinds: [{ value: 'billboard', label: 'بیلبورد' }],
        data: [
          space,
          { ...space, id: 3, name: 'آسانسور', status: 'running', statusLabel: 'در حال نمایش' },
        ],
      },
    })
    show(<AdSpacesPage />, '/ad-spaces/list', '/ad-spaces/list', 'complex_admin')
    expect(await screen.findAllByRole('link', { name: /بیلبورد|آسانسور/ })).toHaveLength(2)
    await userEvent.click(screen.getByRole('button', { name: /در حال نمایش/ }))
    expect(screen.getAllByRole('link', { name: /بیلبورد|آسانسور/ })).toHaveLength(1)
  })

  it('مدت با یک دکمه تاریخ و مبلغ را پر می‌کند و رزرو بدون برند نمی‌رود', async () => {
    serve({
      '/ad-spaces/2/bookings': { message: 'ثبت شد.' },
      '/ad-spaces/contracts': { data: [], meta: { currentPage: 1, lastPage: 1, total: 0 } },
      '/ad-spaces/2/contracts': { space, data: [] },
    })
    show(
      <AdSpaceContractsPage />,
      '/ad-spaces/:id/contracts',
      '/ad-spaces/2/contracts?book=1',
      'complex_admin',
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'سه ماه' }))
    expect(within(dialog).getByText(/^۶۰.۰۰۰.۰۰۰ ریال$/)).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'ثبت قرارداد' }))
    expect(await within(dialog).findByText('نام برند را بنویسید')).toBeInTheDocument()
    expect(sent('POST')).toHaveLength(0)

    await userEvent.type(within(dialog).getByLabelText('نام برند'), 'کافه')
    await userEvent.type(within(dialog).getByLabelText('شماره موبایل یا شماره دفتر'), '02155667788')
    await userEvent.click(within(dialog).getByRole('button', { name: 'ثبت قرارداد' }))
    await waitFor(() => expect(sent('POST')).toHaveLength(1))
    expect(sent('POST')[0][1]).toMatchObject({ brand: 'کافه', contact_phone: '02155667788' })
  })
})
