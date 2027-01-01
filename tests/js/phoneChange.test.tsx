import { act, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PhoneField } from '@/features/profile/PhoneField'
import { CredentialsCard } from '@/features/profile/CredentialsCard'

/**
 * دو راهِ ورود در «اطلاعات کاربری»: موبایل (دوگامی، کد در پنجره‌ی خودش؛ «جزئیات ۱»، بندِ ۲۳) و نام کاربری + رمز («جزئیات ۸»، بندِ ۶).
 * هیچ شناسه‌ی حسابی از کلاینت نمی‌رود.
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

describe('فرم «نام کاربری و رمز عبور»', () => {
  const username = () => screen.getByLabelText('نام کاربری')
  const password = () => screen.getByLabelText('رمز عبور')
  const repeat = () => screen.getByLabelText('تکرار رمز عبور')
  const submit = () => screen.getByRole('button', { name: 'ثبت نام کاربری و رمز عبور' })
  const PATH = '/profile/credentials'

  it('قاعده‌ی نام کاربری نوشته شده؛ با حروف کوچک می‌رود و تکرار رمز نه', async () => {
    const onChanged = vi.fn()
    render(<CredentialsCard username={null} active={false} onChanged={onChanged} />)
    expect(screen.getByText(/فقط با حروف انگلیسی نوشته شود/)).toHaveTextContent(
      'عدد، نماد، فاصله و حروف فارسی مجاز نیست',
    )
    expect(screen.queryByText(/ایمیل/)).toBeNull()
    expect(screen.queryByRole('button', { name: /ویرایش/ })).toBeNull()

    await userEvent.type(username(), 'AliRezaei')
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.type(repeat(), 'Sakena#2026')
    expect(screen.getByRole('meter', { name: 'قدرت رمز' })).toHaveAttribute('aria-valuetext', 'قوی')
    await userEvent.click(submit())

    await waitFor(() => expect(onChanged).toHaveBeenCalledOnce())
    expect(calls.list).toEqual([
      { path: PATH, body: { username: 'alirezaei', password: 'Sakena#2026' } },
    ])
    // رمز پس از ثبت در صفحه نمی‌ماند
    expect(password()).toHaveValue('')
  })

  it('بعد از ثبت هر سه ورودی قفل‌اند تا «ویرایش»', async () => {
    render(<CredentialsCard username="alirezaei" active onChanged={vi.fn()} />)
    for (const field of [username(), password(), repeat()]) expect(field).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'ثبت نام کاربری و رمز عبور' })).toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'ویرایش نام کاربری و رمز' }))
    for (const field of [username(), password(), repeat()]) expect(field).toBeEnabled()
    expect(submit()).toBeInTheDocument()
  })

  it('نویسه‌ی نامجاز تایپ نمی‌شود؛ نام و رمز کوتاه و تکرار متفاوت زیر همان ورودی گفته می‌شود', async () => {
    render(<CredentialsCard username={null} active={false} onChanged={vi.fn()} />)

    await userEvent.type(username(), 'علی1a_l.i')
    expect(username()).toHaveValue('ali')
    await userEvent.type(password(), 'رمزabc')
    expect(password()).toHaveValue('abc')
    await userEvent.type(repeat(), 'abd')
    await userEvent.click(submit())
    expect(await screen.findByText(/نام کاربری باید ۴ تا ۳۲ حرف انگلیسی باشد/)).toBeTruthy()
    expect(await screen.findByText('رمز عبور باید حداقل ۸ کاراکتر باشد.')).toBeTruthy()

    await userEvent.type(username(), 'rezaei')
    await userEvent.type(password(), '12345')
    await userEvent.click(submit())
    expect(await screen.findByText('تکرار رمز عبور با رمز عبور یکی نیست.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)

    // ترکیبِ حرفِ بزرگ و نماد پیشنهاد است، نه شرط
    await userEvent.clear(repeat())
    await userEvent.type(repeat(), 'abc12345')
    await userEvent.click(submit())
    await waitFor(() => expect(calls.list).toHaveLength(1))
  })

  it('رمزی که همان نام کاربری است فرستاده نمی‌شود', async () => {
    render(<CredentialsCard username={null} active={false} onChanged={vi.fn()} />)
    await userEvent.type(username(), 'alirezaei')
    await userEvent.type(password(), 'AliRezaei')
    await userEvent.type(repeat(), 'AliRezaei')
    await userEvent.click(submit())
    expect(await screen.findByText('رمز عبور نباید همان نام کاربری باشد.')).toBeTruthy()
    expect(calls.list).toHaveLength(0)
  })

  it('تکرار رمز پیش از نوشته شدن قرمز نمی‌شود، ولی با تغییر رمز دوباره سنجیده می‌شود', async () => {
    render(<CredentialsCard username={null} active={false} onChanged={vi.fn()} />)
    await userEvent.type(username(), 'alirezaei')
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.click(repeat())
    await act(() => new Promise((resolve) => setTimeout(resolve, 20)))
    expect(repeat()).not.toHaveAttribute('aria-invalid', 'true')
    expect(screen.queryByText(/تکرار رمز عبور با|تکرار رمز عبور را/)).toBeNull()

    await userEvent.type(repeat(), 'Sakena#2026')
    await userEvent.type(password(), '7')
    expect(await screen.findByText('تکرار رمز عبور با رمز عبور یکی نیست.')).toBeTruthy()
  })

  it('خطای سرور زیر همان ورودی می‌نشیند', async () => {
    calls.fail = { path: PATH, errors: { username: ['این نام کاربری قبلاً گرفته شده است.'] } }
    render(<CredentialsCard username={null} active={false} onChanged={vi.fn()} />)
    await userEvent.type(username(), 'alirezaei')
    await userEvent.type(password(), 'Sakena#2026')
    await userEvent.type(repeat(), 'Sakena#2026')
    await userEvent.click(submit())
    expect(await screen.findByText('این نام کاربری قبلاً گرفته شده است.')).toBeTruthy()
  })
})
