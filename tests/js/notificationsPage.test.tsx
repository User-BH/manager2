import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

/** صفحه‌ی اعلان‌ها و فرمِ اطلاعیه — «جزئیات ۴»، بندهای ۱۲ و ۱۴. */

const calls: { path: string; method: string; body?: unknown }[] = []
let answer: (path: string, method: string) => unknown = () => ({})

vi.mock('@/shared/lib/api', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/shared/lib/api')>()),
  api: vi.fn((path: string, options: { method?: string; body?: unknown } = {}) => {
    const method = options.method ?? 'GET'
    calls.push({ path, method, body: options.body })
    const result = answer(path, method)
    return result instanceof Error ? Promise.reject(result) : Promise.resolve(result)
  }),
}))
vi.mock('@/shared/lib/alert', () => ({
  alertError: vi.fn(),
  toastSuccess: vi.fn(),
  confirmAction: vi.fn(() => Promise.resolve(true)),
}))

const { NotificationsPage } = await import('@/features/notifications/NotificationsPage')
const { AnnouncementFormPage } =
  await import('@/features/messaging/announcements/AnnouncementFormPage')
const { ApiError } = await import('@/shared/lib/api')

const item = (over: object = {}) => ({
  id: 'n:abc',
  kind: 'personal',
  title: 'قبض تازه',
  excerpt: 'مهلت پرداخت نزدیک است',
  isPinned: false,
  isRead: false,
  publishedAt: '1405/10/7 ۱۰:۰۰',
  link: '/my-bills',
  ...over,
})

function Where() {
  const { pathname, search } = useLocation()
  return <output>{pathname + search}</output>
}

function open(path: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>
        <Where />
        <Routes>
          <Route path="/notifications" element={<NotificationsPage />} />
          <Route path="/announcements/manage/new" element={<AnnouncementFormPage />} />
          <Route path="/announcements/manage/:id/edit" element={<AnnouncementFormPage />} />
          <Route path="*" element={null} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
  return userEvent.setup()
}

const sent = (method: string, path: string) =>
  calls.filter((call) => call.method === method && call.path === path)
const where = () => document.querySelector('output')?.textContent

beforeEach(() => {
  calls.length = 0
})

describe('صفحه‌ی اعلان‌ها', () => {
  const page = (items: object[], unreadCount = items.length) => ({
    items,
    total: items.length,
    currentPage: 1,
    lastPage: 1,
    unreadCount,
  })

  it('کل کارت یک دکمه است: خوانده می‌شود و به صفحه‌ی مربوطه می‌رود', async () => {
    answer = (path) => (path.startsWith('/notifications/history') ? page([item()]) : {})
    const user = open('/notifications')

    await user.click(await screen.findByRole('button', { name: /قبض تازه.*مهلت پرداخت/ }))

    expect(where()).toBe('/my-bills')
    expect(sent('POST', '/notifications/personal/abc/read')).toHaveLength(1)
  })

  it('حذف از فهرست کارت را باز نمی‌کند', async () => {
    answer = (path) => (path.startsWith('/notifications/history') ? page([item()]) : {})
    const user = open('/notifications')

    await user.click(await screen.findByRole('button', { name: 'حذف اعلان قبض تازه' }))

    expect(where()).toBe('/notifications')
    expect(sent('POST', '/notifications/personal/abc/hide')).toHaveLength(1)
    expect(sent('POST', '/notifications/personal/abc/read')).toHaveLength(0)
  })

  it('اعلانِ خوانده‌شده‌ی بی‌مقصد دکمه‌ی بی‌اثر نشان نمی‌دهد', async () => {
    answer = (path) =>
      path.startsWith('/notifications/history') ? page([item({ link: null, isRead: true })], 0) : {}
    open('/notifications')

    await screen.findByText('قبض تازه')
    expect(screen.queryByRole('button', { name: /مهلت پرداخت/ })).toBeNull()
    expect(screen.getByRole('button', { name: 'خواندن همه' })).toBeDisabled()
  })

  it('جستجو و روز و ماه و سال به سرور می‌رود؛ تنظیمات و زبانه‌ای نیست', async () => {
    answer = (path) => (path.startsWith('/notifications/history') ? page([item()]) : {})
    const user = open('/notifications')
    await screen.findByText('قبض تازه')

    expect(screen.queryByText('تنظیمات')).toBeNull()
    expect(screen.queryByRole('tab')).toBeNull()

    await user.type(screen.getByPlaceholderText('جستجوی اعلان…'), 'قبض')
    await waitFor(() => expect(calls.at(-1)?.path).toContain(`q=${encodeURIComponent('قبض')}`))
    const [day, month, year] = screen.getAllByRole('combobox')
    fireEvent.change(year, { target: { value: '1405' } })
    fireEvent.change(month, { target: { value: '7' } })
    fireEvent.change(day, { target: { value: '12' } })
    await waitFor(() => expect(calls.at(-1)?.path).toContain('date=1405-07-12'))
  })

  it('خواندن همه و پاک کردن تاریخچه', async () => {
    answer = (path) => (path.startsWith('/notifications/history') ? page([item()]) : {})
    const user = open('/notifications')

    await user.click(await screen.findByRole('button', { name: 'خواندن همه' }))
    expect(sent('POST', '/notifications/read-all')).toHaveLength(1)
    await user.click(screen.getByRole('button', { name: 'پاک کردن تاریخچه' }))
    await waitFor(() => expect(sent('POST', '/notifications/clear')).toHaveLength(1))
  })
})

describe('فرم اطلاعیه', () => {
  const audienceOptions = [
    { value: 'all', label: 'همه' },
    { value: 'units', label: 'واحدهای مشخص' },
  ]
  const pdf = (name: string) => new File(['%PDF-1.4'], name, { type: 'application/pdf' })
  const input = () => document.querySelector<HTMLInputElement>('input[type="file"]')!

  function server(path: string, method: string): unknown {
    if (path === '/audience')
      return { units: [{ value: 5, label: 'واحد 41' }], people: [], audienceOptions }
    if (path === '/announcements' && method === 'POST') return { announcement: { id: 9 } }
    return { audienceOptions, announcement: null }
  }

  async function fill(user: ReturnType<typeof userEvent.setup>) {
    await user.type(await screen.findByLabelText('عنوان'), 'قطعی آب')
    await user.type(screen.getByLabelText('متن اطلاعیه'), 'فردا آب قطع است')
  }

  it('در صفحه باز می‌شود، واحدها کنار هم‌اند و پس از ثبت فایل‌ها می‌روند', async () => {
    answer = server
    const user = open('/announcements/manage/new')
    await fill(user)
    await user.selectOptions(screen.getByLabelText('مخاطب'), 'units')
    await user.click(await screen.findByRole('checkbox', { name: 'واحد ۴۱' }))
    await user.upload(input(), [pdf('a.pdf'), pdf('b.pdf')])
    await user.click(screen.getByRole('button', { name: 'انتشار اطلاعیه' }))

    await waitFor(() => expect(where()).toBe('/announcements/manage'))
    expect(screen.queryByRole('dialog')).toBeNull()
    expect(sent('POST', '/announcements')[0].body).toMatchObject({ unit_ids: [5], user_ids: [] })
    const form = sent('POST', '/announcements/9/files')[0].body as FormData
    expect(form.getAll('files[]')).toHaveLength(2)
  })

  it('فایل نرسید: تلاش دوباره همان اطلاعیه را ادامه می‌دهد، نه یکی دیگر', async () => {
    let fail = true
    answer = (path, method) => {
      if (path === '/announcements/9/files' && fail) return new ApiError('حجم زیاد است.', 422, {})
      return server(path, method)
    }
    const user = open('/announcements/manage/new')
    await fill(user)
    await user.upload(input(), [pdf('a.pdf')])
    await user.click(screen.getByRole('button', { name: 'انتشار اطلاعیه' }))

    expect(await screen.findByText(/متن اطلاعیه ثبت شد ولی فایل نرسید/)).toBeInTheDocument()
    answer = (path, method) =>
      path === '/announcements/9' && method === 'PUT'
        ? { announcement: { id: 9 } }
        : server(path, method)
    fail = false
    await user.click(screen.getByRole('button', { name: 'انتشار اطلاعیه' }))

    await waitFor(() => expect(where()).toBe('/announcements/manage'))
    expect(sent('POST', '/announcements')).toHaveLength(1)
    expect(sent('PUT', '/announcements/9')).toHaveLength(1)
  })

  it('خطای سرور کنار همان فیلد می‌آید', async () => {
    answer = (path, method) =>
      method === 'POST'
        ? new ApiError('نامعتبر', 422, { title: ['عنوان تکراری است.'] })
        : server(path, method)
    const user = open('/announcements/manage/new')
    await fill(user)
    await user.click(screen.getByRole('button', { name: 'انتشار اطلاعیه' }))

    expect(await screen.findByText('عنوان تکراری است.')).toBeInTheDocument()
  })
})
