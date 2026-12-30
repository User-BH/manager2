import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactElement } from 'react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  AmenitiesPage,
  AmenityBookingPage,
  AmenityFormPage,
  ComplaintDetailPage,
  ComplaintSendPage,
  ComplaintsHome,
  ComplaintsReceivedPage,
  IncidentsHome,
  RulesPage,
  ServicesHome,
  ServicesManagePage,
} from '@/features/operations/pages'
import { api } from '@/shared/lib/api'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/** صفحه‌های امورِ عمومی (۱۶/۱۰): کارتِ بسته، تابلوی آیین‌نامه، گفت‌وگوی شکایت و نوبتِ مشاع. قاعده‌ها در PHPUnit‌اند. */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn(),
  ApiError: class extends Error {
    errors = {}
  },
}))
vi.mock('@/shared/lib/alert', async (original) => ({
  ...(await original<typeof import('@/shared/lib/alert')>()),
  confirmAction: vi.fn(() => Promise.resolve(true)),
  toastSuccess: vi.fn(),
}))

const meta = { current_page: 1, last_page: 1, per_page: 20, total: 1 }

function show(page: ReactElement, path = '/x', at = '/x', user: Partial<CurrentUser> = {}) {
  useAuthStore.setState({
    user: { id: 1, role: 'tenant', managerPermissions: [], ...user } as CurrentUser,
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

const amenity = {
  id: 7,
  name: 'استخر',
  kind: 'pool',
  kindLabel: 'استخر',
  description: null,
  location: null,
  cover: null,
  files: [],
  schedule: { 6: { from: '08:00', to: '10:00' } },
  days: ['شنبه'],
  slotMinutes: 60,
  gapMinutes: 0,
  capacity: 1,
  slotsPerDay: 1,
  limitDays: null,
  limitPeriod: null,
  advanceDays: 14,
  cancelHours: 0,
  externalUrl: null,
  isActive: true,
}

// آکولاد لازم است: مقدارِ برگشتیِ beforeEach را Vitest پس از آزمون صدا می‌زند
beforeEach(() => {
  vi.mocked(api).mockReset()
})

describe('کارت «ایجاد…»', () => {
  it('برای واحد بدون مجوز لینک نیست و دلیل دارد؛ با مجوز باز می‌شود', () => {
    const view = show(<ServicesHome />)
    expect(screen.queryByRole('link', { name: /ایجاد سرویس دوره‌ای/ })).toBeNull()
    expect(screen.getByText(/این کار با مدیر مجتمع است/)).toBeInTheDocument()
    view.unmount()

    show(<ServicesHome />, '/x', '/x', { managerPermissions: ['periodic_services'] })
    expect(screen.getByRole('link', { name: /ایجاد سرویس دوره‌ای/ })).toHaveAttribute(
      'href',
      '/services/manage',
    )
  })

  it('آدرس مستقیم هم بدون مجوز چیزی نمی‌خواند', () => {
    show(<ServicesManagePage />, '/x', '/x', { managerPermissions: ['guards'] })
    expect(screen.getByText('این بخش برای شما باز نیست.')).toBeInTheDocument()
    expect(api).not.toHaveBeenCalled()
  })
})

describe('کارت‌های خسارت و شکایت', () => {
  it('مدیر «دریافتی» و «ایجاد» دارد؛ واحد سه کارت، که دو تای آخر با مجوز باز می‌شوند', () => {
    const hrefs = () => screen.queryAllByRole('link').map((a) => a.getAttribute('href'))
    const primary = show(<IncidentsHome />, '/x', '/x', { role: 'complex_admin' })
    expect(hrefs()).toEqual(['/incidents/received', '/incidents/manage'])
    expect(screen.getByText('خسارات و حوادث دریافتی')).toBeInTheDocument()
    primary.unmount()

    const unit = show(<ComplaintsHome />)
    expect(hrefs()).toEqual(['/complaints/list'])
    expect(screen.getByText('ایجاد شکایات')).toBeInTheDocument()
    expect(screen.getByText('شکایات دریافتی')).toBeInTheDocument()
    unit.unmount()

    show(<ComplaintsHome />, '/x', '/x', { managerPermissions: ['complaints'] })
    expect(hrefs()).toEqual(['/complaints/list', '/complaints/manage', '/complaints/received'])
  })
})

describe('پلن', () => {
  it('شکایت بدون پلن حرفه‌ای راه ارتقا نشان می‌دهد و چیزی نمی‌خواند', () => {
    show(<ComplaintsReceivedPage />, '/x', '/x', { role: 'complex_admin', entitlements: [] })
    expect(screen.getByText(/حرفه‌ای/)).toBeInTheDocument()
    expect(api).not.toHaveBeenCalled()
  })
})

describe('تابلوی آیین‌نامه', () => {
  it('واحد خود تابلو را می‌بیند: قانون، ساعت و PDF دانلودشدنی', async () => {
    serve({
      '/rules': {
        hours: {
          days: [
            { day: 6, label: 'شنبه', from: '08:00', to: '20:00' },
            { day: 5, label: 'جمعه', from: null, to: null },
          ],
          week: {},
          note: null,
          updatedAt: '',
        },
        rules: [
          {
            id: 1,
            kind: 'rule',
            title: 'سکوت شبانه',
            body: 'از ۲۳',
            publishedAt: '',
            files: [
              {
                id: 4,
                kind: 'file',
                name: 'rules.pdf',
                size: 2048,
                description: null,
                isPdf: true,
                url: '/api/v1/rules/files/4',
              },
            ],
          },
        ],
        data: [],
        meta,
      },
    })
    show(<RulesPage />)

    expect(await screen.findByRole('heading', { name: 'سکوت شبانه' })).toBeInTheDocument()
    expect(screen.getByText('۰۸:۰۰ تا ۲۰:۰۰')).toBeInTheDocument()
    expect(screen.getByText('تعطیل')).toBeInTheDocument()
    // کارتِ بسته فایل را نشان نمی‌دهد؛ کلیک بازش می‌کند
    expect(screen.queryByRole('link', { name: 'دانلود' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /سکوت شبانه/ }))
    const link = screen.getByRole('link', { name: 'دانلود' })
    expect(link).toHaveAttribute('href', '/api/v1/rules/files/4?download=1')
    expect(link).toHaveAttribute('download', 'rules.pdf')
  })

  it('مدیر دو کارت می‌بیند، نه خود تابلو', () => {
    show(<RulesPage />, '/x', '/x', { role: 'complex_admin' })
    expect(screen.getAllByRole('link').map((a) => a.getAttribute('href'))).toEqual([
      '/rules/board',
      '/rules/manage',
    ])
  })
})

describe('شکایات', () => {
  const options = {
    categories: [{ value: 'noise', label: 'سر و صدا' }],
    severities: [{ value: 'normal', label: 'عادی' }],
    statuses: [],
    units: [
      { value: 4, label: 'واحد ۴' },
      { value: 5, label: 'واحد ۵' },
    ],
    people: [
      { value: 1, label: 'سارا، مدیر' },
      { value: 2, label: 'پروانه، واحد ۴' },
    ],
  }

  it('مدیر رسیده‌ها را با نام و واحد می‌بیند و از سرور فقط همان‌ها را می‌خواهد', async () => {
    serve({
      '/complaints': {
        data: [
          {
            id: 3,
            number: 'SH-0003',
            title: 'سر و صدا',
            categoryLabel: 'مزاحمت',
            severityLabel: 'عادی',
            status: 'registered',
            statusLabel: 'ثبت‌شده',
            statusColor: 'sky',
            occurredOn: '',
            createdAt: '',
            unitLabel: 'واحد ۴',
            fromManager: false,
            visibilityLabel: '',
            sender: 'پروانه از واحد ۷',
            mine: false,
          },
        ],
        meta,
        can: { manage: true },
        options,
      },
    })
    show(<ComplaintsReceivedPage />, '/x', '/x', { role: 'complex_admin' })

    expect(await screen.findByText('از طرف: پروانه از واحد ۷')).toBeInTheDocument()
    expect(vi.mocked(api).mock.calls[0][0]).toContain('box=received')
    // مدیرِ اصلی برای خودش شکایت ثبت نمی‌کند
    expect(screen.queryByRole('link', { name: 'ثبت شکایت' })).toBeNull()
  })

  it('مدیر واحدهای مرتبط و مسئولان را با تیک برمی‌گزیند و فایل‌ها با هم می‌روند', async () => {
    serve({
      '/complaints/9/attachments': { message: 'ok' },
      '/complaints/send': { message: 'فرستاده شد', id: 9 },
      '/complaints': { data: [], meta, can: { manage: true }, options },
    })
    show(<ComplaintSendPage />, '/x', '/x', { role: 'complex_admin' })

    await userEvent.type(await screen.findByLabelText('عنوان'), 'سر و صدا')
    await userEvent.selectOptions(screen.getByLabelText('دسته'), 'noise')
    await userEvent.type(screen.getByLabelText('شرح'), 'شرح کامل')
    await userEvent.selectOptions(screen.getByLabelText('واحد مرتبط'), 'units')
    await userEvent.selectOptions(screen.getByLabelText('مسئول پیگیری'), 'people')
    await userEvent.click(screen.getByRole('button', { name: 'ثبت و ارسال' }))
    expect(await screen.findByText('حداقل یک واحد انتخاب کنید.')).toBeInTheDocument()
    expect(screen.getByText('حداقل یک مسئول انتخاب کنید.')).toBeInTheDocument()
    expect(sent('POST')).toHaveLength(0)

    await userEvent.click(screen.getByRole('checkbox', { name: 'واحد ۴' }))
    await userEvent.click(screen.getByRole('checkbox', { name: 'واحد ۵' }))
    await userEvent.click(screen.getByRole('checkbox', { name: 'سارا، مدیر' }))
    await userEvent.upload(document.querySelector<HTMLInputElement>('input[type=file]')!, [
      new File(['a'], 'a.png', { type: 'image/png' }),
      new File(['b'], 'b.png', { type: 'image/png' }),
    ])
    await userEvent.click(screen.getByRole('button', { name: 'ثبت و ارسال' }))
    await waitFor(() => expect(sent('POST')).toHaveLength(2))
    expect((sent('POST')[0][1] as { body: Record<string, unknown> }).body).toMatchObject({
      related_unit_ids: [4, 5],
      assignee_ids: [1],
      visibility: 'all',
    })
    const form = (sent('POST')[1][1] as { body: FormData }).body
    expect(form.getAll('attachments[]')).toHaveLength(2)
  })

  it('پاسخ آماده بدون متن هم فرستاده می‌شود', async () => {
    serve({
      '/complaints/3/messages': { message: 'ok' },
      '/complaints/3': {
        incident: {
          id: 3,
          number: 'SH-0003',
          title: 'سر و صدا',
          description: 'شرح',
          status: 'registered',
          statusLabel: 'ثبت‌شده',
          statusColor: 'sky',
          visibility: 'managers',
          fromManager: false,
          attachments: [],
          canAttach: false,
          canWrite: true,
        },
        messages: [],
        history: [],
        people: options.people,
        currency: 'ریال',
        quickReplies: ['بررسی می‌کنیم', 'برطرف شد'],
      },
    })
    show(<ComplaintDetailPage />, '/complaints/:id', '/complaints/3', { role: 'complex_admin' })

    await userEvent.click(await screen.findByRole('button', { name: 'برطرف شد' }))
    await userEvent.click(screen.getByRole('button', { name: 'ارسال' }))
    await waitFor(() => expect(sent('POST')).toHaveLength(1))
    expect(sent('POST')[0]).toEqual([
      '/complaints/3/messages',
      { method: 'POST', body: { body: null, tags: ['برطرف شد'], member_id: null } },
    ])

    // رسیدگی: مبلغ فقط عدد می‌پذیرد و مسئولان با تیک ثبت می‌شوند («جزئیات ۵»، بندِ ۱۰)
    await userEvent.type(screen.getByLabelText('هزینه (ریال)'), '-۲۵ab۰')
    await userEvent.click(screen.getByRole('button', { name: 'ثبت هزینه' }))
    await waitFor(() => expect(sent('PATCH')).toHaveLength(1))
    await userEvent.selectOptions(screen.getByLabelText('مسئول پیگیری'), 'people')
    await userEvent.click(screen.getByRole('checkbox', { name: 'پروانه، واحد ۴' }))
    await userEvent.click(screen.getByRole('button', { name: 'ثبت مسئولین' }))
    await waitFor(() => expect(sent('PATCH')).toHaveLength(2))
    expect(sent('PATCH').map(([, o]) => (o as { body: unknown }).body)).toEqual([
      { cost: 250 },
      { assignee_ids: [2] },
    ])
  })
})

describe('مشاعات', () => {
  it('بدون تصویر، منظره‌ی همان نوع گذاشته می‌شود و مشاع غیرفعال در رزرو نیست', async () => {
    serve({
      '/amenities': {
        data: [amenity, { ...amenity, id: 8, name: 'سونا', isActive: false }],
        can: { manage: false },
        kinds: [],
      },
    })
    const { container } = show(<AmenitiesPage />)

    expect(await screen.findByRole('link', { name: /استخر/ })).toHaveAttribute(
      'href',
      '/amenities/7',
    )
    expect(container.querySelector('[data-default-cover="pool"]')).not.toBeNull()
    expect(screen.queryByText('سونا')).toBeNull()
  })

  it('پر، گذشته و نوبت خودم بسته‌اند؛ نوبت خالی همان روز و ساعت را می‌فرستد', async () => {
    const slot = { left: 1, mine: false, past: false }
    serve({
      '/amenities/7/bookings': { message: 'ok' },
      '/amenities/7': {
        amenity,
        days: [
          {
            date: '2026-12-26',
            label: '۵ دی',
            weekday: 'شنبه',
            slots: [
              { ...slot, start: '08:00', end: '09:00', left: 0 },
              { ...slot, start: '09:00', end: '10:00' },
              { ...slot, start: '10:00', end: '11:00', past: true },
              { ...slot, start: '11:00', end: '12:00', left: 0, mine: true },
            ],
          },
        ],
        from: '2026-12-26',
        previous: null,
        next: '2027-01-02',
      },
    })
    show(<AmenityBookingPage />, '/amenities/:id', '/amenities/7')

    const slots = within(await screen.findByRole('list', { name: 'نوبت‌های شنبه' }))
    expect(slots.getByRole('button', { name: '08:00 تا 09:00، پر' })).toBeDisabled()
    expect(slots.getByRole('button', { name: '10:00 تا 11:00، گذشته' })).toBeDisabled()
    expect(slots.getByRole('button', { name: '11:00 تا 12:00، نوبت شما' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'هفته‌ی قبل' })).toBeDisabled()

    await userEvent.click(slots.getByRole('button', { name: '09:00 تا 10:00، خالی' }))
    await waitFor(() => expect(sent('POST')).toHaveLength(1))
    expect(sent('POST')[0]).toEqual([
      '/amenities/7/bookings',
      { method: 'POST', body: { date: '2026-12-26', time: '09:00' } },
    ])
  })

  it('فرم بدون روز کاری فرستاده نمی‌شود و ساعت‌ها با کلید روز سرور می‌روند', async () => {
    serve({ '/amenities': { data: [], can: { manage: true }, kinds: [], message: 'ok', id: 9 } })
    show(<AmenityFormPage />, '/x', '/x', { role: 'complex_admin' })

    await userEvent.type(await screen.findByLabelText('نام مشاع'), 'سالن ورزشی')
    // تا «بدون لینک» نباشد روز، ساعت و قاعده بسته است («جزئیات ۵»، بندِ ۱۱)
    expect(screen.getByRole('checkbox', { name: 'یکشنبه' })).toBeDisabled()
    expect(screen.getByLabelText('ظرفیت هم‌زمان (نفر)')).toBeDisabled()
    await userEvent.selectOptions(screen.getByLabelText('نوع رزرو'), 'link')
    expect(screen.getByLabelText('لینک سایت رزرو')).toBeEnabled()
    expect(screen.getByRole('checkbox', { name: 'یکشنبه' })).toBeDisabled()
    await userEvent.selectOptions(screen.getByLabelText('نوع رزرو'), 'inside')
    await userEvent.clear(screen.getByLabelText('ظرفیت هم‌زمان (نفر)'))
    await userEvent.type(screen.getByLabelText('ظرفیت هم‌زمان (نفر)'), '-۴')
    expect(screen.getByLabelText('ظرفیت هم‌زمان (نفر)')).toHaveValue('4')
    await userEvent.selectOptions(screen.getByLabelText('سقف هر نفر در دوره'), 'custom')
    await userEvent.type(screen.getByLabelText('طول دوره (روز)'), '۴۵')
    await userEvent.click(screen.getByRole('button', { name: 'ایجاد مشاع' }))
    expect(await screen.findByText('حداقل یک روز را انتخاب کنید.')).toBeInTheDocument()
    expect(sent('POST')).toHaveLength(0)

    await userEvent.click(screen.getByRole('checkbox', { name: 'یکشنبه' }))
    await userEvent.click(screen.getByRole('button', { name: 'ایجاد مشاع' }))
    await waitFor(() => expect(sent('POST')).toHaveLength(1))
    expect((sent('POST')[0][1] as { body: Record<string, unknown> }).body).toMatchObject({
      name: 'سالن ورزشی',
      schedule: { 0: { from: '08:00', to: '20:00' } },
      capacity: '4',
      external_url: null,
      limit_period: 45,
      limit_days: 2,
    })
  })
})
