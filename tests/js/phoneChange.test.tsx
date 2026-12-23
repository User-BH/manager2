import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PhoneField } from '@/features/profile/PhoneField'
import { EmailLoginCard } from '@/features/profile/EmailLoginCard'

/**
 * دو تغییرِ کد‌دارِ «اطلاعات کاربری»: موبایل (مرحلهٔ ۹، از ۱۶/۴ درونِ فرمِ «اطلاعات شخصی») و ایمیل + رمزِ ورود (۱۶/۴). هر دو
 * دوگامی‌اند، کد همان‌جا وارد می‌شود، هیچ شناسه‌ی حسابی از کلاینت نمی‌رود و تا تأییدِ کد چیزی «عوض‌شده» نشان داده نمی‌شود.
 */

const calls = vi.hoisted(() => ({
  list: [] as { path: string; body: unknown }[],
  fail: null as null | { path: string; errors: Record<string, string[]> },
}))

vi.mock('@/shared/lib/api', async () => {
  const { ApiError } = await import('@/shared/lib/apiError')
  return {
    ApiError,
    api: vi.fn((path: string, options?: { body?: unknown }) => {
      calls.list.push({ path, body: options?.body })
      if (calls.fail?.path === path) {
        return Promise.reject(new ApiError('نامعتبر', 422, calls.fail.errors))
      }
      return Promise.resolve({ message: 'انجام شد.', devCode: '123456' })
    }),
  }
})
vi.mock('@/shared/lib/alert', () => ({
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  alertError: vi.fn(),
}))

beforeEach(() => {
  calls.list = []
  calls.fail = null
})

const phone = () => screen.getByLabelText('شماره موبایل')

describe('تغییرِ شماره‌ی حساب', () => {
  it('شماره‌ی تازه و سپس کد می‌رود؛ رقمِ فارسی لاتین می‌شود و هیچ شناسه‌ای نه', async () => {
    const onChanged = vi.fn()
    render(<PhoneField currentPhone="09125550001" onChanged={onChanged} />)

    // شماره‌ی فعلی از ثبت‌نام پر است و بی تغییر، دکمه‌ی کدی نیست
    expect(phone()).toHaveValue('09125550001')
    expect(screen.queryByRole('button', { name: /دریافتِ کد/ })).toBeNull()

    await userEvent.clear(phone())
    await userEvent.type(phone(), '۰۹۱۲۵۵۵۰۰۹۹')
    await userEvent.click(screen.getByRole('button', { name: /دریافتِ کد/ }))

    const codeInput = await screen.findByLabelText('کدِ پیامک‌شده به 09125550099')
    expect(onChanged).not.toHaveBeenCalled()
    await userEvent.type(codeInput, '۱۲۳۴۵۶')
    await userEvent.click(screen.getByRole('button', { name: /تأییدِ کد/ }))

    await waitFor(() => expect(onChanged).toHaveBeenCalledOnce())
    expect(calls.list).toEqual([
      { path: '/profile/phone', body: { phone: '09125550099' } },
      { path: '/profile/phone/verify', body: { code: '123456' } },
    ])
  })

  it('شماره‌ی نامعتبر و کدِ ناقص اصلاً فرستاده نمی‌شوند', async () => {
    render(<PhoneField currentPhone="09125550001" onChanged={vi.fn()} />)

    await userEvent.clear(phone())
    await userEvent.type(phone(), '12345')
    await userEvent.click(screen.getByRole('button', { name: /دریافتِ کد/ }))
    expect(await screen.findByText('شماره باید به شکل ۰۹xxxxxxxxx باشد.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)

    await userEvent.clear(phone())
    await userEvent.type(phone(), '09125550099')
    await userEvent.click(screen.getByRole('button', { name: /دریافتِ کد/ }))
    await userEvent.type(await screen.findByLabelText(/کدِ پیامک‌شده/), '123')
    await userEvent.click(screen.getByRole('button', { name: /تأییدِ کد/ }))
    expect(await screen.findByText('کدِ ۶ رقمی را وارد کنید.')).toBeTruthy()
    expect(calls.list).toHaveLength(1)
  })

  it('Enter در فیلدِ موبایل کد می‌خواهد، نه ذخیره‌ی فرمِ بیرونی', async () => {
    const outer = vi.fn((event: React.FormEvent) => event.preventDefault())
    render(
      <form onSubmit={outer}>
        <PhoneField currentPhone="09125550001" onChanged={vi.fn()} />
        <button type="submit">ذخیره</button>
      </form>,
    )
    await userEvent.clear(phone())
    await userEvent.type(phone(), '09125550099{Enter}')
    expect(await screen.findByLabelText(/کدِ پیامک‌شده/)).toBeInTheDocument()
    expect(outer).not.toHaveBeenCalled()
  })
})

describe('ثبتِ «ورود با ایمیل»', () => {
  const email = () => screen.getByLabelText('ایمیل')
  const password = () => screen.getByLabelText('رمز عبور')
  const request = () => screen.getByRole('button', { name: /دریافتِ کدِ ایمیلی/ })

  it('ایمیل و رمز، سپس کد زیرِ همان فرم؛ ایمیل با حروفِ کوچک می‌رود', async () => {
    const onChanged = vi.fn()
    render(<EmailLoginCard email={null} active={false} onChanged={onChanged} />)

    await userEvent.type(email(), 'Ali@Example.com')
    await userEvent.type(password(), 'Sakena#2026')
    expect(screen.getByRole('meter', { name: 'قدرتِ رمز' })).toHaveAttribute(
      'aria-valuetext',
      'قوی',
    )
    await userEvent.click(request())

    await userEvent.type(
      await screen.findByLabelText('کدِ فرستاده‌شده به ali@example.com'),
      '123456',
    )
    expect(onChanged).not.toHaveBeenCalled()
    await userEvent.click(screen.getByRole('button', { name: /تأییدِ کد/ }))

    await waitFor(() => expect(onChanged).toHaveBeenCalledOnce())
    expect(calls.list).toEqual([
      { path: '/profile/email-login', body: { email: 'ali@example.com', password: 'Sakena#2026' } },
      { path: '/profile/email-login/verify', body: { code: '123456' } },
    ])
    // رمز پس از ثبت در صفحه نمی‌ماند
    expect(password()).toHaveValue('')
  })

  it.each([
    ['sakena#2026', 'حرف بزرگ انگلیسی'],
    ['SAKENA#2026', 'حرف کوچک انگلیسی'],
    ['Sakena2026', 'نماد (مثل ! @ #)'],
    ['Sakena#Sakena', 'عدد'],
    ['Sa#2026', 'دست‌کم ۸ نویسه'],
  ])('رمزِ «%s» رد می‌شود و می‌گوید چه کم دارد: %s', async (weak, missing) => {
    render(<EmailLoginCard email={null} active={false} onChanged={vi.fn()} />)

    await userEvent.type(email(), 'ali@example.com')
    await userEvent.type(password(), weak)
    expect(screen.getByRole('meter')).not.toHaveAttribute('aria-valuetext', 'قوی')
    await userEvent.click(request())

    expect(await screen.findByText(`رمز باید این‌ها را هم داشته باشد: ${missing}.`)).toBeTruthy()
    expect(calls.list).toHaveLength(0)
  })

  it('ایمیلِ نامعتبر فرستاده نمی‌شود و خطای سرور زیرِ همان فیلد می‌نشیند', async () => {
    render(<EmailLoginCard email={null} active={false} onChanged={vi.fn()} />)
    await userEvent.type(email(), 'ali@example')
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.click(request())
    expect(await screen.findByText('ایمیل معتبر نیست.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)

    calls.fail = { path: '/profile/email-login', errors: { email: ['کمی صبر کنید.'] } }
    await userEvent.type(email(), '.com')
    await userEvent.click(request())
    expect(await screen.findByText('کمی صبر کنید.')).toBeTruthy()
    expect(screen.queryByLabelText(/کدِ فرستاده‌شده/)).toBeNull()
  })

  it('ارسالِ دوباره پس از ۶۰ ثانیه همان ایمیل و رمز را می‌فرستد', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    try {
      render(<EmailLoginCard email="ali@example.com" active onChanged={vi.fn()} />)
      fireEvent.change(password(), { target: { value: 'Sakena#2026' } })
      fireEvent.click(request())
      await screen.findByLabelText(/کدِ فرستاده‌شده/)
      expect(screen.queryByRole('button', { name: /ارسالِ دوباره/ })).toBeNull()

      for (let i = 0; i < 61; i++) await act(() => vi.advanceTimersByTimeAsync(1000))
      fireEvent.click(screen.getByRole('button', { name: /ارسالِ دوباره/ }))
      await waitFor(() => expect(calls.list).toHaveLength(2))
      expect(calls.list[1]).toEqual(calls.list[0])
    } finally {
      vi.useRealTimers()
    }
  })
})
