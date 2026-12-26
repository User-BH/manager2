import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { RulesBoardPage, RulesManagePage } from '@/features/operations/pages'
import { api } from '@/shared/lib/api'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/** «ایجاد آیین‌نامه و مقررات» و تابلوی آن («جزئیات ۱»، بندِ ۱۱). سقف‌ها و مجوزها در `RulesBoardTest`‌اند. */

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

const file = (id: number) => ({
  id,
  kind: 'file',
  name: `سند ${id}.pdf`,
  size: 10,
  description: null,
  isPdf: true,
  url: `/api/v1/rules/files/${id}`,
})
const entry = (id: number, kind: 'rule' | 'post', files: unknown[] = []) => ({
  id,
  kind,
  title: `${kind} ${id}`,
  body: `متن ${id}`,
  publishedAt: '۱۴۰۵/۱۰/۰۴',
  files,
})
let board: Record<string, unknown>

beforeEach(() => {
  board = {
    hours: null,
    rules: [entry(1, 'rule', [file(1), file(2), file(3), file(4)])],
    data: [entry(5, 'post'), entry(6, 'post')],
    meta: { currentPage: 1, lastPage: 1, total: 2 },
  }
  vi.mocked(api)
    .mockReset()
    .mockImplementation(() => Promise.resolve(board))
})

function show(at: string, type: 'commercial' | 'residential' = 'commercial') {
  useAuthStore.setState({
    user: { id: 1, role: 'complex_admin', complex: { id: 1, name: 'م', type } } as CurrentUser,
    isLoading: false,
  })
  return render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path="/rules/board" element={<RulesBoardPage />} />
          <Route path="/rules/manage" element={<RulesManagePage />} />
          <Route path="/rules/manage/:section" element={<RulesManagePage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}
const saved = () => vi.mocked(api).mock.calls.find(([path]) => path === '/rules/hours')?.[1]?.body

describe('کارت‌های ایجاد', () => {
  it('تجاری سه کارت به ترتیب سند؛ مسکونی ساعات کاری ندارد، حتی با نشانی مستقیم', () => {
    const hrefs = () =>
      within(screen.getByRole('list'))
        .getAllByRole('link')
        .map((a) => a.getAttribute('href'))

    const { unmount } = show('/rules/manage')
    expect(hrefs()).toEqual(['/rules/manage/hours', '/rules/manage/rules', '/rules/manage/posts'])
    unmount()

    show('/rules/manage/hours', 'residential')
    expect(hrefs()).toEqual(['/rules/manage/rules', '/rules/manage/posts'])
  })
})

describe('ساعات کاری', () => {
  it('هر روز به جز جمعه با ساعت یکسان: دکمه‌ها ساعت را جلو می‌برند', async () => {
    show('/rules/manage/hours')
    fireEvent.change(await screen.findByLabelText('مجتمع چه روزهایی باز است؟'), {
      target: { value: 'no_friday' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'افزایش ساعت شروع' }))
    fireEvent.click(screen.getByRole('button', { name: 'افزایش دقیقه شروع' }))
    fireEvent.keyDown(screen.getByRole('spinbutton', { name: 'ساعت پایان' }), { key: '۲' })
    fireEvent.keyDown(screen.getByRole('spinbutton', { name: 'ساعت پایان' }), { key: '1' })
    fireEvent.click(screen.getByRole('button', { name: 'ذخیره ساعات کاری' }))

    await waitFor(() => expect(saved()).toBeTruthy())
    const hours = { from: '09:05', to: '21:00' }
    expect(saved()).toEqual({
      days: { 6: hours, 0: hours, 1: hours, 2: hours, 3: hours, 4: hours },
      note: null,
    })
  })

  it('روزهای انتخابی با ساعت جدا؛ پایان پیش از شروع ذخیره نمی‌شود', async () => {
    show('/rules/manage/hours')
    fireEvent.change(await screen.findByLabelText('مجتمع چه روزهایی باز است؟'), {
      target: { value: 'custom' },
    })
    const save = screen.getByRole('button', { name: 'ذخیره ساعات کاری' })
    fireEvent.click(save)
    expect(screen.getByRole('alert').textContent).toContain('حداقل یک روز')
    fireEvent.click(screen.getByRole('checkbox', { name: 'شنبه' }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'جمعه' }))
    fireEvent.change(screen.getByLabelText('ساعت کاری روزها'), { target: { value: 'each' } })

    const friday = screen.getByRole('spinbutton', { name: 'ساعت پایان جمعه' })
    fireEvent.keyDown(friday, { key: '7' })
    expect(screen.getByRole('alert').textContent).toContain('جمعه')
    // دکمه خاموش نمی‌شود؛ دلیل نوشته است و چیزی نمی‌رود
    fireEvent.click(save)
    await new Promise((resolve) => setTimeout(resolve, 30))
    expect(saved()).toBeUndefined()

    fireEvent.keyDown(friday, { key: 'ArrowUp' })
    fireEvent.keyDown(friday, { key: 'ArrowUp' })
    fireEvent.click(save)
    await waitFor(() => expect(saved()).toBeTruthy())
    expect(saved()).toEqual({
      days: { 6: { from: '08:00', to: '20:00' }, 5: { from: '08:00', to: '09:00' } },
      note: null,
    })
  })

  it('هفته‌ی ذخیره‌شده با همان دو انتخاب باز می‌شود', async () => {
    board.hours = {
      days: [],
      week: { 6: { from: '09:00', to: '13:00' }, 0: { from: '10:00', to: '14:00' } },
      note: 'با هماهنگی',
      updatedAt: 'x',
    }
    show('/rules/manage/hours')
    expect(await screen.findByLabelText('مجتمع چه روزهایی باز است؟')).toHaveValue('custom')
    expect(screen.getByLabelText('ساعت کاری روزها')).toHaveValue('each')
    expect(screen.getByRole('spinbutton', { name: 'ساعت شروع یکشنبه' })).toHaveAttribute(
      'aria-valuenow',
      '10',
    )
  })
})

describe('ویرایش قانون', () => {
  it('فایل‌های ثبت‌شده دیده و حذف می‌شوند و تا سقف پنج فایل جا هست', async () => {
    show('/rules/manage/rules')
    fireEvent.click(await screen.findByRole('button', { name: 'ویرایش rule 1' }))
    const dialog = within(screen.getByRole('dialog'))
    const section = within(dialog.getByRole('region', { name: 'فایل‌های ثبت‌شده' }))
    expect(section.getAllByRole('button', { name: /^حذف/ })).toHaveLength(4)

    // یک جا مانده است: از دو فایل فقط یکی اضافه می‌شود
    const input = dialog.getByLabelText(/افزودن تصویر/)
    const pdf = (name: string) => new File(['%PDF-1.4'], name, { type: 'application/pdf' })
    fireEvent.change(input, { target: { files: [pdf('a.pdf'), pdf('b.pdf')] } })
    expect(dialog.getByText('a.pdf')).toBeInTheDocument()
    expect(dialog.queryByText('b.pdf')).toBeNull()
    expect(dialog.getByRole('alert').textContent).toContain('جا نمی‌شود')

    fireEvent.click(section.getByRole('button', { name: 'حذف سند 1.pdf' }))
    await waitFor(() => expect(section.getAllByRole('button', { name: /^حذف/ })).toHaveLength(3))
    expect(api).toHaveBeenCalledWith('/rules/files/1', { method: 'DELETE' })
  })

  it('شمار نویسه و سقف متن', async () => {
    show('/rules/manage/rules')
    fireEvent.click(await screen.findByRole('button', { name: 'قانون جدید' }))
    const body = screen.getByLabelText('متن قانون')
    expect(body).toHaveAttribute('maxlength', '1500')
    fireEvent.change(body, { target: { value: 'سلام' } })
    expect(await screen.findByText(/^۴ از ۱.?۵۰۰ نویسه$/)).toBeInTheDocument()
  })
})

describe('تابلو', () => {
  it('ترتیب: ساعات کاری، قوانین، پست‌ها؛ پست‌ها در یک نوار ورق‌خور', async () => {
    board.hours = {
      days: [{ day: 6, label: 'شنبه', from: '08:00', to: '20:00' }],
      week: {},
      note: null,
      updatedAt: '',
    }
    show('/rules/board')
    await screen.findByRole('heading', { name: 'rule 1' })
    expect(screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent)).toEqual([
      'ساعات کاری مجتمع',
      'قوانین',
      'پست‌ها',
    ])

    const strip = screen.getByRole('group', { name: 'پست ۱ از ۲' })
    expect(within(strip).getAllByRole('article')).toHaveLength(2)
    expect(within(strip).getByRole('button', { name: 'پست قبلی' })).toBeDisabled()
    expect(within(strip).getByRole('button', { name: 'پست بعدی' })).toBeEnabled()
  })

  it('شش قانون دیده می‌شود و بقیه با یک دکمه باز و بسته می‌شوند', async () => {
    const original = board.rules as object[]
    board.rules = Array.from({ length: 8 }, (_, i) => ({
      ...original[0],
      id: 100 + i,
      title: `rule ${i + 1}`,
    }))
    show('/rules/board')
    const more = await screen.findByRole('button', { name: 'نمایش ۲ قانون دیگر' })
    expect(more).toHaveAttribute('aria-expanded', 'false')
    expect(document.getElementById('more-rules')).toHaveAttribute('inert')
    await userEvent.click(more)
    expect(screen.getByRole('button', { name: 'بستن قوانین بیشتر' })).toHaveAttribute(
      'aria-expanded',
      'true',
    )
    expect(document.getElementById('more-rules')).not.toHaveAttribute('inert')
    board.rules = original
  })

  it('قانون و پست با کلیک تمام‌صفحه باز می‌شوند و با دکمه و Escape بسته', async () => {
    show('/rules/board')
    const rule = await screen.findByRole('heading', { name: 'rule 1' })
    expect(screen.queryByRole('button', { name: /قانون دیگر/ })).toBeNull()
    await userEvent.click(rule)
    const reader = await screen.findByRole('dialog', { name: 'rule 1' })
    await userEvent.click(within(reader).getByRole('button', { name: 'بستن' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())

    const post = screen.getAllByRole('article')[0]
    await userEvent.click(within(post).getByRole('button'))
    expect(await screen.findByRole('dialog')).toBeInTheDocument()
    await userEvent.keyboard('{Escape}')
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })
})
