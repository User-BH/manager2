import { useEffect, useRef, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, Building2, Check, Loader2, Store } from 'lucide-react'
import { z } from 'zod'
import { api } from '@/shared/lib/api'
import { ApiError } from '@/shared/lib/apiError'
import { formatMoney, formatNumber, toEnglishDigits } from '@/shared/lib/format'
import { filterPersianAlphanumeric } from '@/shared/lib/inputFilters'
import { ErrorState } from '@/shared/ui/PageState'
import { PLAN_FEATURES, PLAN_TAGLINE, type ComplexTypeKey, type PlanTierKey } from './planCopy'

/**
 * جادوی خریدِ مجتمعِ تازه (مرحلهٔ ۱۶ · فاز ۲؛ سندِ «اولیه»): نوع ← نام و تعدادِ واحد ← پلن ← مدت ← پرداخت.
 *
 * هر مرحله جای قبلی را می‌گیرد و دکمه‌ی «بازگشت» در بالا-چپ به مرحله‌ی پیش می‌برد تا کاربر ویرایش کند. مبلغ‌ها فقط
 * نمایش‌اند و از سرور (`/subscription/quotes`) می‌آیند؛ هنگامِ پرداخت سرور با همان قاعده از نو حساب می‌کند
 * (`UnitPricing`) و هیچ عددی از این فرم را نمی‌پذیرد جز نوع، نام، واحد، پلن و مدت.
 */

export const MAX_UNITS = 2000

export const infoSchema = z.object({
  name: z
    .string()
    .trim()
    .min(3, 'نام مجتمع دست‌کم ۳ حرف است.')
    .max(150, 'نام مجتمع حداکثر ۱۵۰ حرف است.'),
  units: z
    .string()
    .transform((value) => toEnglishDigits(value).trim())
    .refine((value) => /^\d+$/.test(value), 'تعداد واحد را با عدد بنویسید.')
    .transform(Number)
    .refine(
      (value) => value >= 1 && value <= MAX_UNITS,
      `تعداد واحد بین ۱ و ${formatNumber(MAX_UNITS)} است.`,
    ),
})

type InfoInput = z.input<typeof infoSchema>
type InfoValues = z.output<typeof infoSchema>

interface Quote {
  months: number
  listAmount: number
  discountPercent: number
  amount: number
}

interface PlanQuotes {
  slug: string
  tier: PlanTierKey
  name: string
  unitPrice: number
  quotes: Quote[]
}

interface QuotesResponse {
  plans: PlanQuotes[]
}

type Step = 'type' | 'info' | 'plan' | 'duration' | 'pay'
const STEPS: Step[] = ['type', 'info', 'plan', 'duration', 'pay']

interface Props {
  checkoutAction: string
  checkoutEnabled: boolean
  /** عضوِ مجتمعِ دیگر هم می‌خرد (۱۰/۵)؛ سرور هدف را از همین می‌فهمد */
  isMember: boolean
  /** پیوندِ کارتِ پلن از داشبورد (۱۴/۱۰) نوع را از پیش می‌گوید؛ جادو از «نام و تعدادِ واحد» شروع می‌شود */
  initialType?: ComplexTypeKey | null
}

const TYPES: { key: ComplexTypeKey; title: string; text: string; icon: typeof Building2 }[] = [
  {
    key: 'residential',
    title: 'مسکونی',
    text: 'آپارتمان، برج یا مجتمعِ مسکونی با مالکان و مستأجرانِ ساکن.',
    icon: Building2,
  },
  {
    key: 'commercial',
    title: 'تجاری',
    text: 'پاساژ، مجتمعِ اداری یا تجاری با واحدهای کسب‌وکار و اجاره‌بها.',
    icon: Store,
  },
]

/**
 * پیش‌نویس (۱۵/۴؛ سندِ داشبوردِ اولیه ۲.۳): رفتن به بخشِ دیگرِ سایدبار و برگشتن انتخاب‌ها را پاک نمی‌کند. فقط انتخاب‌ها،
 * نام و تعدادِ واحد — نه مبلغ؛ پلن و مدت هنگامِ بازگشت با کارت‌های تازه‌ی سرور دوباره سنجیده می‌شوند. `sessionStorage`
 * می‌تواند خطا بدهد (حالتِ خصوصی)؛ آن‌وقت جادو بی پیش‌نویس کار می‌کند.
 */
const DRAFT_KEY = 'sakena.purchase-draft'

interface Draft {
  step: Step
  type: ComplexTypeKey | null
  name: string
  units: number | null
  slug: string | null
  months: number | null
}

function readDraft(): Draft | null {
  try {
    const raw = JSON.parse(sessionStorage.getItem(DRAFT_KEY) ?? 'null') as Partial<Draft> | null
    if (!raw || (raw.type !== 'residential' && raw.type !== 'commercial')) return null
    const info = infoSchema.safeParse({ name: raw.name ?? '', units: String(raw.units ?? '') })
    const step = STEPS.includes(raw.step as Step) ? (raw.step as Step) : 'info'
    return {
      // بی نام و واحدِ معتبر، جلوتر از «نام و تعدادِ واحد» نمی‌رود
      step: info.success ? step : 'info',
      type: raw.type,
      name: typeof raw.name === 'string' ? raw.name : '',
      units: info.success ? info.data.units : null,
      slug: typeof raw.slug === 'string' ? raw.slug : null,
      months: typeof raw.months === 'number' ? raw.months : null,
    }
  } catch {
    return null
  }
}

function writeDraft(draft: Draft | null) {
  try {
    if (draft) sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft))
    else sessionStorage.removeItem(DRAFT_KEY)
  } catch {
    // بی پیش‌نویس هم کار می‌کند
  }
}

function monthsLabel(months: number): string {
  return `${formatNumber(months)} ماهه`
}

export function NewComplexWizard({
  checkoutAction,
  checkoutEnabled,
  isMember,
  initialType = null,
}: Props) {
  // پیوندِ کارت (نوعِ از پیش) بر پیش‌نویس مقدم است
  const [draft] = useState(() => (initialType ? null : readDraft()))
  const [step, setStep] = useState<Step>(initialType ? 'info' : (draft?.step ?? 'type'))
  const [type, setType] = useState<ComplexTypeKey | null>(initialType ?? draft?.type ?? null)
  const [info, setInfo] = useState<InfoValues | null>(
    draft?.units ? { name: draft.name.trim(), units: draft.units } : null,
  )
  const [plan, setPlan] = useState<PlanQuotes | null>(null)
  const [quote, setQuote] = useState<Quote | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const gatewayForm = useRef<HTMLFormElement>(null)

  const form = useForm<InfoInput, unknown, InfoValues>({
    resolver: zodResolver(infoSchema),
    defaultValues: { name: draft?.name ?? '', units: draft?.units ? String(draft.units) : '' },
  })

  const [restored, setRestored] = useState(!draft?.slug)
  /* پیش از بازیابیِ پلن هم مرحله‌ی «پرداخت» کارت‌ها را لازم دارد */
  const needsQuotes = step === 'plan' || step === 'duration' || (step === 'pay' && !restored)

  const quotes = useQuery({
    queryKey: ['subscription', 'quotes', type, info?.units],
    queryFn: ({ signal }) =>
      api<QuotesResponse>(`/subscription/quotes?complex_type=${type}&units=${info?.units}`, {
        signal,
      }),
    enabled: type !== null && info !== null && needsQuotes,
    staleTime: 60_000,
  })

  /* پلن و مدتِ پیش‌نویس فقط اگر هنوز در کارت‌های سرور هستند؛ وگرنه همان مرحله‌ی انتخاب */
  useEffect(() => {
    if (restored || !quotes.data) return
    const card = quotes.data.plans.find((option) => option.slug === draft?.slug)
    const months = card?.quotes.find((option) => option.months === draft?.months)
    // eslint-disable-next-line react-hooks/set-state-in-effect -- یک‌بار، بازیابیِ پیش‌نویس از پاسخِ سرور
    setPlan(card ?? null)
    setQuote(months ?? null)
    if (!card) setStep('plan')
    else if (!months && step === 'pay') setStep('duration')
    setRestored(true)
  }, [restored, quotes.data, draft, step])

  useEffect(() => {
    if (!restored) return
    writeDraft({
      step,
      type,
      name: info?.name ?? form.getValues('name'),
      units: info?.units ?? null,
      slug: plan?.slug ?? null,
      months: quote?.months ?? null,
    })
  }, [restored, step, type, info, plan, quote, form])

  /* خطای اعتبارسنجیِ سرور (مثلاً سقفِ واحد) به همان فیلد برمی‌گردد */
  useEffect(() => {
    const error = quotes.error
    if (!(error instanceof ApiError) || error.status !== 422) return
    const message = error.errors.units?.[0] ?? error.errors.complex_type?.[0] ?? error.message
    form.setError('units', { message })
    // eslint-disable-next-line react-hooks/set-state-in-effect -- بازگشت به فیلدِ خطادار پس از پاسخِ سرور
    setStep('info')
  }, [quotes.error, form])

  const back = () => setStep(STEPS[Math.max(0, STEPS.indexOf(step) - 1)])

  const title: Record<Step, string> = {
    type: 'نوعِ مجتمع را انتخاب کنید',
    info: 'نام و تعدادِ واحدهای مجتمع',
    plan: 'پلنِ مناسبِ مجتمعتان را انتخاب کنید',
    duration: 'مدتِ اشتراک',
    pay: 'تأیید و پرداخت',
  }

  const description: Record<Step, string> = {
    type: 'بسته به نوعِ مجتمعی که دارید، یکی از دو کارت را انتخاب کنید. امکانات و قیمتِ پلن‌ها برای هر نوع جداست.',
    info: 'تعدادِ واحدها را دقیق وارد کنید: قیمتِ اشتراک بر اساسِ همین عدد است و ظرفیتِ مجتمع هم از آن می‌آید — به ازای هر واحد دو نفر (یک مالک و یک مستأجر) می‌توانند عضو شوند، به‌جز مدیرانِ اصلی، و هر شماره‌ی واحد حداکثر دو بار ثبت می‌شود. تعداد را بعداً از تنظیماتِ اشتراک هم می‌توانید تغییر دهید.',
    plan: info
      ? `قیمتِ هر پلن به ازای هر واحد برای یک ماه است؛ برای ${formatNumber(info.units)} واحدِ «${info.name}» در مرحله‌ی بعد مبلغِ هر مدت را می‌بینید.`
      : '',
    duration:
      'هر چه مدتِ اشتراک بلندتر باشد، تخفیفِ بیشتری می‌گیرید. مبلغِ هر کارت برای همه‌ی واحدها و همه‌ی ماه‌های آن مدت است.',
    pay: 'پس از پرداختِ موفق، مجتمع بلافاصله ساخته می‌شود و داشبوردِ مدیر برایتان باز می‌شود. اگر پرداخت ناتمام بماند، چیزی ساخته نمی‌شود و مبلغی کسر نمی‌شود.',
  }

  return (
    <section aria-labelledby="wizard-title" className="flex flex-col gap-5">
      <header className="flex items-start justify-between gap-3">
        <div>
          <p className="text-[12px] font-semibold" style={{ color: 'var(--text-tertiary)' }}>
            مرحله‌ی {formatNumber(STEPS.indexOf(step) + 1)} از {formatNumber(STEPS.length)}
          </p>
          <h2
            id="wizard-title"
            className="mt-1 text-lg font-extrabold"
            style={{ color: 'var(--text-primary)' }}
          >
            {title[step]}
          </h2>
          <p
            className="mt-1.5 max-w-3xl text-sm leading-7"
            style={{ color: 'var(--text-secondary)' }}
          >
            {description[step]}
          </p>
        </div>
        {step !== 'type' && (
          <button
            type="button"
            onClick={back}
            className="flex shrink-0 items-center gap-1.5 rounded-xl border px-3.5 py-2 text-[13px] font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
          >
            بازگشت
            <ArrowLeft size={15} />
          </button>
        )}
      </header>

      {step === 'type' && (
        <div className="grid gap-4 sm:grid-cols-2">
          {TYPES.map(({ key, title: label, text, icon: Icon }) => (
            <button
              key={key}
              type="button"
              aria-pressed={type === key}
              onClick={() => {
                if (type !== key) setPlan(null)
                setType(key)
                setStep('info')
              }}
              className="flex flex-col items-start gap-2 rounded-2xl border p-6 text-start transition-colors hover:border-(--color-brand-500)"
              style={{
                borderColor: 'var(--border-default)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <Icon size={26} style={{ color: 'var(--color-brand-600)' }} />
              <span className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
                {label}
              </span>
              <span className="text-[13px] leading-6" style={{ color: 'var(--text-secondary)' }}>
                {text}
              </span>
            </button>
          ))}
        </div>
      )}

      {step === 'info' && (
        <form
          noValidate
          onSubmit={form.handleSubmit((values) => {
            if (info?.units !== values.units) setQuote(null)
            setInfo(values)
            setStep('plan')
          })}
          className="flex max-w-xl flex-col gap-4"
        >
          <label
            className="flex flex-col gap-1.5 text-[13px] font-semibold"
            style={{ color: 'var(--text-primary)' }}
          >
            نام مجتمع
            <input
              {...form.register('name', {
                // فقط حرفِ فارسی، رقم و فاصله (همان قاعده‌ی پیشینِ نامِ مجتمع)
                onChange: (event: React.ChangeEvent<HTMLInputElement>) => {
                  event.target.value = filterPersianAlphanumeric(event.target.value).value
                },
              })}
              autoComplete="off"
              placeholder="مثلاً مجتمع آفتاب"
              aria-invalid={form.formState.errors.name ? true : undefined}
              className="field rounded-xl px-3.5 py-2.5 text-sm font-normal"
            />
            {form.formState.errors.name && (
              <span
                role="alert"
                className="text-[12px] font-normal"
                style={{ color: 'var(--color-danger-600)' }}
              >
                {form.formState.errors.name.message}
              </span>
            )}
          </label>
          <label
            className="flex flex-col gap-1.5 text-[13px] font-semibold"
            style={{ color: 'var(--text-primary)' }}
          >
            تعداد واحدهای مجتمع
            <input
              {...form.register('units')}
              inputMode="numeric"
              autoComplete="off"
              aria-invalid={form.formState.errors.units ? true : undefined}
              className="field rounded-xl px-3.5 py-2.5 text-sm font-normal tabular-nums"
            />
            {form.formState.errors.units && (
              <span
                role="alert"
                className="text-[12px] font-normal"
                style={{ color: 'var(--color-danger-600)' }}
              >
                {form.formState.errors.units.message}
              </span>
            )}
          </label>
          <button
            type="submit"
            className="self-start rounded-xl px-5 py-2.5 text-sm font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            تأیید
          </button>
        </form>
      )}

      {(step === 'plan' || step === 'duration') && quotes.isLoading && (
        <p className="flex items-center gap-2 text-sm" style={{ color: 'var(--text-secondary)' }}>
          <Loader2 size={16} className="animate-spin" /> در حالِ محاسبه‌ی قیمت‌ها…
        </p>
      )}
      {(step === 'plan' || step === 'duration') && quotes.error && (
        <ErrorState error={quotes.error} onRetry={() => void quotes.refetch()} />
      )}

      {step === 'plan' && type && quotes.data && (
        <div className="grid gap-4 lg:grid-cols-3">
          {quotes.data.plans.map((option) => (
            <article
              key={option.slug}
              aria-label={`پلنِ ${option.name}`}
              className="flex flex-col gap-3 rounded-2xl border p-5"
              style={{
                borderColor:
                  plan?.slug === option.slug ? 'var(--color-brand-500)' : 'var(--border-default)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <div>
                <h3 className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
                  {option.name}
                </h3>
                <p
                  className="mt-1 text-[12.5px] leading-6"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  {PLAN_TAGLINE[option.tier]}
                </p>
              </div>
              <p className="text-[13px]" style={{ color: 'var(--text-secondary)' }}>
                <span
                  className="text-xl font-extrabold tabular-nums"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {formatMoney(option.unitPrice)}
                </span>{' '}
                تومان، به ازای هر واحد برای هر ماه
              </p>
              <ul
                className="flex flex-1 flex-col gap-1.5 text-[13px] leading-6"
                style={{ color: 'var(--text-primary)' }}
              >
                {PLAN_FEATURES[type][option.tier].map((feature) => (
                  <li key={feature} className="flex items-start gap-2">
                    <Check
                      size={15}
                      className="mt-1 shrink-0"
                      style={{ color: 'var(--color-brand-600)' }}
                    />
                    {feature}
                  </li>
                ))}
              </ul>
              <button
                type="button"
                onClick={() => {
                  if (plan?.slug !== option.slug) setQuote(null)
                  setPlan(option)
                  setStep('duration')
                }}
                className="rounded-xl px-4 py-2.5 text-sm font-bold text-white"
                style={{ backgroundColor: 'var(--color-brand-500)' }}
              >
                انتخابِ پلنِ {option.name}
              </button>
            </article>
          ))}
        </div>
      )}

      {step === 'duration' && plan && quotes.data && (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {(quotes.data.plans.find((p) => p.slug === plan.slug) ?? plan).quotes.map((option) => (
            <button
              key={option.months}
              type="button"
              aria-pressed={quote?.months === option.months}
              aria-label={`اشتراکِ ${monthsLabel(option.months)}: ${formatMoney(option.amount)} تومان`}
              onClick={() => {
                setQuote(option)
                setStep('pay')
              }}
              className="flex flex-col items-start gap-1.5 rounded-2xl border p-5 text-start hover:border-(--color-brand-500)"
              style={{
                borderColor: 'var(--border-default)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <span className="flex w-full items-center justify-between gap-2">
                <span className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
                  {monthsLabel(option.months)}
                </span>
                {option.discountPercent > 0 ? (
                  <span
                    className="rounded-full px-2.5 py-0.5 text-[11.5px] font-bold"
                    style={{
                      backgroundColor:
                        'color-mix(in srgb, var(--color-brand-500) 14%, transparent)',
                      color: 'var(--color-brand-700)',
                    }}
                  >
                    {formatNumber(option.discountPercent)}٪ تخفیف
                  </span>
                ) : (
                  <span className="text-[11.5px]" style={{ color: 'var(--text-tertiary)' }}>
                    بدونِ تخفیف
                  </span>
                )}
              </span>
              {option.discountPercent > 0 && (
                <span
                  className="text-[12.5px] tabular-nums line-through"
                  style={{ color: 'var(--text-tertiary)' }}
                >
                  {formatMoney(option.listAmount)} تومان
                </span>
              )}
              <span
                className="text-lg font-extrabold tabular-nums"
                style={{ color: 'var(--text-primary)' }}
              >
                {formatMoney(option.amount)} تومان
              </span>
            </button>
          ))}
        </div>
      )}

      {step === 'pay' && type && info && plan && quote && (
        <div
          className="flex max-w-xl flex-col gap-4 rounded-2xl border p-5"
          style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
        >
          <dl
            className="grid grid-cols-2 gap-y-2 text-[13px]"
            style={{ color: 'var(--text-secondary)' }}
          >
            <dt>مجتمع</dt>
            <dd style={{ color: 'var(--text-primary)' }}>
              {info.name} ({type === 'residential' ? 'مسکونی' : 'تجاری'})
            </dd>
            <dt>تعدادِ واحد</dt>
            <dd style={{ color: 'var(--text-primary)' }}>{formatNumber(info.units)}</dd>
            <dt>پلن</dt>
            <dd style={{ color: 'var(--text-primary)' }}>{plan.name}</dd>
            <dt>مدت</dt>
            <dd style={{ color: 'var(--text-primary)' }}>{monthsLabel(quote.months)}</dd>
          </dl>
          <div
            className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
            style={{ borderColor: 'var(--border-subtle)' }}
          >
            <p className="text-[13px]" style={{ color: 'var(--text-secondary)' }}>
              مبلغِ پرداختی:{' '}
              <strong className="text-lg tabular-nums" style={{ color: 'var(--text-primary)' }}>
                {formatMoney(quote.amount)} تومان
              </strong>
            </p>
            <button
              type="button"
              disabled={!checkoutEnabled || submitting}
              onClick={() => {
                setSubmitting(true)
                gatewayForm.current?.submit()
              }}
              className="flex items-center gap-2 rounded-xl px-6 py-2.5 text-sm font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {submitting && <Loader2 size={15} className="animate-spin" />}
              پرداخت
            </button>
          </div>
          {!checkoutEnabled && (
            <p role="note" className="text-[12.5px]" style={{ color: 'var(--color-danger-600)' }}>
              پرداختِ آنلاین فعلاً در دسترس نیست. کمی بعد دوباره تلاش کنید.
            </p>
          )}
          <form ref={gatewayForm} method="POST" action={checkoutAction} className="hidden">
            <input type="hidden" name="_token" value={csrfToken()} />
            {isMember && <input type="hidden" name="purpose" value="new_complex" />}
            <input type="hidden" name="complex_type" value={type} />
            <input type="hidden" name="complex_name" value={info.name} />
            <input type="hidden" name="units" value={info.units} />
            <input type="hidden" name="plan" value={plan.slug} />
            <input type="hidden" name="months" value={quote.months} />
          </form>
        </div>
      )}
    </section>
  )
}

function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
}
