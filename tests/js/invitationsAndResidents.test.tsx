import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * رابطِ «دعوت»، «ساکنین» و «دفترچه تلفن» (مرحلهٔ ۱۶ · فاز ۶). قاعده‌ها در سرورند (`InvitationsAndResidentsTest`،
 * `CommunityContactsTest`)؛ این‌جا سنجیده می‌شود که رابط همان را می‌فرستد و چیزی را بی تأییدِ مدیر نمی‌فرستد.
 */
const calls = vi.hoisted(() => ({
  list: [] as { path: string; options?: { method?: string; body?: unknown } }[],
}))
const routes = vi.hoisted((): { map: Record<string, unknown> } => ({ map: {} }))
const confirmAction = vi.hoisted(() => vi.fn(() => Promise.resolve(true)))

vi.mock('@/shared/lib/api', () => ({
  ApiError: class ApiError extends Error {
    errors: Record<string, string[]> = {}
    fieldError = (field: string) => this.errors[field]?.[0]
  },
  api: vi.fn((path: string, options?: { method?: string; body?: unknown }) => {
    calls.list.push({ path, options })
    const method = options?.method ?? 'GET'
    const key = Object.keys(routes.map)
      .filter((k) => `${method} ${path}`.startsWith(k))
      .sort((a, b) => b.length - a.length)[0]
    const value = key ? routes.map[key] : {}
    return value instanceof Error ? Promise.reject(value) : Promise.resolve(value)
  }),
}))
vi.mock('@/shared/lib/alert', () => ({
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  alertError: vi.fn(),
  confirmAction,
}))

const { SendInvitationsPage } = await import('@/features/residents/SendInvitationsPage')
const { ReceivedRequestsPage } = await import('@/features/residents/ReceivedRequestsPage')
const { ResidentsPage } = await import('@/features/residents/ResidentsPage')
const { PhoneBookPage } = await import('@/features/residents/phone-book/PhoneBookPage')
const { ResidentOverviewPage } = await import('@/features/information/ResidentOverviewPage')

function show(node: React.ReactNode, at = '/', path = '*') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path={path} element={node} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}
const sent = (method: string, path: string) =>
  calls.list.filter((c) => c.path.startsWith(path) && c.options?.method === method)
const page = { currentPage: 1, lastPage: 1, total: 2 }

beforeEach(() => {
  calls.list = []
  confirmAction.mockClear().mockResolvedValue(true)
  routes.map = {
    'GET /sent-invitations': { data: [], meta: page },
    'GET /sent-invitations/bulk': { maxRows: 20, canSendSms: false, smsBlockReason: 'سهمیه تمام.' },
    'POST /sent-invitations/bulk': { message: '۲ دعوت ساخته شد.', results: [], smsNote: null },
  }
})

describe('ارسال دعوت', () => {
  it('اول تعداد، بعد همان تعداد خانه؛ فقط شماره می‌رود، نه نقش و نه واحد', async () => {
    const user = userEvent.setup()
    show(<SendInvitationsPage />)

    await user.type(await screen.findByLabelText('به چند نفر دعوت می‌فرستید؟'), '۳')
    await user.click(screen.getByRole('button', { name: 'تأیید' }))
    const cells = screen.getAllByLabelText(/موبایل نفر/)
    expect(cells).toHaveLength(3)

    await user.type(cells[0], '۰۹۱۲۱۱۱۱۱۱۱')
    await user.type(cells[1], 'abc0912222222299')
    expect((cells[1] as HTMLInputElement).value).toBe('۰۹۱۲۲۲۲۲۲۲۲')
    await user.click(screen.getByRole('button', { name: 'ارسال دعوت' }))

    await waitFor(() => expect(sent('POST', '/sent-invitations/bulk')).toHaveLength(1))
    expect(sent('POST', '/sent-invitations/bulk')[0].options?.body).toEqual({
      rows: [{ phone: '09121111111' }, { phone: '09122222222' }],
    })
  })

  it('بیش از سقف، شماره‌ی ناقص و تکراری فرستاده نمی‌شود', async () => {
    const user = userEvent.setup()
    show(<SendInvitationsPage />)
    const count = await screen.findByLabelText('به چند نفر دعوت می‌فرستید؟')

    await user.type(count, '21')
    expect(screen.getByRole('button', { name: 'تأیید' })).toBeDisabled()
    await user.clear(count)
    await user.type(count, '2{Enter}')
    const cells = screen.getAllByLabelText(/موبایل نفر/)
    await user.type(cells[0], '0912')
    await user.click(screen.getByRole('button', { name: 'ارسال دعوت' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('یازده رقم')

    await user.clear(cells[0])
    await user.type(cells[0], '09121111111')
    await user.type(cells[1], '09121111111')
    await user.click(screen.getByRole('button', { name: 'ارسال دعوت' }))
    await waitFor(() => expect(screen.getByRole('alert')).toHaveTextContent('دو بار'))
    expect(sent('POST', '/sent-invitations/bulk')).toHaveLength(0)
  })

  it('اکسل: خوانده می‌شود، مدیر می‌تواند شماره‌ای را بردارد، و بدون تأییدش چیزی نمی‌رود', async () => {
    const user = userEvent.setup()
    routes.map['POST /sent-invitations/import'] = {
      phones: ['09121111111', '09122222222'],
      alreadyMembers: ['09123333333'],
      duplicates: 1,
      unreadable: ['02188776655'],
      leftOut: 0,
    }
    show(<SendInvitationsPage />)

    await user.upload(
      await screen.findByLabelText('فایل اکسل شماره‌ها'),
      new File(['x'], 'numbers.xlsx'),
    )
    const list = await screen.findByRole('list', { name: 'شماره‌های خوانده‌شده' })
    expect(within(list).getAllByRole('listitem')).toHaveLength(2)
    expect(screen.getByText(/02188776655/)).toBeTruthy()
    expect(sent('POST', '/sent-invitations/bulk')).toHaveLength(0)

    confirmAction.mockResolvedValueOnce(false)
    await user.click(screen.getByRole('button', { name: 'تأیید و ارسال به همه' }))
    expect(sent('POST', '/sent-invitations/bulk')).toHaveLength(0)

    await user.click(screen.getByRole('button', { name: 'برداشتن ۰۹۱۲۱۱۱۱۱۱۱' }))
    await user.click(screen.getByRole('button', { name: 'تأیید و ارسال به همه' }))
    await waitFor(() =>
      expect(sent('POST', '/sent-invitations/bulk')[0]?.options?.body).toMatchObject({
        rows: [{ phone: '09122222222' }],
      }),
    )
  })
})

describe('دعوت‌های دریافتی', () => {
  it('نام و شماره دیده می‌شود و تأیید بدون پرسیدن واحد می‌رود', async () => {
    const user = userEvent.setup()
    routes.map['GET /join-requests'] = {
      data: [{ id: 9, name: 'سارا احمدی', phone: '09121112233', createdAt: null }],
    }
    show(<ReceivedRequestsPage />)

    expect(await screen.findByText('سارا احمدی')).toBeTruthy()
    expect(screen.getByText('۰۹۱۲۱۱۱۲۲۳۳')).toBeTruthy()
    expect(screen.queryByRole('combobox')).toBeNull()
    await user.click(screen.getByRole('button', { name: 'تأیید' }))

    await waitFor(() => expect(sent('POST', '/join-requests/9/approve')).toHaveLength(1))
  })

  it('پاک کردن تاریخچه فقط همان نوع را پاک می‌کند و تأیید می‌خواهد', async () => {
    const user = userEvent.setup()
    routes.map['GET /join-requests'] = { data: [] }
    routes.map['GET /sent-invitations/history'] = {
      data: [
        {
          id: 1,
          phone: '09121112233',
          name: 'سارا',
          roleLabel: 'مالک',
          status: 'declined',
          statusLabel: 'ردشده',
        },
      ],
      meta: { ...page, total: 1 },
    }
    show(<ReceivedRequestsPage />)

    await user.click(await screen.findByRole('button', { name: 'تاریخچه' }))
    await user.click(await screen.findByRole('button', { name: 'پاک کردن تاریخچه' }))
    await waitFor(() =>
      expect(sent('DELETE', '/sent-invitations/history?kind=requests')).toHaveLength(1),
    )
    expect(confirmAction).toHaveBeenCalled()
  })
})

const row = (id: number, name: string, extra: object = {}) => ({
  id,
  name,
  roleLabel: 'مالک',
  isActive: true,
  unit: { number: String(id), linked: true },
  businessType: null,
  businessName: null,
  ...extra,
})

describe('ساکنین', () => {
  beforeEach(() => {
    routes.map['GET /residents'] = {
      data: [row(1, 'آرش'), row(6, 'جواد', { unit: { number: '6', linked: false } })],
      commercial: false,
      meta: page,
    }
  })

  it('جستجو با دکمه می‌رود، «بازگشت» جدول را به حالت اول برمی‌گرداند', async () => {
    const user = userEvent.setup()
    show(<ResidentsPage />)
    expect(await screen.findByText('آرش')).toBeTruthy()
    expect(screen.getByText('نیاز به بررسی')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'بازگشت' })).toBeDisabled()

    await user.click(screen.getByRole('button', { name: 'جستجو' }))
    const box = screen.getByLabelText('نام، شماره تلفن یا شماره واحد')
    await user.type(box, '۱۲')
    expect(calls.list.at(-1)?.path).not.toContain('search=%DB%B1')
    await user.keyboard('{Enter}')
    await waitFor(() =>
      expect(calls.list.at(-1)?.path).toContain(`search=${encodeURIComponent('۱۲')}`),
    )

    await user.click(screen.getByRole('button', { name: 'بازگشت' }))
    await waitFor(() => expect(screen.queryByLabelText('نام، شماره تلفن یا شماره واحد')).toBeNull())
  })

  it('فیلتر در مودال: فقط مستأجرها به ترتیب الفبا؛ پیش‌فرض ترتیب واحد است', async () => {
    const user = userEvent.setup()
    show(<ResidentsPage />)
    await screen.findByText('آرش')
    await user.click(screen.getByRole('button', { name: 'فیلتر' }))
    await user.click(screen.getByLabelText('فقط مستأجرها'))
    expect(screen.getByLabelText('شماره واحد')).toBeChecked()
    await user.click(screen.getByLabelText('نام (الفبا)'))
    await user.click(screen.getByRole('button', { name: 'نمایش نتیجه' }))

    await waitFor(() => expect(calls.list.at(-1)?.path).toMatch(/role=tenant&sort=name/))
  })

  it('حذف نام شخص را می‌پرسد و بدون تأیید چیزی نمی‌رود', async () => {
    const user = userEvent.setup()
    show(<ResidentsPage />)
    await screen.findByText('آرش')
    confirmAction.mockResolvedValueOnce(false)
    await user.click(screen.getAllByRole('button', { name: 'حذف' })[0])
    expect(confirmAction).toHaveBeenCalledWith(
      expect.objectContaining({ title: expect.stringContaining('آرش') as string }),
    )
    expect(sent('DELETE', '/residents')).toHaveLength(0)

    await user.click(screen.getAllByRole('button', { name: 'حذف' })[0])
    await waitFor(() => expect(sent('DELETE', '/residents/1')).toHaveLength(1))
  })
})

describe('نمای کلی ساکن', () => {
  const field = {
    name: 'area',
    label: 'متراژ',
    kind: 'decimal',
    required: true,
    group: 'مشخصات',
    min: 1,
    max: 1000,
  }
  const overview = {
    resident: { id: 4, name: 'مریم', phone: '09121112233', isActive: true, canMessage: true },
    unit: { id: 50, number: '5' },
    waitingFor: null,
    relation: 'tenant',
    fields: [field],
    sources: {
      owner: { name: 'علی', phone: '0912', savedAt: '۱', values: { area: 90 } },
      tenant: { name: 'مریم', phone: '0912', savedAt: '۲', values: { area: 120 } },
    },
    registered: null,
    units: [{ id: 50, unit_number: '5' }],
  }
  const open = () => show(<ResidentOverviewPage />, '/residents/4', '/residents/:residentId')

  it('سه دکمه فرم را عوض می‌کنند و «ثبت» روی واحد می‌نویسد', async () => {
    const user = userEvent.setup()
    routes.map['GET /residents/4/overview'] = overview
    routes.map['PUT /units/50/information'] = { message: 'ثبت شد.' }
    open()

    // تا مدیر سرچشمه‌ای را برنگزیند فرم خالی است؛ فقط نام، شماره‌ی واحد و نسبت خودکار پرند («جزئیات ۱»، بندِ ۱۲)
    expect(await screen.findByLabelText(/متراژ/)).toHaveValue('')
    await user.click(screen.getByRole('button', { name: /^اطلاعات مستأجر/ }))
    expect(screen.getByLabelText(/متراژ/)).toHaveValue('۱۲۰')
    expect(screen.getByRole('button', { name: /^اطلاعات ثبت شده/ })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: /^اطلاعات مالک/ }))
    expect(screen.getByLabelText(/متراژ/)).toHaveValue('۹۰')

    await user.click(screen.getByRole('button', { name: 'ثبت اطلاعات واحد' }))
    await waitFor(() => expect(sent('PUT', '/units/50/information')).toHaveLength(1))
    expect(sent('PUT', '/units/50/information')[0].options?.body).toMatchObject({ area: 90 })
  })

  it('عضوی که جا نداشته: دلیل گفته می‌شود و «ثبت» بسته است', async () => {
    routes.map['GET /residents/4/overview'] = { ...overview, unit: null, waitingFor: '5' }
    open()

    expect(await screen.findByText(/جای او در آن واحد پر/)).toHaveTextContent('واحد ۵')
    expect(screen.getByRole('button', { name: 'ثبت اطلاعات واحد' })).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'تغییر واحد یا نسبت' })).toBeNull()
    expect(screen.getByRole('button', { name: 'حذف کاربر' })).toBeEnabled()
  })
})

describe('دفترچه تلفن', () => {
  it('واحد هم شماره اضافه می‌کند؛ نام، شماره و سمت لازم است', async () => {
    const user = userEvent.setup()
    routes.map['GET /phone-book'] = {
      items: [
        {
          key: 'member:1',
          source: 'member',
          id: 1,
          name: 'مدیر',
          phone: '09120000000',
          role: 'مدیر اصلی',
          avatarUrl: null,
          canEdit: false,
        },
      ],
      meta: { ...page, total: 1 },
      manages: false,
    }
    routes.map['POST /phone-book/contacts'] = { message: 'اضافه شد.' }
    show(<PhoneBookPage />)

    expect(await screen.findByRole('link', { name: '۰۹۱۲۰۰۰۰۰۰۰' })).toHaveAttribute(
      'href',
      'tel:09120000000',
    )
    expect(screen.queryByRole('button', { name: 'شماره‌های قبلی' })).toBeNull()
    expect(screen.queryByRole('button', { name: /ویرایش/ })).toBeNull()

    await user.click(screen.getByRole('button', { name: 'اضافه کردن شماره تماس' }))
    await user.type(screen.getByLabelText('نام و نام خانوادگی'), 'حسن رضایی')
    await user.type(screen.getByLabelText('شماره تماس'), '۰۲۱ ۸۸۸۸ ۳۳۳۳')
    await user.click(screen.getByRole('button', { name: 'ذخیره' }))
    expect(await screen.findByText('سمت را بنویسید')).toBeTruthy()
    expect(sent('POST', '/phone-book/contacts')).toHaveLength(0)

    await user.type(screen.getByLabelText('سمت'), 'آسانسورچی')
    await user.click(screen.getByRole('button', { name: 'ذخیره' }))
    await waitFor(() => expect(sent('POST', '/phone-book/contacts')).toHaveLength(1))
  })
})
