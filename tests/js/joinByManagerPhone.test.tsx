import { act, fireEvent, render as rtlRender, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { ReactElement } from 'react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { JoinByManagerPhone } from '@/features/registrant/JoinByManagerPhone'
import { ApiError } from '@/shared/lib/apiError'

/**
 * درخواستِ عضویت با شماره‌ی مدیر («جزئیات ۳»، بندِ ۳): فرم چیزی درباره‌ی شماره نمی‌پرسد و نمی‌گوید؛ مجتمع را مدیر هنگامِ
 * تأیید انتخاب می‌کند. قاعده‌ی سرور: `MembershipPathsTest`.
 */

const apiMock = vi.fn()
vi.mock('@/shared/lib/api', () => ({
  api: (...args: unknown[]) => apiMock(...args),
  ApiError: class extends Error {
    errors: Record<string, string[]> = {}
  },
}))

const alerts = vi.hoisted(() => ({
  alertSuccess: vi.fn(() => Promise.resolve()),
  alertError: vi.fn(),
  toastError: vi.fn(),
}))
vi.mock('@/shared/lib/alert', () => alerts)

function render(ui: ReactElement) {
  return rtlRender(<QueryClientProvider client={new QueryClient()}>{ui}</QueryClientProvider>)
}

async function typePhone(phone: string) {
  fireEvent.change(screen.getByLabelText('شماره موبایل مدیر مجتمع'), { target: { value: phone } })
  // مکثِ پیش از پرسش (۴۰۰ میلی‌ثانیه)
  await act(async () => {
    await vi.advanceTimersByTimeAsync(450)
  })
}

const sendButton = () => screen.getByRole('button', { name: /ارسال درخواست/ })

describe('درخواست عضویت با شماره‌ی مدیر', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    apiMock.mockReset()
    Object.values(alerts).forEach((spy) => spy.mockClear())
    // پیش‌نویسِ شماره (۱۵/۵) میانِ آزمون‌ها نماند
    sessionStorage.clear()
  })
  afterEach(() => vi.useRealTimers())

  it('سامانه پیش از ارسال نمی‌پرسد و نمی‌گوید شماره مال مدیر است یا نه', async () => {
    apiMock.mockResolvedValue({})
    render(<JoinByManagerPhone />)

    await typePhone('0912000')
    expect(sendButton()).toHaveProperty('disabled', true)
    await typePhone('09120001111')
    expect(apiMock).not.toHaveBeenCalled()

    await act(async () => {
      fireEvent.click(sendButton())
      await Promise.resolve()
    })
    expect(apiMock).toHaveBeenCalledTimes(1)
    expect(apiMock).toHaveBeenLastCalledWith('/join-requests', {
      method: 'POST',
      body: { phone: '09120001111' },
    })
  })

  /* ۱۵/۵ (سندِ داشبوردِ اولیه ۹.۴، ۱۰.۲ و ۲.۳) */
  it('موفقیت فقط بعد از سرور؛ شماره پاک می‌شود و فرم برای شماره‌ی دیگر باز است', async () => {
    apiMock.mockResolvedValue({})
    render(<JoinByManagerPhone />)
    await typePhone('09120001111')
    await act(async () => {
      fireEvent.click(sendButton())
      await Promise.resolve()
      await Promise.resolve()
    })

    expect(alerts.alertSuccess).toHaveBeenCalledWith(
      'درخواست ارسال شد',
      'اگر این شماره برای مدیر مجتمع باشد، درخواست را می‌بیند و با تأیید او داشبورد واحدتان باز می‌شود.',
    )
    expect(screen.getByLabelText('شماره موبایل مدیر مجتمع')).toHaveValue('')
  })

  it('محدودیت ۷۲ ساعته Toast است، نه موفقیت؛ فرم و شماره می‌مانند', async () => {
    apiMock.mockRejectedValue(
      new ApiError(
        'برای این شماره قبلاً درخواست ارسال شده است.',
        409,
        {},
        undefined,
        undefined,
        'join_request.cooldown',
      ),
    )
    render(<JoinByManagerPhone />)
    await typePhone('09120001111')
    await act(async () => {
      fireEvent.click(sendButton())
      await Promise.resolve()
      await Promise.resolve()
    })

    expect(alerts.toastError).toHaveBeenCalledWith('برای این شماره قبلاً درخواست ارسال شده است.')
    expect(alerts.alertSuccess).not.toHaveBeenCalled()
    expect(screen.getByLabelText('شماره موبایل مدیر مجتمع')).toHaveValue('09120001111')
    expect(sendButton()).not.toHaveProperty('disabled', true)
  })

  it('شماره‌ی نیمه‌کاره با رفتن و برگشتن می‌ماند', () => {
    const first = render(<JoinByManagerPhone />)
    fireEvent.change(screen.getByLabelText('شماره موبایل مدیر مجتمع'), {
      target: { value: '0912' },
    })
    first.unmount()

    render(<JoinByManagerPhone />)
    expect(screen.getByLabelText('شماره موبایل مدیر مجتمع')).toHaveValue('0912')
  })
})
