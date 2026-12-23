import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, useLocation } from 'react-router-dom'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '@/shared/stores/authStore'

/**
 * «ورود با ایمیل» زیرِ فرمِ شماره (سندِ «فرم های ورود و ثبت نام»؛ مرحلهٔ ۱۶ · فاز ۴): ایمیل + رمز ← کدِ ایمیلی ← ورود، همه در
 * همان جریان. قاعده‌ها در سرور است (`EmailLoginTest`)؛ این‌جا ترتیبِ گام‌ها و آن‌چه فرستاده می‌شود.
 */

const apiMock = vi.hoisted(() => vi.fn())
const toastTopError = vi.hoisted(() => vi.fn())

vi.mock('@/shared/lib/api', async () => {
  const { ApiError } = await import('@/shared/lib/apiError')
  return { ApiError, api: apiMock, setCsrfToken: vi.fn() }
})
vi.mock('@/shared/lib/alert', () => ({
  toastTopError,
  toastTopSuccess: vi.fn(),
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  alertError: vi.fn(),
  confirmAction: vi.fn(),
}))
// پازل در jsdom کشیدنی نیست؛ همان جانشینِ `LoginForm.test.tsx`
vi.mock('@/features/auth/components/SlidePuzzle', () => ({
  SlidePuzzle: ({ onSolved }: { onSolved: (v: boolean) => void }) => (
    <button type="button" onClick={() => onSolved(true)}>
      حل-پازل
    </button>
  ),
}))

const { ApiError } = await import('@/shared/lib/apiError')
const { AuthPage } = await import('@/features/auth/AuthPage')

function Address() {
  const { pathname, search } = useLocation()
  return <output data-testid="address">{pathname + search}</output>
}

function open(at = '/auth') {
  render(
    <MemoryRouter initialEntries={[at]}>
      <AuthPage />
      <Address />
    </MemoryRouter>,
  )
}

/** فرم دو بار رسم می‌شود (دسکتاپ و موبایل)؛ در jsdom هر دو هستند و نخستین کافی است */
const first = <T,>(list: T[]) => list[0]

describe('ورود با ایمیل', () => {
  const replace = vi.fn()

  // ایمپورتِ سردِ ماژولِ تنبل با بودجه‌ی خودش، نه در بدنه‌ی نخستین آزمون
  beforeAll(async () => {
    await import('@/features/auth/rarePages')
  }, 30_000)

  beforeEach(() => {
    apiMock.mockReset()
    toastTopError.mockReset()
    replace.mockReset()
    useAuthStore.setState({ user: null, isLoading: false })
    vi.stubGlobal('location', { ...window.location, replace })
  })

  async function fill(email = 'ali@example.com', password = 'Sakena#2026') {
    await userEvent.type(first(await screen.findAllByLabelText('ایمیل')), email)
    await userEvent.type(first(screen.getAllByLabelText('رمز عبور')), password)
    await userEvent.click(first(screen.getAllByRole('button', { name: 'حل-پازل' })))
    await userEvent.click(first(screen.getAllByRole('button', { name: 'دریافت کد ایمیلی' })))
  }

  it('از فرمِ شماره با یک کلیک باز می‌شود، در آدرس می‌ماند و برمی‌گردد', async () => {
    open()
    await userEvent.click(first(screen.getAllByRole('button', { name: 'ورود با ایمیل' })))
    expect(await screen.findAllByLabelText('ایمیل')).not.toHaveLength(0)
    expect(screen.getByTestId('address')).toHaveTextContent('/auth?method=email')
    expect(screen.queryByLabelText('شماره موبایل')).toBeNull()

    await userEvent.click(first(screen.getAllByRole('button', { name: 'ورود با شماره موبایل' })))
    expect(screen.getAllByLabelText('شماره موبایل')).not.toHaveLength(0)
  })

  it('در زبانه‌ی ثبت‌نام این گزینه نیست', () => {
    open('/auth?tab=register&method=email')
    expect(screen.queryByRole('button', { name: 'ورود با ایمیل' })).toBeNull()
    expect(screen.queryByLabelText('ایمیل')).toBeNull()
  })

  it('ایمیل و رمزِ درست ← کد در همان صفحه ← ورود', async () => {
    apiMock.mockImplementation((path: string) =>
      Promise.resolve(
        path === '/login/email' ? { email: 'ali@example.com', dev_code: '654321' } : { user: {} },
      ),
    )
    open('/auth?method=email')
    await fill('Ali@Example.com')

    expect(await screen.findByTestId('email-code-step')).toHaveTextContent('ali@example.com')
    expect(screen.getByTestId('address')).toHaveTextContent('/auth?method=email')
    expect(screen.getByText(/ارسال مجدد کد تا \d+ ثانیه/)).toBeInTheDocument()

    await userEvent.click(screen.getByLabelText('رقم 1 کد'))
    await userEvent.paste('654321')
    await waitFor(() => expect(replace).toHaveBeenCalledOnce())

    expect(apiMock.mock.calls).toEqual([
      [
        '/login/email',
        { method: 'POST', body: { email: 'ali@example.com', password: 'Sakena#2026' } },
      ],
      ['/login/verify', { method: 'POST', body: { code: '654321' } }],
    ])
  })

  it('ایمیل یا رمزِ نادرست: پیام، بی رفتن به گامِ کد', async () => {
    apiMock.mockRejectedValue(
      new ApiError('نامعتبر', 422, { email: ['ایمیل یا رمز عبور نادرست است.'] }),
    )
    open('/auth?method=email')
    await fill()

    await waitFor(() => expect(toastTopError).toHaveBeenCalledWith('ایمیل یا رمز عبور نادرست است.'))
    expect(screen.queryByTestId('email-code-step')).toBeNull()
    expect(first(screen.getAllByLabelText('ایمیل'))).toHaveAttribute('aria-invalid', 'true')
  })

  it('کدِ نادرست زیرِ همان خانه‌ها می‌آید و کاربر وارد نمی‌شود', async () => {
    apiMock.mockImplementation((path: string) =>
      path === '/login/email'
        ? Promise.resolve({ email: 'ali@example.com', dev_code: null })
        : Promise.reject(new ApiError('نامعتبر', 422, { code: ['کد نادرست است.'] })),
    )
    open('/auth?method=email')
    await fill()
    await userEvent.click(await screen.findByLabelText('رقم 1 کد'))
    await userEvent.paste('111111')

    expect(await screen.findByRole('alert')).toHaveTextContent('کد نادرست است.')
    expect(replace).not.toHaveBeenCalled()
    expect(screen.getByLabelText('رقم 1 کد')).toHaveValue('')
  })
})
