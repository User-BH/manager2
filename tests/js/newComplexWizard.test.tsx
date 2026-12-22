import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { NewComplexWizard, infoSchema } from '@/features/registrant/NewComplexWizard'
import { PLAN_FEATURES } from '@/features/registrant/planCopy'

/**
 * جادوی خریدِ مجتمعِ تازه (۱۶/۲؛ سندِ «اولیه»). قیمت از سرور می‌آید (`UnitPricingTest`)؛ این‌جا ترتیبِ پنج مرحله، دکمه‌ی
 * بازگشت، اعتبارسنجیِ نام و تعدادِ واحد با ارقامِ فارسی، و فیلدهایی که به درگاه فرستاده می‌شوند — بی هیچ مبلغی.
 */
const calls = vi.hoisted(() => [] as string[])

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn((path: string) => {
    calls.push(path)
    const quotes = (unitPrice: number) =>
      [1, 2, 3, 6, 9, 12].map((months, i) => {
        const listAmount = unitPrice * 100 * months
        const discountPercent = [0, 10, 20, 30, 40, 50][i]
        return {
          months,
          listAmount,
          discountPercent,
          amount: (listAmount * (100 - discountPercent)) / 100,
        }
      })
    return Promise.resolve({
      plans: [
        { slug: 'basic', tier: 'basic', name: 'پایه', unitPrice: 50_000, quotes: quotes(50_000) },
        {
          slug: 'plus',
          tier: 'professional',
          name: 'حرفه‌ای',
          unitPrice: 80_000,
          quotes: quotes(80_000),
        },
        {
          slug: 'business',
          tier: 'advanced',
          name: 'پیشرفته',
          unitPrice: 100_000,
          quotes: quotes(100_000),
        },
      ],
    })
  }),
}))

function renderWizard() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <NewComplexWizard checkoutAction="/subscription/checkout" checkoutEnabled isMember={false} />
    </QueryClientProvider>,
  )
}

describe('جادوی خریدِ مجتمعِ تازه', () => {
  // پیش‌نویسِ خرید (۱۵/۴) میانِ آزمون‌ها نماند
  beforeEach(() => sessionStorage.clear())

  it('نوع ← نام و واحد ← پلن ← مدت ← پرداخت، با فیلدهای درگاه بی مبلغ', async () => {
    const { container } = renderWizard()

    expect(screen.queryByRole('button', { name: /بازگشت/ })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /مسکونی/ }))

    fireEvent.change(screen.getByLabelText('نام مجتمع'), { target: { value: 'مجتمع آفتاب' } })
    fireEvent.change(screen.getByLabelText('تعداد واحدهای مجتمع'), { target: { value: '۱۰۰' } })
    fireEvent.click(screen.getByRole('button', { name: 'تأیید' }))

    await screen.findByRole('article', { name: 'پلنِ پایه' })
    expect(calls.at(-1)).toBe('/subscription/quotes?complex_type=residential&units=100')
    expect(screen.getAllByRole('article')).toHaveLength(3)
    fireEvent.click(screen.getByRole('button', { name: 'انتخابِ پلنِ پایه' }))

    // مثالِ سند: ۱۰۰ واحدِ پایه، ۱۲ ماه = ۳۰٬۰۰۰٬۰۰۰ تومان
    const year = await screen.findByRole('button', { name: /۱۲ ماهه: ۳۰,۰۰۰,۰۰۰ تومان/ })
    expect(screen.getByRole('button', { name: /۹ ماهه: ۲۷,۰۰۰,۰۰۰ تومان/ })).toBeInTheDocument()
    fireEvent.click(year)

    expect(screen.getByText(/۳۰,۰۰۰,۰۰۰ تومان/)).toBeInTheDocument()
    const fields = Object.fromEntries(
      [
        ...container.querySelectorAll<HTMLInputElement>(
          'form[action="/subscription/checkout"] input',
        ),
      ].map((i) => [i.name, i.value]),
    )
    expect(fields).toEqual({
      _token: '',
      complex_type: 'residential',
      complex_name: 'مجتمع آفتاب',
      units: '100',
      plan: 'basic',
      months: '12',
    })
    expect(fields).not.toHaveProperty('amount')
  })

  it('بازگشت هر بار یک مرحله عقب می‌رود و مقادیرِ فرم می‌ماند', async () => {
    renderWizard()
    fireEvent.click(screen.getByRole('button', { name: /تجاری/ }))
    fireEvent.change(screen.getByLabelText('نام مجتمع'), { target: { value: 'پاساژ نور' } })
    fireEvent.change(screen.getByLabelText('تعداد واحدهای مجتمع'), { target: { value: '40' } })
    fireEvent.click(screen.getByRole('button', { name: 'تأیید' }))
    await screen.findByRole('article', { name: 'پلنِ حرفه‌ای' })

    fireEvent.click(screen.getByRole('button', { name: /بازگشت/ }))
    expect(screen.getByLabelText('نام مجتمع')).toHaveValue('پاساژ نور')
    fireEvent.click(screen.getByRole('button', { name: /بازگشت/ }))
    expect(screen.getByRole('button', { name: /تجاری/ })).toHaveAttribute('aria-pressed', 'true')
  })

  it('نام و تعدادِ نادرست پیش از سرور رد می‌شوند', async () => {
    renderWizard()
    fireEvent.click(screen.getByRole('button', { name: /مسکونی/ }))
    fireEvent.change(screen.getByLabelText('نام مجتمع'), { target: { value: 'آ' } })
    fireEvent.change(screen.getByLabelText('تعداد واحدهای مجتمع'), { target: { value: '۰' } })
    fireEvent.click(screen.getByRole('button', { name: 'تأیید' }))

    await waitFor(() => expect(screen.getAllByRole('alert')).toHaveLength(2))
    expect(screen.queryByRole('article')).toBeNull()

    expect(infoSchema.safeParse({ name: 'مجتمع', units: '۲۰۰۱' }).success).toBe(false)
    expect(infoSchema.safeParse({ name: 'مجتمع', units: '12.5' }).success).toBe(false)
    expect(infoSchema.parse({ name: '  مجتمع  ', units: '۲۰۰۰' })).toEqual({
      name: 'مجتمع',
      units: 2000,
    })
  })

  it('متنِ کارت‌ها با ماتریسِ سند هم‌خوان است: افزوده‌های تجاری فقط در تجاری', () => {
    const all = (type: 'residential' | 'commercial') =>
      Object.values(PLAN_FEATURES[type]).flat().join(' ')
    for (const commercialOnly of [
      'اجاره‌بها',
      'هزینه‌های ماهانه',
      'درآمدهای ماهانه',
      'قرارداد',
      'فضاهای تبلیغاتی',
    ]) {
      expect(all('commercial')).toContain(commercialOnly)
      expect(all('residential')).not.toContain(commercialOnly)
    }
    expect(PLAN_FEATURES.residential.advanced.join(' ')).toContain('دستیار')
    expect(PLAN_FEATURES.residential.basic.join(' ')).not.toContain('درگاه')
  })
})
