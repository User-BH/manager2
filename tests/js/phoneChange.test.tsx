import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PhoneField } from '@/features/profile/PhoneField'
import { EmailLoginCard } from '@/features/profile/EmailLoginCard'

/**
 * دو تغییرِ کد‌دارِ «اطلاعات کاربری»: موبایل و ایمیل + رمزِ ورود. هر دو
 * دوگامی‌اند، کد در پنجره‌ی خودش وارد می‌شود («جزئیات ۱»، بندِ ۲۳)، هیچ شناسه‌ی حسابی از کلاینت نمی‌رود و تا تأییدِ کد چیزی «عوض‌شده» نشان داده نمی‌شود.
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
const edit = () => userEvent.click(screen.getByRole('button', { name: 'ویرایش شماره موبایل' }))
const askCode = () => screen.getByRole('button', { name: 'دریافت کد برای شماره جدید' })

describe('تغییر شماره‌ی حساب', () => {
  it('ورودی قفل است؛ ویرایش ← شماره ← پنجره‌ی کد ← تأیید، بدون هیچ رمزی', async () => {
    const onChanged = vi.fn()
    render(<PhoneField currentPhone="09125550001" onChanged={onChanged} />)

    expect(phone()).toHaveValue('09125550001')
    expect(phone()).toBeDisabled()
    expect(screen.queryByRole('button', { name: /دریافت کد/ })).toBeNull()

    await edit()
    expect(phone()).toBeEnabled()
    expect(askCode()).toBeDisabled()
    await userEvent.clear(phone())
    await userEvent.type(phone(), '۰۹۱۲۵۵۵۰۰۹۹')
    await userEvent.click(askCode())

    const dialog = await screen.findByRole('dialog', { name: 'تأیید شماره موبایل جدید' })
    expect(dialog).toHaveTextContent('۰۹۱۲۵۵۵۰۰۹۹')
    expect(onChanged).not.toHaveBeenCalled()
    await userEvent.type(screen.getByLabelText('کد پیامکی'), '۱۲۳۴۵۶')
    await userEvent.click(screen.getByRole('button', { name: /تأیید کد/ }))

    await waitFor(() => expect(onChanged).toHaveBeenCalledOnce())
    expect(calls.list).toEqual([
      { path: '/profile/phone', body: { phone: '09125550099' } },
      { path: '/profile/phone/verify', body: { code: '123456' } },
    ])
    await waitFor(() => expect(phone()).toBeDisabled())
  })

  it('جز شماره‌ی ایران تایپ نمی‌شود و دلیلش زیر ورودی می‌آید؛ شماره و کد ناقص فرستاده نمی‌شوند', async () => {
    render(<PhoneField currentPhone="09125550001" onChanged={vi.fn()} />)
    await edit()

    await userEvent.clear(phone())
    await userEvent.type(phone(), 'علیab5')
    expect(phone()).toHaveValue('')
    expect(screen.getByRole('alert')).toHaveTextContent('۰۹')
    await userEvent.type(phone(), '0912x555')
    expect(phone()).toHaveValue('0912555')
    await userEvent.click(askCode())
    expect(await screen.findByText('شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)

    await userEvent.type(phone(), '00991234')
    expect(phone()).toHaveValue('09125550099')
    await userEvent.click(askCode())
    await userEvent.type(await screen.findByLabelText('کد پیامکی'), '123')
    await userEvent.click(screen.getByRole('button', { name: /تأیید کد/ }))
    expect(await screen.findByText('کد ۶ رقمی را وارد کنید.')).toBeTruthy()
    expect(calls.list).toHaveLength(1)
  })

  it('انصراف شماره‌ی فعلی را برمی‌گرداند و Enter فرم بیرونی را نمی‌فرستد', async () => {
    const outer = vi.fn((event: React.FormEvent) => event.preventDefault())
    render(
      <form onSubmit={outer}>
        <PhoneField currentPhone="09125550001" onChanged={vi.fn()} />
        <button type="submit">ذخیره</button>
      </form>,
    )
    await edit()
    await userEvent.clear(phone())
    await userEvent.type(phone(), '0912')
    await userEvent.click(screen.getByRole('button', { name: 'انصراف از ویرایش شماره موبایل' }))
    expect(phone()).toHaveValue('09125550001')

    await edit()
    await userEvent.clear(phone())
    await userEvent.type(phone(), '09125550099{Enter}')
    expect(await screen.findByLabelText('کد پیامکی')).toBeInTheDocument()
    expect(outer).not.toHaveBeenCalled()
  })
})

describe('فرم «ایمیل و رمز عبور»', () => {
  const email = () => screen.getByLabelText('ایمیل')
  const password = () => screen.getByLabelText('رمز عبور')
  const repeat = () => screen.getByLabelText('تکرار رمز عبور')
  const submit = () => screen.getByRole('button', { name: 'ثبت ایمیل و رمز عبور' })

  it('سه ورودی، سپس کد در پنجره؛ ایمیل با حروف کوچک می‌رود و تکرار رمز نه', async () => {
    const onChanged = vi.fn()
    render(<EmailLoginCard email={null} active={false} onChanged={onChanged} />)
    expect(screen.queryByRole('button', { name: /ویرایش/ })).toBeNull()

    await userEvent.type(email(), 'Ali@Example.com')
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.type(repeat(), 'Sakena#2026')
    expect(screen.getByRole('meter', { name: 'قدرت رمز' })).toHaveAttribute('aria-valuetext', 'قوی')
    await userEvent.click(submit())

    const dialog = await screen.findByRole('dialog', { name: 'تأیید ایمیل' })
    expect(dialog).toHaveTextContent('ali@example.com')
    await userEvent.type(screen.getByLabelText('کد ایمیلی'), '123456')
    expect(onChanged).not.toHaveBeenCalled()
    await userEvent.click(screen.getByRole('button', { name: /تأیید کد/ }))

    await waitFor(() => expect(onChanged).toHaveBeenCalledOnce())
    expect(calls.list).toEqual([
      { path: '/profile/email-login', body: { email: 'ali@example.com', password: 'Sakena#2026' } },
      { path: '/profile/email-login/verify', body: { code: '123456' } },
    ])
    // رمز پس از ثبت در صفحه نمی‌ماند
    expect(password()).toHaveValue('')
  })

  it('بعد از ثبت هر سه ورودی قفل‌اند تا «ویرایش»', async () => {
    render(<EmailLoginCard email="ali@example.com" active onChanged={vi.fn()} />)
    for (const field of [email(), password(), repeat()]) expect(field).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'ثبت ایمیل و رمز عبور' })).toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'ویرایش ایمیل و رمز' }))
    for (const field of [email(), password(), repeat()]) expect(field).toBeEnabled()
    expect(submit()).toBeInTheDocument()
  })

  it('حرف فارسی تایپ نمی‌شود؛ رمز کوتاه و تکرار متفاوت زیر همان ورودی گفته می‌شود', async () => {
    render(<EmailLoginCard email={null} active={false} onChanged={vi.fn()} />)

    await userEvent.type(email(), 'علیali@example.com')
    expect(email()).toHaveValue('ali@example.com')
    await userEvent.type(password(), 'رمزabc')
    expect(password()).toHaveValue('abc')
    await userEvent.type(repeat(), 'abd')
    await userEvent.click(submit())
    expect(await screen.findByText('رمز عبور باید حداقل ۸ کاراکتر باشد.')).toBeTruthy()

    await userEvent.type(password(), '12345')
    await userEvent.click(submit())
    expect(await screen.findByText('تکرار رمز عبور با رمز عبور یکی نیست.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)

    // ترکیبِ حرفِ بزرگ و نماد پیشنهاد است، نه شرط
    await userEvent.clear(repeat())
    await userEvent.type(repeat(), 'abc12345')
    await userEvent.click(submit())
    expect(await screen.findByRole('dialog')).toBeInTheDocument()
  })

  it('تکرار رمز پیش از نوشته شدن قرمز نمی‌شود، ولی با تغییر رمز دوباره سنجیده می‌شود', async () => {
    render(<EmailLoginCard email={null} active={false} onChanged={vi.fn()} />)
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.click(repeat())
    await act(() => new Promise((resolve) => setTimeout(resolve, 20)))
    expect(repeat()).not.toHaveAttribute('aria-invalid', 'true')
    expect(screen.queryByText(/تکرار رمز عبور با|تکرار رمز عبور را/)).toBeNull()

    await userEvent.type(repeat(), 'Sakena#2026')
    await userEvent.type(password(), '7')
    expect(await screen.findByText('تکرار رمز عبور با رمز عبور یکی نیست.')).toBeTruthy()
  })

  it('ایمیل نامعتبر فرستاده نمی‌شود و خطای سرور زیر همان ورودی می‌نشیند', async () => {
    render(<EmailLoginCard email={null} active={false} onChanged={vi.fn()} />)
    await userEvent.type(email(), 'ali@example')
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.type(repeat(), 'Sakena#2026')
    await userEvent.click(submit())
    expect(await screen.findByText('ایمیل معتبر نیست.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)

    calls.fail = { path: '/profile/email-login', errors: { email: ['کمی صبر کنید.'] } }
    await userEvent.type(email(), '.com')
    await userEvent.click(submit())
    expect(await screen.findByText('کمی صبر کنید.')).toBeTruthy()
    expect(screen.queryByRole('dialog')).toBeNull()
  })

  it('ارسال دوباره بعد از ۶۰ ثانیه همان ایمیل و رمز را می‌فرستد', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    try {
      render(<EmailLoginCard email="ali@example.com" active={false} onChanged={vi.fn()} />)
      fireEvent.change(password(), { target: { value: 'Sakena#2026' } })
      fireEvent.change(repeat(), { target: { value: 'Sakena#2026' } })
      fireEvent.click(submit())
      await screen.findByLabelText('کد ایمیلی')
      expect(screen.queryByRole('button', { name: /ارسال دوباره/ })).toBeNull()

      for (let i = 0; i < 61; i++) await act(() => vi.advanceTimersByTimeAsync(1000))
      fireEvent.click(screen.getByRole('button', { name: /ارسال دوباره/ }))
      await waitFor(() => expect(calls.list).toHaveLength(2))
      expect(calls.list[1]).toEqual(calls.list[0])
    } finally {
      vi.useRealTimers()
    }
  })
})
