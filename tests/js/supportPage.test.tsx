import { readFileSync } from 'node:fs'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * صفحه‌ی پشتیبانی (مرحلهٔ ۷ · فاز ۴): فرمِ بازخورد، چرخ، محتوا و صفِ ادمین.
 *
 * بخشِ سرورش در `tests/Feature/FeedbackTest.php` است و CSRF در آزمونِ مرورگر.
 */

const apiMock = vi.fn()

class FakeApiError extends Error {
  status: number
  errors: Record<string, string[]>
  constructor(message: string, status: number, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
  fieldError(field: string) {
    return this.errors[field]?.[0]
  }
}

vi.mock('@/shared/lib/api', () => ({
  api: (...args: unknown[]) => apiMock(...args),
  ApiError: FakeApiError,
  setCsrfToken: vi.fn(),
}))

vi.mock('@/shared/lib/alert', () => ({
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  alertError: vi.fn(),
  confirmAction: vi.fn(() => Promise.resolve(true)),
}))

const { FeedbackSection } = await import('@/features/landing/support/FeedbackSection')
const { SupportWheel } = await import('@/features/landing/support/SupportWheel')
const { SupportAnswer, emphasize } = await import('@/features/landing/support/SupportAnswer')
const { supportTopics } = await import('@/features/landing/support/supportContent')
const { DEFAULT_SITE_CONTENT } = await import('@/shared/hooks/useSiteContent')
const { FeedbackInboxPage } = await import('@/features/system/FeedbackInboxPage')

beforeEach(() => {
  apiMock.mockReset()
})

const PHONE_LABEL = 'شماره موبایل'

/** «نوعِ پیام» حالا فهرستِ انتخابی است (مرحلهٔ ۸ · فاز ۵)، نه دکمه‌های کنارِ هم */
async function pickCategory(user: ReturnType<typeof userEvent.setup>, label: string) {
  await user.click(screen.getByRole('combobox', { name: 'نوعِ پیام' }))
  await user.click(await screen.findByRole('option', { name: new RegExp(`^${label}`) }))
}

async function fillValid(user: ReturnType<typeof userEvent.setup>) {
  await pickCategory(user, 'گزارشِ مشکل')
  await user.type(screen.getByLabelText('متنِ پیام'), 'دکمه‌ی صدور قبض گاهی جواب نمی‌دهد.')
  await user.type(screen.getByLabelText(PHONE_LABEL), '09121234567')
}

// ─── فرمِ بازخورد ──────────────────────────────────────────────────────────

describe('فرمِ بازخورد', () => {
  it('فرمِ خالی به سرور نمی‌رود، خطای هر فیلد زیرِ خودش، و فوکوس روی اولین خطا', async () => {
    const user = userEvent.setup()
    render(<FeedbackSection />)

    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    expect(await screen.findByText('نوعِ پیام را انتخاب کنید.')).toBeInTheDocument()
    expect(screen.getByText('متنِ پیام دستِ‌کم ۱۰ نویسه باشد.')).toBeInTheDocument()
    // مرحلهٔ ۸ · فاز ۵: موبایل اجباری است
    expect(screen.getByText('شماره موبایل را وارد کنید.')).toBeInTheDocument()
    expect(screen.getByRole('combobox', { name: 'نوعِ پیام' })).toHaveFocus()
    expect(apiMock).not.toHaveBeenCalled()
  })

  it('بی‌موبایل درخواستی نمی‌رود و فوکوس به موبایل می‌رسد', async () => {
    const user = userEvent.setup()
    render(<FeedbackSection />)

    await pickCategory(user, 'انتقاد')
    await user.type(screen.getByLabelText('متنِ پیام'), 'متنی به‌اندازه‌ی کافی بلند برای آزمون.')
    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    expect(await screen.findByText('شماره موبایل را وارد کنید.')).toBeInTheDocument()
    expect(screen.getByLabelText(PHONE_LABEL)).toHaveFocus()
    expect(screen.getByLabelText(PHONE_LABEL)).toHaveAttribute('aria-invalid', 'true')
    expect(apiMock).not.toHaveBeenCalled()
  })

  it('شماره‌ی نامعتبر و پیوندِ زیاد پیش از ارسال گرفته می‌شوند', async () => {
    const user = userEvent.setup()
    render(<FeedbackSection />)

    await pickCategory(user, 'سایر')
    await user.type(screen.getByLabelText('متنِ پیام'), 'http://a.ir و http://b.ir و www.c.ir')
    await user.type(screen.getByLabelText(PHONE_LABEL), '0212')
    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    expect(await screen.findByText('حداکثر ۲ پیوند در پیام مجاز است.')).toBeInTheDocument()
    expect(screen.getByText('شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.')).toBeInTheDocument()
    expect(apiMock).not.toHaveBeenCalled()
  })

  it('موبایل: حرف و نماد هنگامِ تایپ و چسباندن وارد نمی‌شوند؛ رقمِ فارسی لاتین می‌شود', async () => {
    const user = userEvent.setup()
    render(<FeedbackSection />)
    const phone = screen.getByLabelText<HTMLInputElement>(PHONE_LABEL)

    await user.type(phone, '09ab')
    expect(phone.value).toBe('09')
    expect(await screen.findByText('فقط عدد وارد کنید.')).toBeInTheDocument()

    await user.clear(phone)
    await user.click(phone)
    await user.paste('۰۹۱۲-۱۲۳ ۴۵۶۷ تماس')
    expect(phone.value).toBe('09121234567')
  })

  it('نام: فقط حرفِ فارسی — انگلیسی، عدد و نماد هنگامِ تایپ و چسباندن حذف می‌شوند', async () => {
    const user = userEvent.setup()
    render(<FeedbackSection />)
    const name = screen.getByLabelText<HTMLInputElement>('نام (اختیاری)')

    await user.type(name, 'Ali علی2')
    expect(name.value).toBe('علی')
    expect(await screen.findByText(/نام فقط با حروف فارسی/)).toBeInTheDocument()

    await user.clear(name)
    await user.click(name)
    await user.paste('مریم! ۲ رضايي، <b>')
    // فاصله‌ی ته هنگامِ نوشتن می‌ماند (شاید نامِ خانوادگی در راه است)؛ ارسال و سرور می‌بُرندش
    expect(name.value.trim()).toBe('مریم رضایی')
  })

  it('ارسالِ درست، رقم‌های لاتین می‌فرستد و حالتِ موفق را نشان می‌دهد', async () => {
    const user = userEvent.setup()
    apiMock.mockResolvedValue({ message: 'پیامِ شما رسید. ممنون که وقت گذاشتید.' })
    render(<FeedbackSection />)

    await pickCategory(user, 'گزارشِ مشکل')
    await user.type(screen.getByLabelText('متنِ پیام'), 'دکمه‌ی صدور قبض گاهی جواب نمی‌دهد.')
    await user.type(screen.getByLabelText(PHONE_LABEL), '۰۹۱۲۱۲۳۴۵۶۷')
    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    expect(await screen.findByRole('status')).toHaveTextContent('پیامِ شما رسید')
    expect(apiMock).toHaveBeenCalledWith('/feedback', {
      method: 'POST',
      body: expect.objectContaining({ category: 'bug', phone: '09121234567', website: '' }),
    })
  })

  it('در حالِ ارسال، دکمه بسته است — دوبار-کلیک یک درخواست', async () => {
    const user = userEvent.setup()
    let release: (value: unknown) => void = () => {}
    apiMock.mockReturnValue(new Promise((resolve) => (release = resolve)))
    render(<FeedbackSection />)

    await fillValid(user)
    const button = screen.getByRole('button', { name: 'ارسالِ پیام' })
    await user.click(button)

    expect(await screen.findByRole('button', { name: 'در حالِ ارسال…' })).toBeDisabled()
    fireEvent.click(screen.getByRole('button', { name: 'در حالِ ارسال…' }))
    expect(apiMock).toHaveBeenCalledTimes(1)

    release({ message: 'رسید' })
  })

  it('خطای فیلدیِ سرور زیرِ همان فیلد می‌نشیند', async () => {
    const user = userEvent.setup()
    apiMock.mockRejectedValue(
      new FakeApiError('داده نامعتبر', 422, { message: ['حداکثر ۲ پیوند در پیام مجاز است.'] }),
    )
    render(<FeedbackSection />)

    await fillValid(user)
    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    const field = screen.getByLabelText('متنِ پیام')
    await waitFor(() => expect(field).toHaveAttribute('aria-invalid', 'true'))
    expect(screen.getByText('حداکثر ۲ پیوند در پیام مجاز است.')).toBeInTheDocument()
  })

  it('سقفِ نرخ پیامِ روشن می‌دهد، نه خطای خام', async () => {
    const user = userEvent.setup()
    apiMock.mockRejectedValue(new FakeApiError('Too Many Attempts.', 429))
    render(<FeedbackSection />)

    await fillValid(user)
    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    expect(await screen.findByText(/چند دقیقه‌ی دیگر دوباره امتحان کنید/)).toBeInTheDocument()
  })

  it('خطای سرور: نوشته‌ها می‌مانند، «رسید» نشان داده نمی‌شود، و «تلاش مجدد» همان را می‌فرستد', async () => {
    const user = userEvent.setup()
    apiMock
      .mockRejectedValueOnce(new FakeApiError('Server Error', 500))
      .mockResolvedValueOnce({ message: 'پیامِ شما رسید. ممنون که وقت گذاشتید.' })
    render(<FeedbackSection />)

    await fillValid(user)
    await user.click(screen.getByRole('button', { name: 'ارسالِ پیام' }))

    expect(await screen.findByText(/پیام فرستاده نشد/)).toBeInTheDocument()
    expect(screen.queryByText(/پیامِ شما رسید/)).toBeNull()
    expect(screen.getByLabelText<HTMLTextAreaElement>('متنِ پیام').value).toContain('صدور قبض')

    await user.click(screen.getByRole('button', { name: 'تلاش مجدد' }))

    expect(await screen.findByRole('status')).toHaveTextContent('پیامِ شما رسید')
    expect(apiMock).toHaveBeenCalledTimes(2)
    expect(apiMock.mock.calls[1][1]).toEqual(apiMock.mock.calls[0][1])
  })

  it('شمارنده‌ی متن: سقف در خودِ فیلد، و نزدیکِ سقف هشدار', async () => {
    const user = userEvent.setup()
    render(<FeedbackSection />)
    const message = screen.getByLabelText<HTMLTextAreaElement>('متنِ پیام')

    expect(message).toHaveAttribute('maxlength', '2000')
    await user.click(message)
    await user.paste('ا'.repeat(1950))
    expect(screen.getByTestId('feedback-counter')).toHaveTextContent('۵۰ نویسه مانده')

    await user.paste('ب'.repeat(80))
    expect(message.value).toHaveLength(2000)
    expect(screen.getByTestId('feedback-counter')).toHaveTextContent('به سقفِ متن رسیدید')
  })

  it('تله‌ی ربات برای انسان نادیدنی و بیرون از ترتیبِ Tab است', () => {
    const { container } = render(<FeedbackSection />)
    const trap = container.querySelector('input[name="website"]')!

    expect(trap.getAttribute('tabindex')).toBe('-1')
    expect(trap.closest('[aria-hidden="true"]')).not.toBeNull()
    // 🔴 `left: -10000px` در صفحه‌ی RTL اسکرولِ افقیِ ‎۱۰٬۰۰۰ پیکسلی می‌ساخت
    expect(trap.closest('.sr-only')).not.toBeNull()
  })
})

// ─── چرخ ───────────────────────────────────────────────────────────────────

describe('چرخِ پشتیبانی', () => {
  it('Enter و Space ربع را انتخاب می‌کنند', () => {
    const onSelect = vi.fn()
    render(<SupportWheel topics={supportTopics} activeId={null} onSelect={onSelect} />)
    const quarter = screen.getByRole('button', { name: new RegExp(supportTopics[2].title) })

    fireEvent.keyDown(quarter, { key: 'Enter' })
    fireEvent.keyDown(quarter, { key: ' ' })

    expect(onSelect).toHaveBeenCalledTimes(2)
    expect(onSelect).toHaveBeenCalledWith(supportTopics[2].id)
  })

  it('کلیک حاشیه‌ی مشکیِ مرورگر نمی‌گذارد', () => {
    render(<SupportWheel topics={supportTopics} activeId={null} onSelect={vi.fn()} />)

    for (const topic of supportTopics) {
      expect(screen.getByRole('button', { name: new RegExp(topic.title) })).toHaveClass(
        'outline-none',
      )
    }
  })
})

// ─── محتوا ─────────────────────────────────────────────────────────────────

describe('محتوای پشتیبانی', () => {
  const all = supportTopics.flatMap((topic) =>
    topic.entries.map((e) => `${e.question} ${e.answer}`),
  )

  /*
   * ⚠️ هر ادعا با کد سنجیده شد (STAGE7_ROADMAP). این‌ها همان ادعاهای نادرستِ
   * پیشین‌اند که نباید برگردند.
   */
  it('راهِ تماسی که وجود ندارد معرفی نمی‌شود', () => {
    const text = all.join(' ')

    expect(text).not.toMatch(/ایمیل[^ ]* (با ما|پشتیبانی)|از طریق ایمیل/)
    expect(text).not.toMatch(/ساعت ۹ تا ۱۷|ساعاتِ پاسخ/)
    // ساکن چیزی را مستقیم «شارژ» نمی‌کند (کیفِ پول از ۲۰۲۶-۱۰-۳۱ برداشته شد)
    expect(text).not.toMatch(/ساکن (می‌تواند )?(آن را )?شارژ(ش)? (می‌کند|کند)/)
  })

  it('بخشِ تماس، تلفن و شبکه‌ها را از تنظیماتِ سایت نشان می‌دهد', () => {
    const contact = supportTopics.find((topic) => topic.id === 'contact')!
    const channels = contact.entries.map((e) => e.channel).filter(Boolean)

    expect(channels).toEqual(['phone', 'social', 'feedback'])

    const phoneEntry = contact.entries.find((e) => e.channel === 'phone')!
    render(<SupportAnswer entry={phoneEntry} site={DEFAULT_SITE_CONTENT} onFeedback={vi.fn()} />)
    expect(screen.getByRole('link', { name: /۰۲۱/ })).toHaveAttribute('href', 'tel:02188776655')
  })

  it('«**پررنگ**» پررنگ می‌شود، نه ستاره — و هرگز HTML ساخته نمی‌شود', () => {
    const { container } = render(
      <p>{emphasize('بستن **با ساکن** است <img src=x onerror=alert(1)>')}</p>,
    )

    expect(container.textContent).not.toContain('**')
    expect(container.querySelector('strong')?.textContent).toBe('با ساکن')
    expect(container.querySelector('img')).toBeNull()
  })

  it('FAQِ گوگل از همان فایلی می‌آید که صفحه نشان می‌دهد', () => {
    const blade = readFileSync('resources/views/public/support.blade.php', 'utf8')

    expect(blade).toContain("resource_path('content/support-topics.json')")
    // 🔴 پیش از این پنج پرسشِ جدا اینجا نوشته شده بود که روی صفحه نبودند
    expect(blade).not.toContain('هزینه استفاده از ساکنا چقدر است؟')
  })
})

// ─── صفِ ادمین ─────────────────────────────────────────────────────────────

describe('بازخورد کاربران (صفِ ادمینِ کل)', () => {
  function row(overrides: Record<string, unknown> = {}) {
    return {
      id: 1,
      category: 'feedback',
      categoryLabel: 'بازخورد درباره‌ی تجربه‌ی کاربری',
      message: 'متنِ پیام',
      name: null,
      phone: '09121234567',
      status: 'new',
      statusLabel: 'تازه',
      createdAt: '2026-10-02T10:00:00+03:30',
      date: '۱۴۰۵/۰۷/۱۰',
      time: '۱۰:۰۰',
      member: null,
      replies: [],
      ...overrides,
    }
  }

  function renderInbox(rows: ReturnType<typeof row>[]) {
    apiMock.mockImplementation((path: string) =>
      path.startsWith('/system/feedback?')
        ? Promise.resolve({
            data: rows,
            meta: { currentPage: 1, lastPage: 1, total: rows.length },
            counts: { new: rows.length },
          })
        : Promise.resolve({ message: 'ok', feedback: rows[0] }),
    )
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    return render(
      <QueryClientProvider client={client}>
        <MemoryRouter>
          <FeedbackInboxPage />
        </MemoryRouter>
      </QueryClientProvider>,
    )
  }

  it('متنِ پیام و پاسخ متن رندر می‌شوند، نه HTML', async () => {
    const { container } = renderInbox([
      row({
        message: '<img src=x onerror="window.__xss=1"> متن',
        member: { name: 'نگین', via: 'phone' },
        replies: [{ id: 9, body: '<b>پاسخ</b>', author: 'مدیر سیستم', at: '۱۴۰۵/۰۷/۱۰ ۱۱:۰۰' }],
      }),
    ])

    expect(await screen.findByText(/onerror/)).toBeInTheDocument()
    expect(screen.getByText('<b>پاسخ</b>')).toBeInTheDocument()
    expect(container.querySelector('li img, li b')).toBeNull()
    expect(screen.getByRole('link', { name: /09121234567/ })).toHaveAttribute(
      'href',
      'tel:09121234567',
    )
  })

  it('عنوان «بازخورد کاربران»؛ تاریخ و ساعت جدا؛ عضو بودن از سرور', async () => {
    renderInbox([
      row({ id: 1, member: { name: 'نگین', via: 'account' } }),
      row({ id: 2, phone: '09129998888' }),
    ])

    expect(
      await screen.findByRole('heading', { level: 1, name: /بازخورد کاربران/ }),
    ).toBeInTheDocument()
    // سرصفحه پیش از رسیدنِ داده هست؛ منتظرِ خودِ سطرها
    expect(await screen.findAllByText('تاریخ ۱۴۰۵/۰۷/۱۰ · ساعت ۱۰:۰۰')).toHaveLength(2)
    expect(screen.getByText(/عضو سایت · نگین/)).toHaveTextContent('با حساب')
    expect(screen.getByText('عضو سایت نیست')).toBeInTheDocument()
  })

  it('پاسخ فقط برای عضو؛ غیرعضو راهِ تماس می‌گیرد', async () => {
    renderInbox([row({ id: 1, member: { name: 'نگین', via: 'phone' } }), row({ id: 2 })])

    expect(await screen.findByLabelText('پاسخ به نگین')).toBeInTheDocument()
    expect(screen.getAllByRole('textbox')).toHaveLength(1)
    expect(screen.getByText(/پاسخ داخلِ سایت ممکن نیست/)).toBeInTheDocument()
  })

  it('ارسالِ پاسخ همان متن را به همان بازخورد می‌فرستد و جعبه را پاک می‌کند', async () => {
    const user = userEvent.setup()
    renderInbox([row({ id: 7, member: { name: 'نگین', via: 'phone' } })])

    const box = await screen.findByLabelText('پاسخ به نگین')
    const send = screen.getByRole('button', { name: 'ارسالِ پاسخ' })
    // دکمه با طولِ متن خاموش نمی‌شود؛ کلیکِ خالی پیام می‌دهد و چیزی نمی‌فرستد
    expect(send).toBeEnabled()
    await user.click(send)
    expect(await screen.findByRole('alert')).toHaveTextContent('دست‌کم ۲ نویسه')
    expect(box).toHaveAttribute('aria-invalid', 'true')
    expect(apiMock).not.toHaveBeenCalledWith('/system/feedback/7/replies', expect.anything())

    await user.type(box, 'ممنون؛ بررسی شد.')
    expect(screen.queryByRole('alert')).toBeNull()
    await user.click(send)

    await waitFor(() =>
      expect(apiMock).toHaveBeenCalledWith('/system/feedback/7/replies', {
        method: 'POST',
        body: { body: 'ممنون؛ بررسی شد.' },
      }),
    )
    await waitFor(() => expect(box).toHaveValue(''))
  })
})
