import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactElement } from 'react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { GuardForm, type Guard } from '@/features/operations/GuardForms'
import { GuardsManagePage, GuardsPage } from '@/features/operations/GuardsPage'
import { ServiceForm } from '@/features/operations/ServiceForm'
import { api } from '@/shared/lib/api'
import { isoTodayInTehran } from '@/shared/lib/jalali'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/** نگهبانی و سرویسِ دوره‌ای («جزئیات ۳»، بندهای ۱۵ و ۱۸) */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn(),
  ApiError: class extends Error {
    errors = {}
  },
}))
vi.mock('@/shared/lib/alert', async (original) => ({
  ...(await original<typeof import('@/shared/lib/alert')>()),
  toastSuccess: vi.fn(),
}))

const today = isoTodayInTehran()
const guard: Guard = {
  id: 4,
  name: 'رضا کریمی، علی سعیدی',
  people: [
    { id: 11, name: 'رضا کریمی', phone: '09120001111', photoUrl: null, showPhone: true },
    { id: 12, name: 'علی سعیدی', phone: '09120002222', photoUrl: null, showPhone: false },
  ],
  company: null,
  title: 'نگهبان شب',
  note: null,
  isActive: true,
  employedFrom: '2026-01-01',
  employedTo: '2030-01-01',
  employment: 'از ۱ دی تا ۲ دی',
  shiftPattern: 'odd',
  shiftWeekdays: null,
  shiftStart: null,
  shiftGap: null,
  shiftFrom: '20:00',
  shiftTo: '08:00',
  shiftLabel: 'روزهای فرد ماه، ۲۰:۰۰ تا ۰۸:۰۰',
  onShiftUntil: '08:00',
  next: {
    date: '2026-12-30',
    dateLabel: 'چهارشنبه ۹ دی ۱۴۰۵',
    startTime: '20:00',
    endTime: '08:00',
    endsNextDay: true,
    isNow: false,
  },
  ratingPercent: null,
  ratingCount: 0,
  myScore: null,
}

function show(ui: ReactElement, role = 'complex_admin') {
  useAuthStore.setState({
    user: { id: 1, role, managerPermissions: [] } as unknown as CurrentUser,
    isLoading: false,
  })
  return render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}
const body = () => {
  const call = vi
    .mocked(api)
    .mock.calls.find(([, init]) => (init as RequestInit | undefined)?.method === 'POST')
  return Object.fromEntries((call?.[1] as unknown as { body: FormData }).body.entries())
}

beforeEach(() => {
  vi.mocked(api).mockReset()
  vi.mocked(api).mockImplementation((path: string) => {
    if (path === '/guards')
      return Promise.resolve({ guards: [guard], can: { manage: true, rate: false, report: false } })
    if (path.startsWith('/guards/day'))
      return Promise.resolve({
        date: today,
        dateLabel: 'امروز',
        shifts: [
          { ...guard.next, guardId: 4, people: guard.people, title: null, note: null, isNow: true },
        ],
      })
    if (path.startsWith('/operation-reports'))
      return Promise.resolve({ data: [], meta: {}, can: { manage: true }, statuses: [] })
    return Promise.resolve({ message: 'شد' })
  })
})

describe('نگهبانی', () => {
  it('کارت نوبت بعدی و «الان شیفت است» را می‌گوید و دکمه‌ی شیفت ندارد', async () => {
    show(<GuardsManagePage />)
    const card = await screen.findByRole('listitem', { name: guard.name })
    expect(within(card).getByText('الان شیفت است، تا ۰۸:۰۰')).toBeInTheDocument()
    expect(within(card).getByText('چهارشنبه ۹ دی ۱۴۰۵، ۲۰:۰۰ تا ۰۸:۰۰ روز بعد')).toBeInTheDocument()
    expect(within(card).getByText('اعضا این شماره را نمی‌بینند')).toBeInTheDocument()
    expect(within(card).queryByRole('button', { name: /^شیفت/ })).toBeNull()
  })

  it('باکس شیفت‌ها از امروز شروع می‌شود، روز انتخابی را می‌پرسد و فقط برای دیدن است', async () => {
    show(<GuardsPage />, 'tenant')
    const list = await screen.findByRole('list', { name: 'نگهبان‌های این روز' })
    expect(api).toHaveBeenCalledWith(`/guards/day?date=${today}`, expect.anything())
    await within(list).findByText('الان شیفت است')
    expect(within(list).queryAllByRole('button')).toHaveLength(0)

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'روز' }), ['1'])
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'ماه' }), ['1'])
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'سال' }), ['1406'])
    await waitFor(() =>
      expect(api).toHaveBeenCalledWith('/guards/day?date=2027-03-21', expect.anything()),
    )
  })

  it('هر تعداد نگهبان با شماره‌ی خودش و همه‌ی فیلدهای شیفت اجباری', async () => {
    show(<GuardForm guard={null} onSaved={vi.fn()} />)
    await userEvent.click(screen.getByRole('button', { name: 'افزودن نگهبان دیگر' }))
    expect(screen.getAllByLabelText('نام و نام خانوادگی')).toHaveLength(2)
    expect(screen.getAllByLabelText('شماره موبایل یا شماره دفتر')).toHaveLength(2)

    await userEvent.click(screen.getByRole('button', { name: 'ذخیره' }))
    expect(await screen.findByText('روزهای شیفت را انتخاب کنید')).toBeInTheDocument()
    expect(screen.getAllByText('نام و نام خانوادگی را بنویسید')).toHaveLength(2)
    expect(screen.getByText('پایان استخدام را انتخاب کنید')).toBeInTheDocument()
    expect(api).not.toHaveBeenCalled()
  })

  it('ویرایش همان فرم است و همان نفرها را با شناسه و انتخاب نمایش شماره می‌فرستد', async () => {
    const saved = vi.fn()
    show(<GuardForm guard={guard} onSaved={saved} />)
    expect(screen.getByText(/تا روز بعد ادامه دارد/)).toBeInTheDocument()
    await userEvent.selectOptions(screen.getByLabelText('روزهای شیفت'), ['interval'])
    await userEvent.type(screen.getByLabelText('چند روز در میان'), '۳')
    await userEvent.click(screen.getByRole('button', { name: 'ذخیره' }))
    expect(await screen.findByText('تاریخ شروع به کار را انتخاب کنید')).toBeInTheDocument()

    await userEvent.selectOptions(screen.getByLabelText('روزهای شیفت'), ['even'])
    await userEvent.click(screen.getByRole('button', { name: 'ذخیره' }))
    await waitFor(() => expect(saved).toHaveBeenCalled())
    expect(body()).toMatchObject({
      'people[0][id]': '11',
      'people[0][show_phone]': '1',
      'people[1][id]': '12',
      'people[1][show_phone]': '0',
      shift_pattern: 'even',
      shift_from: '20:00',
      shift_to: '08:00',
    })
    expect(body()).not.toHaveProperty('shift_gap')
  })
})

describe('فرم سرویس دوره‌ای', () => {
  it('تلفن اجباری است و همه‌ی نمایش‌ها از اول روشن؛ خاموش‌شدن هر کدام فرستاده می‌شود', async () => {
    const saved = vi.fn()
    show(
      <ServiceForm
        service={null}
        categories={[{ value: 'elevator', label: 'آسانسور' }]}
        currency="ریال"
        onSaved={saved}
      />,
    )
    expect(screen.getByRole('switch', { name: 'نمایش به واحدها' })).toBeChecked()
    for (const what of ['شماره‌ی تماس', 'لینک', 'نام شرکت', 'هزینه‌ی برآوردی'])
      expect(screen.getByRole('checkbox', { name: `واحدها ${what} را ببینند` })).toBeChecked()

    await userEvent.type(screen.getByLabelText('عنوان'), 'سرویس آسانسور')
    await userEvent.selectOptions(screen.getByLabelText('نوع'), ['elevator'])
    await userEvent.click(screen.getByRole('button', { name: 'ذخیره' }))
    expect(await screen.findByText(/^شماره موبایل \(مثل 09123456789\)/)).toBeInTheDocument()

    await userEvent.type(screen.getByLabelText('شماره موبایل یا شماره دفتر'), '۰۲۱۵۵۵۵۱۲۳۴')
    await userEvent.click(screen.getByRole('checkbox', { name: 'واحدها لینک را ببینند' }))
    await userEvent.click(screen.getByRole('switch', { name: 'نمایش به واحدها' }))
    await userEvent.click(screen.getByRole('button', { name: 'ذخیره' }))
    await waitFor(() => expect(saved).toHaveBeenCalled())
    expect(body()).toMatchObject({
      contact_phone: '02155551234',
      visible_to_units: '0',
      show_phone: '1',
      show_link: '0',
      show_company: '1',
      show_cost: '1',
    })
  })

  it('«روزهای انتخابی» به همان تعداد فیلد تاریخ باز می‌کند و همه‌شان لازم‌اند', async () => {
    const saved = vi.fn()
    show(<ServiceForm service={null} categories={[]} currency="ریال" onSaved={saved} />)
    await userEvent.selectOptions(screen.getByLabelText('تکرار'), ['روزهای انتخابی'])
    expect(screen.queryByLabelText('تاریخ شروع')).not.toBeInTheDocument()

    const count = screen.getByLabelText('تعداد روزها')
    await userEvent.type(count, '۳')
    const days = screen.getByRole('group', { name: 'روزهای انتخابی' })
    expect(within(days).getAllByRole('textbox')).toHaveLength(3)

    await userEvent.click(screen.getByRole('button', { name: 'ذخیره' }))
    expect(await screen.findAllByText('این روز را انتخاب کنید')).toHaveLength(3)
    expect(saved).not.toHaveBeenCalled()
  })
})
