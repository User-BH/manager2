import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, useLocation } from 'react-router-dom'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '@/shared/stores/authStore'

/**
 * «ورود با رمز عبور» زیرِ فرمِ شماره («جزئیات ۸»، بندِ ۶): نام کاربری + رمز ← ورود. قاعده‌ها در سرور است (`PasswordLoginTest`)؛
 * این‌جا رفتارِ فرم و آن‌چه فرستاده می‌شود.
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

describe('ورود با رمز عبور', () => {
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

  async function fill(username = 'alirezaei', password = 'Sakena#2026') {
    await userEvent.type(first(await screen.findAllByLabelText('نام کاربری')), username)
    await userEvent.type(first(screen.getAllByLabelText('رمز عبور')), password)
    await userEvent.click(first(screen.getAllByRole('button', { name: 'حل-پازل' })))
    await userEvent.click(first(screen.getAllByRole('button', { name: 'ورود به پنل' })))
  }

  it('از فرم شماره با یک کلیک باز می‌شود، در آدرس می‌ماند و برمی‌گردد', async () => {
    open()
    expect(screen.queryByText(/ایمیل/)).toBeNull()
    await userEvent.click(first(screen.getAllByRole('button', { name: 'ورود با رمز عبور' })))
    expect(await screen.findAllByLabelText('نام کاربری')).not.toHaveLength(0)
    expect(screen.getByTestId('address')).toHaveTextContent('/auth?method=password')
    expect(screen.queryByLabelText('شماره موبایل')).toBeNull()

    await userEvent.click(first(screen.getAllByRole('button', { name: 'ورود با شماره موبایل' })))
    expect(screen.getAllByLabelText('شماره موبایل')).not.toHaveLength(0)
  })

  it('در زبانه‌ی ثبت‌نام این گزینه نیست', () => {
    open('/auth?tab=register&method=password')
    expect(screen.queryByRole('button', { name: 'ورود با رمز عبور' })).toBeNull()
    expect(screen.queryByLabelText('نام کاربری')).toBeNull()
  })

  it('نام کاربری و رمز درست ← ورود، بی کد', async () => {
    apiMock.mockResolvedValue({ user: {} })
    open('/auth?method=password')
    await fill('AliRezaei')

    await waitFor(() => expect(replace).toHaveBeenCalledOnce())
    expect(apiMock.mock.calls).toEqual([
      [
        '/login',
        {
          method: 'POST',
          body: { identifier_type: 'username', username: 'alirezaei', password: 'Sakena#2026' },
        },
      ],
    ])
  })

  it('عدد، نماد و حرف فارسی در نام کاربری تایپ نمی‌شود و دلیلش گفته می‌شود', async () => {
    open('/auth?method=password')
    const input = first(await screen.findAllByLabelText('نام کاربری'))
    await userEvent.type(input, 'Ali7رضاx_')
    expect(input).toHaveValue('alix')
    expect(screen.getByText('نام کاربری فقط با حروف انگلیسی نوشته می‌شود.')).toBeInTheDocument()
  })

  it('نام کاربری یا رمز نادرست: پیام، بدون ورود', async () => {
    const message = 'نام کاربری یا رمز عبور نادرست است.'
    apiMock.mockRejectedValue(new ApiError('نامعتبر', 422, { username: [message] }))
    open('/auth?method=password')
    await fill()

    await waitFor(() => expect(toastTopError).toHaveBeenCalledWith(message))
    expect(replace).not.toHaveBeenCalled()
    expect(first(screen.getAllByLabelText('نام کاربری'))).toHaveAttribute('aria-invalid', 'true')
  })
})
