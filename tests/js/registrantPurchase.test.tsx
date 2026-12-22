import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { RegistrantPurchasePage } from '@/features/registrant/RegistrantPurchasePage'
import type { AccountSettingsResponse } from '@/shared/ui/plans/types'

/**
 * خریدِ حسابِ اولیه با جادوی ۱۶/۲ (سندِ «اولیه»):
 *
 *   نوعِ مجتمع ← نام و تعدادِ واحد ← پلن ← مدت ← پرداخت
 *
 * فقط پرداختِ آنلاین، بی رسید؛ فرم نوع، نام، واحد، slug و مدت را می‌فرستد و مبلغ را سرور با تعرفه‌ی واحدمحور تعیین
 * می‌کند (`UnitPricingTest`). مسیرِ واقعی تا داشبوردِ مدیر در E2E است.
 */

const settings = vi.hoisted(() => ({ value: {} as AccountSettingsResponse }))
const calls = vi.hoisted(() => [] as string[])
const alertInfo = vi.hoisted(() => vi.fn())

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn((path: string) => {
    calls.push(path)
    if (!path.startsWith('/subscription/quotes')) return Promise.resolve(settings.value)
    const units = Number(new URLSearchParams(path.split('?')[1]).get('units'))
    const commercial = path.includes('commercial')
    const plan = (slug: string, tier: string, name: string, unitPrice: number) => ({
      slug,
      tier,
      name,
      unitPrice,
      quotes: [1, 2, 3, 6, 9, 12].map((months, i) => {
        const listAmount = unitPrice * units * months
        const discountPercent = [0, 10, 20, 30, 40, 50][i]
        return {
          months,
          listAmount,
          discountPercent,
          amount: (listAmount * (100 - discountPercent)) / 100,
        }
      }),
    })
    return Promise.resolve({
      plans: commercial
        ? [
            plan('commercial-basic', 'basic', 'پایه', 100_000),
            plan('commercial-professional', 'professional', 'حرفه‌ای', 160_000),
            plan('commercial-advanced', 'advanced', 'پیشرفته', 200_000),
          ]
        : [
            plan('basic', 'basic', 'پایه', 50_000),
            plan('plus', 'professional', 'حرفه‌ای', 80_000),
            plan('business', 'advanced', 'پیشرفته', 100_000),
          ],
    })
  }),
}))
vi.mock('@/shared/lib/alert', () => ({ alertInfo, alertSuccess: vi.fn() }))

/* ⚠️ داده **همان لحظه‌ی** `submit()` گرفته می‌شود — همان چیزی که مرورگر می‌فرستد. */
let submitted: Record<string, FormDataEntryValue>[] = []

function renderPage(path = '/create-complex') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>
        <RegistrantPurchasePage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

async function toPlans(user: ReturnType<typeof userEvent.setup>, units = '25') {
  await user.click(await screen.findByRole('button', { name: /مسکونی/ }))
  await user.type(screen.getByLabelText('نام مجتمع'), 'مجتمع آفتاب')
  await user.type(screen.getByLabelText('تعداد واحدهای مجتمع'), units)
  await user.click(screen.getByRole('button', { name: 'تأیید' }))
  await screen.findByRole('article', { name: 'پلنِ پایه' })
}

describe('خریدِ حسابِ اولیه: نوع، نام و واحد، پلن، مدت، پرداخت', () => {
  beforeEach(() => {
    // پیش‌نویسِ خرید (۱۵/۴) میانِ آزمون‌ها نماند
    sessionStorage.clear()
    submitted = []
    calls.length = 0
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(function (
      this: HTMLFormElement,
    ) {
      submitted.push(Object.fromEntries(new FormData(this).entries()))
    })
    settings.value = {
      account: 'initial',
      checkoutEnabled: true,
      checkoutAction: '/subscription/checkout',
    } as AccountSettingsResponse
    alertInfo.mockReset()
  })
  afterEach(() => vi.restoreAllMocks())

  it('اول دو کارتِ مسکونی و تجاری؛ قیمتِ هر پلن به ازای واحد و ماه، و کارت‌های همان نوع', async () => {
    const user = userEvent.setup()
    renderPage()
    expect(await screen.findByRole('button', { name: /مسکونی/ })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /تجاری/ })).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /تجاری/ }))
    await user.type(screen.getByLabelText('نام مجتمع'), 'پاساژ نور')
    await user.type(screen.getByLabelText('تعداد واحدهای مجتمع'), '۱۲')
    await user.click(screen.getByRole('button', { name: 'تأیید' }))

    const advanced = await screen.findByRole('article', { name: 'پلنِ پیشرفته' })
    expect(calls.at(-1)).toBe('/subscription/quotes?complex_type=commercial&units=12')
    expect(advanced).toHaveTextContent('۲۰۰,۰۰۰')
    expect(advanced).toHaveTextContent('فضاهای تبلیغاتی')
  })

  it('نام فقط حرفِ فارسی و رقم می‌گیرد و بی نام یا واحدِ معتبر جلو نمی‌رود', async () => {
    const user = userEvent.setup()
    renderPage()
    await user.click(await screen.findByRole('button', { name: /مسکونی/ }))
    await user.type(screen.getByLabelText('نام مجتمع'), 'Sun مجتمع ۱')
    expect(screen.getByLabelText('نام مجتمع')).toHaveValue(' مجتمع ۱')

    await user.clear(screen.getByLabelText('نام مجتمع'))
    await user.type(screen.getByLabelText('تعداد واحدهای مجتمع'), '0')
    await user.click(screen.getByRole('button', { name: 'تأیید' }))
    expect(await screen.findAllByRole('alert')).toHaveLength(2)
    expect(calls.some((path) => path.startsWith('/subscription/quotes'))).toBe(false)
  })

  it('نوع، نام، واحد، slug و مدت را به درگاه می‌فرستد — مبلغ نه', async () => {
    const user = userEvent.setup()
    renderPage()
    await toPlans(user)
    await user.click(screen.getByRole('button', { name: 'انتخابِ پلنِ حرفه‌ای' }))
    // ۲۵ واحد × ۶ ماه × ۸۰٬۰۰۰ = ۱۲٬۰۰۰٬۰۰۰ ← ۳۰٪ تخفیف ۸٬۴۰۰٬۰۰۰
    await user.click(
      await screen.findByRole('button', { name: /^اشتراکِ ۶ ماهه: ۸,۴۰۰,۰۰۰ تومان/ }),
    )
    await user.click(screen.getByRole('button', { name: 'پرداخت' }))

    expect(submitted).toEqual([
      {
        _token: '',
        complex_type: 'residential',
        complex_name: 'مجتمع آفتاب',
        units: '25',
        plan: 'plus',
        months: '6',
      },
    ])
  })

  it('درگاهِ خاموش گفته می‌شود و فرمی نمی‌رود', async () => {
    settings.value = { ...settings.value, checkoutEnabled: false }
    const user = userEvent.setup()
    renderPage()
    await toPlans(user)
    await user.click(screen.getByRole('button', { name: 'انتخابِ پلنِ پایه' }))
    await user.click(await screen.findByRole('button', { name: /^اشتراکِ ۱ ماهه/ }))

    expect(screen.getByRole('note')).toHaveTextContent('پرداختِ آنلاین فعلاً در دسترس نیست')
    expect(screen.getByRole('button', { name: 'پرداخت' })).toBeDisabled()
    expect(submitted).toHaveLength(0)
  })

  it('بازگشتِ ناموفق از درگاه پیامِ روشن می‌دهد', async () => {
    renderPage('/create-complex?checkout=failed')
    await waitFor(() =>
      expect(alertInfo).toHaveBeenCalledWith(
        'پرداخت انجام نشد.',
        'مجتمعی ساخته نشد. می‌توانید دوباره تلاش کنید.',
      ),
    )
  })

  it('رفتن به بخشِ دیگر و برگشتن پیش‌نویس را نگه می‌دارد؛ پیش‌نویسِ نامعتبر کنار می‌رود', async () => {
    const user = userEvent.setup()
    renderPage()
    await toPlans(user, '40')
    await user.click(screen.getByRole('button', { name: 'انتخابِ پلنِ پیشرفته' }))
    await user.click(await screen.findByRole('button', { name: /^اشتراکِ ۱۲ ماهه/ }))
    cleanup()

    // همان جا برمی‌گردد: ۴۰ واحد × ۱۲ ماه × ۱۰۰٬۰۰۰ = ۴۸٬۰۰۰٬۰۰۰ ← ۲۴٬۰۰۰٬۰۰۰
    renderPage()
    expect(await screen.findByText('۲۴,۰۰۰,۰۰۰ تومان')).toBeInTheDocument()
    expect(screen.getByText('مرحله‌ی ۵ از ۵')).toBeInTheDocument()
    cleanup()

    // پلنی که دیگر عرضه نمی‌شود به انتخابِ پلن برمی‌گردد؛ نام و واحد می‌مانند
    sessionStorage.setItem(
      'sakena.purchase-draft',
      JSON.stringify({
        step: 'pay',
        type: 'residential',
        name: 'مجتمع آفتاب',
        units: 40,
        slug: 'gone',
        months: 12,
      }),
    )
    renderPage()
    expect(await screen.findByRole('article', { name: 'پلنِ پایه' })).toBeInTheDocument()
    expect(screen.getByText('مرحله‌ی ۳ از ۵')).toBeInTheDocument()
    cleanup()

    // واحدِ نامعتبر جلوتر از «نام و تعدادِ واحد» نمی‌رود؛ نوعِ ناشناخته کلِ پیش‌نویس را کنار می‌گذارد
    sessionStorage.setItem(
      'sakena.purchase-draft',
      JSON.stringify({
        step: 'pay',
        type: 'residential',
        name: 'مجتمع آفتاب',
        units: 0,
        slug: 'basic',
        months: 1,
      }),
    )
    renderPage()
    expect(await screen.findByLabelText('نام مجتمع')).toHaveValue('مجتمع آفتاب')
    cleanup()
    sessionStorage.setItem('sakena.purchase-draft', JSON.stringify({ step: 'pay', type: 'villa' }))
    renderPage()
    expect(await screen.findByText('مرحله‌ی ۱ از ۵')).toBeInTheDocument()
  })

  it('پیوندِ کارتِ پلن از داشبورد نوع را از پیش می‌گذارد و از «نام و تعدادِ واحد» شروع می‌کند', async () => {
    renderPage('/create-complex?type=commercial&plan=commercial-basic')
    expect(await screen.findByText('مرحله‌ی ۲ از ۵')).toBeInTheDocument()
    expect(screen.getByLabelText('تعداد واحدهای مجتمع')).toBeInTheDocument()
  })
})
