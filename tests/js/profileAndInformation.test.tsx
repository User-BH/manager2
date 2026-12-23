import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

/**
 * تصویرِ پروفایل، «اطلاعاتِ مجتمع» و «اطلاعاتِ واحد» در رابط — مرحلهٔ ۱۰ · فاز ۷ (بندهای ۲، ۵، ۷، ۹ و ۱۸).
 *
 * قاعده‌ها در سرور است (`ProfilePhotoTest`، `CommunityAndUnitInformationTest`)؛ اینجا: آواتار بی تصویر به شمایلِ
 * نام برمی‌گردد، فایلِ تصویر خام می‌رود و سرور پاکش می‌کند، و فرمی که از سرور می‌آید (۱۶/۵) الزامی و اختیاری را جدا
 * نشان می‌دهد، پیش از ارسال می‌سنجد و فقط فیلدهای نوشتنی را می‌فرستد.
 */

const calls = vi.hoisted(() => ({
  list: [] as { path: string; options?: { method?: string; body?: unknown } }[],
}))
const routes = vi.hoisted((): { map: Record<string, unknown> } => ({ map: {} }))
const confirm = vi.hoisted(() => vi.fn(() => Promise.resolve(true)))

vi.mock('@/shared/lib/api', () => {
  class ApiError extends Error {
    status = 422
    errors: Record<string, string[]> = {}
    fieldError(field: string) {
      return this.errors[field]?.[0]
    }
  }
  return {
    ApiError,
    setCsrfToken: vi.fn(),
    api: vi.fn((path: string, options?: { method?: string; body?: unknown }) => {
      calls.list.push({ path, options })
      const key = `${options?.method ?? 'GET'} ${path}`
      return Promise.resolve(key in routes.map ? routes.map[key] : (routes.map[path] ?? {}))
    }),
  }
})
vi.mock('@/shared/lib/alert', () => ({
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  alertError: vi.fn(),
  alertInfo: vi.fn(),
  confirmAction: confirm,
}))

const { UserAvatar } = await import('@/shared/ui/UserAvatar')
const { ProfilePhotoControl } = await import('@/features/profile/ProfilePhotoControl')
const { ComplexInformationPage, MyUnitPage } = await import('@/features/information/pages')

function wrap(node: React.ReactNode, path = '/', pattern = '*') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path={pattern} element={node} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

beforeEach(() => {
  calls.list = []
  routes.map = {}
  confirm.mockClear()
})

describe('تصویرِ پروفایل', () => {
  it('با نشانی تصویر را نشان می‌دهد؛ بی نشانی یا با خطای بار، شمایلِ نام', () => {
    const { container, rerender } = render(
      <UserAvatar name="مریم" url="/api/v1/users/7/avatar?v=a1" />,
    )
    const img = container.querySelector('img')!
    expect(img.getAttribute('src')).toBe('/api/v1/users/7/avatar?v=a1')

    fireEvent.error(img)
    expect(container.querySelector('img')).toBeNull()
    expect(screen.getByRole('img', { name: 'مریم' })).toBeInTheDocument()

    rerender(<UserAvatar name="علی" url={null} />)
    expect(container.querySelector('img')).toBeNull()
  })

  it('فایل خام با نامِ avatar می‌رود و برداشتن پیش از ارسال تأیید می‌گیرد', async () => {
    const user = userEvent.setup()
    const onChanged = vi.fn()
    wrap(<ProfilePhotoControl hasPhoto onChanged={onChanged} />)

    const file = new File(['x'], 'me.jpg', { type: 'image/jpeg' })
    await user.upload(screen.getByLabelText('انتخابِ تصویرِ پروفایل'), file)
    await waitFor(() => expect(calls.list.some((c) => c.path === '/profile/avatar')).toBe(true))
    const sent = calls.list.find((c) => c.path === '/profile/avatar')!.options!
    expect(sent.method).toBe('POST')
    expect((sent.body as FormData).get('avatar')).toBe(file)

    await user.click(screen.getByRole('button', { name: /برداشتن/ }))
    await waitFor(() => expect(confirm).toHaveBeenCalled())
    await waitFor(() =>
      expect(
        calls.list.some((c) => c.options?.method === 'DELETE' && c.path === '/profile/avatar'),
      ).toBe(true),
    )
  })
})

const FIELDS = [
  { name: 'name', label: 'نام مجتمع', kind: 'text', required: true, group: 'هویت', max: 150 },
  {
    name: 'floors_count',
    label: 'تعداد طبقات',
    kind: 'integer',
    required: true,
    group: 'ساختار',
    min: 1,
    max: 200,
  },
  {
    name: 'postal_code',
    label: 'کد پستی',
    kind: 'text',
    required: false,
    group: 'سایر',
    max: 10,
    pattern: '^[0-9]{10}$',
    patternMessage: 'کد پستی ده رقم است.',
  },
  {
    name: 'facilities',
    label: 'امکانات',
    kind: 'multi',
    required: false,
    group: 'امکانات',
    options: [
      { value: 'elevator', label: 'آسانسور' },
      { value: 'pool', label: 'استخر' },
    ],
  },
]

const put = () => calls.list.find((c) => c.options?.method === 'PUT')
const bodyOf = () => put()!.options!.body as Record<string, unknown>

describe('«اطلاعات مجتمع»', () => {
  const response = {
    fields: FIELDS,
    values: {
      name: 'مجتمع آفتاب',
      floors_count: null,
      postal_code: null,
      facilities: ['elevator'],
    },
    unitsPurchased: 24,
    information: { typeLabel: 'مسکونی' },
    completion: { missing: ['تعداد طبقات'] },
    derived: {
      buildings: 1,
      units: 20,
      owners: 18,
      tenants: 5,
      occupiedUnits: 20,
      vacantUnits: 0,
      managers: [],
    },
  }

  it('الزامی و اختیاری دو کادرِ جدا درونِ یک کادرند', async () => {
    routes.map = { '/complex/information': response }
    wrap(<ComplexInformationPage />)

    const form = await screen.findByRole('form', { name: 'اطلاعات مجتمع' })
    const required = within(form).getByRole('group', { name: 'اطلاعات الزامی' })
    const optional = within(form).getByRole('group', { name: 'اطلاعات اختیاری' })
    expect(within(required).getByLabelText('تعداد طبقات')).toBeInTheDocument()
    expect(within(required).queryByLabelText('کد پستی')).toBeNull()
    expect(within(optional).getByLabelText('کد پستی')).toBeInTheDocument()
  })

  it('فیلدِ لازمِ خالی و قالبِ غلط پیش از ارسال گفته می‌شود؛ رقمِ فارسی پذیرفته است', async () => {
    const user = userEvent.setup()
    routes.map = {
      '/complex/information': response,
      'PUT /complex/information': { message: 'ذخیره شد.' },
    }
    wrap(<ComplexInformationPage />)

    await user.type(await screen.findByLabelText('کد پستی'), '۱۲')
    await user.click(screen.getByLabelText('استخر'))
    await user.click(screen.getByRole('button', { name: 'ذخیره اطلاعات مجتمع' }))
    expect(await screen.findByText('تعداد طبقات را وارد کنید.')).toBeInTheDocument()
    expect(screen.getByText('کد پستی ده رقم است.')).toBeInTheDocument()
    expect(put()).toBeUndefined()

    await user.type(screen.getByLabelText('تعداد طبقات'), '۶')
    await user.clear(screen.getByLabelText('کد پستی'))
    await user.click(screen.getByRole('button', { name: 'ذخیره اطلاعات مجتمع' }))
    await waitFor(() => expect(put()).toBeDefined())
    // نوع، تعدادِ واحد و شمارش‌ها فقط نمایش‌اند؛ خالی یعنی null
    expect(bodyOf()).toEqual({
      name: 'مجتمع آفتاب',
      floors_count: 6,
      postal_code: null,
      facilities: ['elevator', 'pool'],
    })
  })
})

describe('«اطلاعات واحد»', () => {
  const unit = (assigned: boolean) => ({
    identity: assigned
      ? { digits: '', suffix: '', number: 'QR-1', relation: 'owner', assigned }
      : { digits: '', suffix: '', number: null, relation: null, assigned },
    fields: [
      {
        name: 'area',
        label: 'متراژ',
        kind: 'decimal',
        required: true,
        group: 'مشخصات',
        min: 1,
        max: 100000,
      },
    ],
    values: {},
    completion: { missing: ['متراژ'] },
  })

  it('شماره با دو ورودی (عدد و حرف) و نسبت فرستاده می‌شود', async () => {
    const user = userEvent.setup()
    routes.map = {
      '/my-unit/information': unit(false),
      'PUT /my-unit/information': { message: 'ذخیره شد.' },
    }
    wrap(<MyUnitPage />)

    await user.type(await screen.findByLabelText('شماره واحد (عدد)'), '۱۲')
    await user.type(screen.getByLabelText('حرف واحد (اگر دارد)'), 'ب')
    await user.selectOptions(screen.getByLabelText('مالک هستید یا مستأجر؟'), 'tenant')
    await user.type(screen.getByLabelText('متراژ'), '۹۵٫۵')
    await user.click(screen.getByRole('button', { name: 'ذخیره اطلاعات واحد' }))

    await waitFor(() => expect(put()).toBeDefined())
    expect(bodyOf()).toEqual({
      unit_digits: '12',
      unit_suffix: 'ب',
      relation: 'tenant',
      area: 95.5,
    })
  })

  it('واحدی که مدیر داده فقط دیده می‌شود و فرستاده نمی‌شود', async () => {
    const user = userEvent.setup()
    routes.map = {
      '/my-unit/information': unit(true),
      'PUT /my-unit/information': { message: 'ذخیره شد.' },
    }
    wrap(<MyUnitPage />)

    expect(await screen.findByLabelText('شماره واحد')).toBeDisabled()
    expect(screen.getByLabelText('مالک هستید یا مستأجر؟')).toBeDisabled()
    await user.type(screen.getByLabelText('متراژ'), '80')
    await user.click(screen.getByRole('button', { name: 'ذخیره اطلاعات واحد' }))
    await waitFor(() => expect(put()).toBeDefined())
    expect(bodyOf()).toEqual({ area: 80 })
  })
})
