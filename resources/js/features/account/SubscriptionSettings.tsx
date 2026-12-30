import { Fragment, useRef, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import {
  ArrowLeft,
  CalendarClock,
  Crown,
  Hourglass,
  Layers,
  Loader2,
  RefreshCw,
  Sparkles,
} from 'lucide-react'
import { z } from 'zod'
import { api } from '@/shared/lib/api'
import { ApiError } from '@/shared/lib/apiError'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber, toEnglishDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuthStore } from '@/shared/stores/authStore'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import {
  DurationGrid,
  PlanCardGrid,
  csrfToken,
  monthsLabel,
  type PlanQuotes,
  type Quote,
} from '@/shared/ui/plans/PlanCards'
import { planPrice, type ComplexTypeKey } from '@/shared/ui/plans/planCopy'

/**
 * «تنظیماتِ اشتراک» ِ مدیر (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، بندِ ۲): چهار بخش.
 *
 *   الف) پلنِ فعلی و مدتِ باقی‌مانده؛
 *   ب) تمدیدِ پلنِ فعلی ← کارت‌های مدت (همان کارت‌های داشبوردِ اولیه) ← پرداخت؛ مدت به پایانِ فعلی افزوده می‌شود؛
 *   پ) ویرایشِ تعدادِ واحدها ← عدد ← واحدهای افزوده × مبلغِ هر واحد هنگامِ خرید ← پرداخت (کاهش: بی پرداخت)؛
 *   ت) خریدِ پلنِ جدید ← دو کارتِ دیگر (پلنِ فعلی نه) ← مدت ← پرداخت؛ پلنِ فعلی و مانده‌اش جایگزین می‌شوند.
 *
 * با هر دکمه محتوای وسطِ صفحه عوض می‌شود و «بازگشت» به بخش‌ها برمی‌گرداند. هیچ مبلغی این‌جا حساب نمی‌شود: همه از
 * `/subscription/manage` و `/subscription/units/quote`، و هنگامِ پرداخت سرور از نو حساب می‌کند.
 */

export type SettingsView = 'home' | 'renew' | 'units' | 'upgrade'

export interface ManageResponse {
  complexName: string
  complexType: ComplexTypeKey
  complexTypeLabel: string
  canManage: boolean
  checkoutEnabled: boolean
  checkoutAction: string
  pending: boolean
  current: {
    planSlug: string | null
    tier: string | null
    tierLabel: string
    active: boolean
    startsAt: string | null
    endsAt: string | null
    paidUntil: string | null
    daysLeft: number
    paidUnits: number | null
  } | null
  units: { current: number; registered: number; max: number }
  renewal: (PlanQuotes & { units: number }) | null
  upgrade: { units: number; plans: PlanQuotes[] }
}

export interface UnitsQuote {
  current: number
  target: number
  registered: number
  direction: 'increase' | 'decrease'
  amount: number
  listAmount: number
  discountPercent: number
  needsPayment: boolean
  coverageEnds: string | null
  /** روزِ مانده تا آخرِ آخرین تمدیدِ خریده‌شده */
  days: number
  planLabel: string | null
  complexTypeLabel: string
  /** شش مدت و درصدِ امروزشان؛ آن که به روزهای مانده می‌خورد `applied` است */
  tiers: { months: number; percent: number; applied: boolean }[]
  periods: {
    paidUnits: number
    addedUnits: number
    days: number
    unitPrice: number
    listAmount: number
    endsAt: string
  }[]
}

export function unitsSchema(max: number) {
  return z.object({
    units: z
      .string()
      .transform((value) => toEnglishDigits(value).trim())
      .refine((value) => /^\d+$/.test(value), 'تعداد واحد را با عدد بنویسید.')
      .transform(Number)
      .refine(
        (value) => value >= 1 && value <= max,
        `تعداد واحد بین ۱ و ${formatNumber(max)} است.`,
      ),
  })
}

interface Props {
  initialView?: SettingsView
}

export function SubscriptionSettings({ initialView = 'home' }: Props) {
  const [view, setView] = useState<SettingsView>(initialView)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.subscription.manage(),
    queryFn: ({ signal }) => api<ManageResponse>('/subscription/manage', { signal }),
  })

  if (isLoading) return <CardListSkeleton items={3} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const home = () => {
    setView('home')
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
  // کاربری که نمی‌خرد (مدیرِ فرعی) فقط بخشِ «الف» را می‌بیند
  const active = data.canManage ? view : 'home'

  return (
    <section aria-label="تنظیمات اشتراک" className="flex flex-col gap-5" data-money-flow>
      {active === 'home' && (
        <>
          <CurrentPlan data={data} />
          {data.pending && (
            <p
              role="status"
              className="rounded-xl border px-4 py-3 text-body leading-7"
              style={{
                borderColor: 'var(--color-warning)',
                backgroundColor: 'color-mix(in srgb, var(--color-warning) 10%, transparent)',
                color: 'var(--text-primary)',
              }}
            >
              یک پرداخت اشتراک برای این مجتمع در جریان است. اگر از درگاه برگشته‌اید و نتیجه را
              ندیده‌اید، تا مشخص شدن وضعیت دوباره پرداخت نکنید.
            </p>
          )}
          {data.canManage ? (
            <div className="grid gap-4 lg:grid-cols-3">
              <ActionCard
                icon={RefreshCw}
                title="تمدید پلن فعلی"
                text={
                  data.renewal
                    ? `پلن ${data.renewal.name} را برای ${formatNumber(data.renewal.units)} واحد تمدید کنید. مدت جدید به پایان اشتراک فعلی اضافه می‌شود و از روزهای پرداخت‌شده چیزی کم نمی‌شود.`
                    : 'پلن فعلی این مجتمع دیگر عرضه نمی‌شود؛ از «خرید پلن جدید» یکی از پلن‌های امروز را انتخاب کنید.'
                }
                action="تمدید پلن فعلی"
                disabled={data.renewal === null}
                onClick={() => setView('renew')}
              />
              <ActionCard
                icon={Layers}
                title="ویرایش تعداد واحدها"
                text={`اشتراک امروز برای ${formatNumber(data.units.current)} واحد است. با افزایش، فقط مبلغ واحدهای جدید را می‌پردازید؛ کاهش هزینه‌ای ندارد.`}
                action="ویرایش تعداد واحدها"
                onClick={() => setView('units')}
              />
              <ActionCard
                icon={Sparkles}
                title="خرید پلن جدید"
                text="پلن دیگری با امکانات متفاوت بخرید. با خرید پلن جدید، پلن فعلی و مدت باقی‌مانده‌اش جایگزین می‌شوند؛ داده‌های مجتمع هرگز پاک نمی‌شوند."
                action="خرید پلن جدید"
                onClick={() => setView('upgrade')}
              />
            </div>
          ) : (
            <p
              role="note"
              className="text-body leading-7"
              style={{ color: 'var(--text-secondary)' }}
            >
              فقط مدیر اصلی مجتمع می‌تواند اشتراک را تمدید کند، تعداد واحد را تغییر دهد یا پلن بخرد.
            </p>
          )}
        </>
      )}

      {active === 'renew' && data.renewal && (
        <Panel
          title="تمدید پلن فعلی"
          text={`پلن ${data.renewal.name} برای ${formatNumber(data.renewal.units)} واحد. مدت دلخواه را انتخاب کنید: هر چه بلندتر، تخفیف بیشتر. ${data.current?.active ? `بعد از پرداخت، این مدت به پایان اشتراک فعلی (${data.current.paidUntil}) اضافه می‌شود.` : 'اشتراک قبلی تمام شده است؛ مدت جدید از لحظه‌ی پرداخت شروع می‌شود.'}`}
          onBack={home}
        >
          <DurationCheckout
            data={data}
            plan={data.renewal}
            units={data.renewal.units}
            summary="تمدید پلن فعلی"
          />
        </Panel>
      )}

      {active === 'units' && (
        <Panel
          title="ویرایش تعداد واحدها"
          text="تعداد جدید واحدهای مجتمع را بنویسید. اگر بیشتر از تعداد فعلی باشد، فقط هزینه‌ی واحدهای جدید را برای روزهای باقی‌مانده‌ی اشتراک می‌پردازید و همان تخفیف مدت خرید اشتراک را می‌گیرید. تاریخ پایان اشتراک عوض نمی‌شود. کاهش تعداد هزینه‌ای ندارد و مبلغی هم برگردانده نمی‌شود."
          onBack={home}
        >
          <UnitsEditor data={data} onDone={home} />
        </Panel>
      )}

      {active === 'upgrade' && (
        <Panel
          title="خرید پلن جدید"
          text="با خرید پلن جدید، پلن فعلی و مدت باقی‌مانده‌اش از بین می‌رود و پلن جدید از همان لحظه جایگزینش می‌شود. هیچ داده‌ای پاک نمی‌شود: امکاناتی که در پلن تازه نیستند فقط بسته می‌شوند و با پلن مناسب دوباره باز می‌شوند."
          onBack={home}
        >
          <UpgradeFlow data={data} />
        </Panel>
      )}
    </section>
  )
}

function CurrentPlan({ data }: { data: ManageResponse }) {
  const current = data.current
  const expired = current !== null && !current.active

  return (
    <article
      aria-label="پلن فعلی"
      className="relative overflow-hidden rounded-2xl p-6 text-white shadow-lg"
      style={{
        background:
          'linear-gradient(135deg, var(--color-brand-600), color-mix(in srgb, var(--color-brand-500) 70%, var(--color-brand-800)))',
      }}
    >
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <p className="flex items-center gap-1.5 text-small opacity-85">
            <Crown size={15} /> پلن فعلی {data.complexName} ({data.complexTypeLabel})
          </p>
          <h2 className="mt-1 text-2xl font-extrabold">
            {current ? `پلن ${current.tierLabel}` : 'پلنی فعال نیست'}
          </h2>
          {current && (
            <p className="mt-1 text-body opacity-85">
              برای {formatNumber(data.units.current)} واحد · {formatNumber(data.units.registered)}{' '}
              واحد ثبت‌شده
            </p>
          )}
        </div>
        {current && (
          <div className="flex flex-col items-end gap-1 text-end">
            {expired ? (
              <>
                <span className="flex items-center gap-1.5 text-lg font-extrabold">
                  <Hourglass size={17} /> منقضی شده
                </span>
                <span className="text-small opacity-85">پایان: {current.endsAt}</span>
              </>
            ) : (
              <>
                <span className="text-3xl font-extrabold tabular-nums">
                  {formatNumber(current.daysLeft)}
                </span>
                <span className="text-small opacity-85">روز باقی‌مانده</span>
                <span className="flex items-center gap-1.5 text-small opacity-85">
                  <CalendarClock size={14} /> تا {current.paidUntil}
                </span>
              </>
            )}
          </div>
        )}
      </div>
      {expired && (
        <p className="mt-4 rounded-xl bg-white/15 px-4 py-2.5 text-body leading-7">
          پلن شما تمام شده و امکانات داشبورد بسته است. اطلاعاتتان محفوظ است و با تمدید یا خرید پلن
          جدید دوباره در دسترستان قرار می‌گیرد.
        </p>
      )}
    </article>
  )
}

function ActionCard({
  icon: Icon,
  title,
  text,
  action,
  onClick,
  disabled = false,
}: {
  icon: typeof RefreshCw
  title: string
  text: string
  action: string
  onClick: () => void
  disabled?: boolean
}) {
  return (
    <article
      aria-label={title}
      className="flex flex-col gap-3 rounded-2xl border p-5"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <h3
        className="flex items-center gap-2 text-base font-extrabold"
        style={{ color: 'var(--text-primary)' }}
      >
        <span
          className="flex size-9 items-center justify-center rounded-xl"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 14%, transparent)',
            color: 'var(--color-brand-600)',
          }}
        >
          <Icon size={18} />
        </span>
        {title}
      </h3>
      <p className="flex-1 text-body leading-7" style={{ color: 'var(--text-secondary)' }}>
        {text}
      </p>
      <button
        type="button"
        disabled={disabled}
        onClick={onClick}
        className="self-start rounded-xl px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {action}
      </button>
    </article>
  )
}

function Panel({
  title,
  text,
  onBack,
  children,
}: {
  title: string
  text: string
  onBack: () => void
  children: React.ReactNode
}) {
  return (
    <div className="flex flex-col gap-5">
      <header className="flex items-start justify-between gap-3">
        <div>
          <h2 className="text-lg font-extrabold" style={{ color: 'var(--text-primary)' }}>
            {title}
          </h2>
          <p
            className="mt-1.5 max-w-3xl text-sm leading-7"
            style={{ color: 'var(--text-secondary)' }}
          >
            {text}
          </p>
        </div>
        <button
          type="button"
          onClick={onBack}
          className="flex shrink-0 items-center gap-1.5 rounded-xl border px-3.5 py-2 text-body font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
        >
          بازگشت
          <ArrowLeft size={15} />
        </button>
      </header>
      {children}
    </div>
  )
}

/** مدت ← خلاصه ← پرداخت؛ مشترکِ تمدید و پلنِ جدید. به درگاه فقط «چه» می‌رود: پلن و مدت */
function DurationCheckout({
  data,
  plan,
  units,
  summary,
  change = false,
  onChangePlan,
}: {
  data: ManageResponse
  plan: PlanQuotes
  units: number
  summary: string
  change?: boolean
  onChangePlan?: () => void
}) {
  const [quote, setQuote] = useState<Quote | null>(null)

  // با انتخابِ مدت، کارت‌ها می‌روند و فقط کارتِ پرداخت می‌ماند
  if (quote) {
    return (
      <div className="flex flex-col gap-4">
        <GatewayBox
          data={data}
          amount={quote.amount}
          rows={[
            ['خرید', summary],
            ['پلن', plan.name],
            ['تعداد واحد', formatNumber(units)],
            ['مدت', monthsLabel(quote.months)],
            ...(quote.discountPercent > 0
              ? ([['تخفیف', `${formatNumber(quote.discountPercent)}٪`]] as [string, string][])
              : []),
          ]}
          fields={{
            purpose: 'renewal',
            plan: plan.slug,
            months: String(quote.months),
            ...(change ? { confirm_change: '1' } : {}),
          }}
        />
        <TextButton onClick={() => setQuote(null)}>تغییر مدت</TextButton>
      </div>
    )
  }

  return (
    <div className="flex flex-col gap-4">
      {onChangePlan && <TextButton onClick={onChangePlan}>انتخاب پلن دیگر</TextButton>}
      <DurationGrid quotes={plan.quotes} selectedMonths={null} onPick={setQuote} />
    </div>
  )
}

function TextButton({ onClick, children }: { onClick: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="self-start text-body font-semibold underline underline-offset-4"
      style={{ color: 'var(--color-brand-700)' }}
    >
      {children}
    </button>
  )
}

function UpgradeFlow({ data }: { data: ManageResponse }) {
  const [plan, setPlan] = useState<PlanQuotes | null>(null)

  if (plan) {
    return (
      <DurationCheckout
        data={data}
        plan={plan}
        units={data.upgrade.units}
        summary="خرید پلن جدید (جایگزین پلن فعلی)"
        change={data.current?.active === true}
        onChangePlan={() => setPlan(null)}
      />
    )
  }

  return (
    <PlanCardGrid
      plans={data.upgrade.plans}
      type={data.complexType}
      selectedSlug={null}
      onPick={setPlan}
    />
  )
}

function UnitsEditor({ data, onDone }: { data: ManageResponse; onDone: () => void }) {
  const queryClient = useQueryClient()
  const refreshUser = useAuthStore((state) => state.refresh)
  const [quote, setQuote] = useState<UnitsQuote | null>(null)
  const [saving, setSaving] = useState(false)
  const form = useForm<
    z.input<ReturnType<typeof unitsSchema>>,
    unknown,
    z.output<ReturnType<typeof unitsSchema>>
  >({
    resolver: zodResolver(unitsSchema(data.units.max)),
    defaultValues: { units: String(data.units.current) },
  })

  const calculate = form.handleSubmit(async ({ units }) => {
    try {
      setQuote(await api<UnitsQuote>(`/subscription/units/quote?units=${units}`))
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) {
        form.setError('units', { message: err.message })
        return
      }
      alertError(err, 'محاسبه‌ی مبلغ ممکن نشد.')
    }
  })

  async function saveWithoutPayment(target: number) {
    setSaving(true)
    try {
      const result = await api<{ message: string }>('/subscription/units', {
        method: 'POST',
        body: { units: target },
      })
      toastSuccess(result.message)
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: queryKeys.subscription.all() }),
        refreshUser(),
      ])
      onDone()
    } catch (err) {
      alertError(err, 'ثبت تعداد جدید ممکن نشد.')
    } finally {
      setSaving(false)
    }
  }

  if (quote) {
    return (
      <div className="flex max-w-2xl flex-col gap-4">
        <UnitsExplanation quote={quote} />
        {quote.needsPayment ? (
          <GatewayBox
            data={data}
            amount={quote.amount}
            rows={[
              ['خرید', `${formatNumber(quote.target - quote.current)} واحد جدید`],
              ['واحدهای قبلی', formatNumber(quote.current)],
              ['مجموع بعد از پرداخت', `${formatNumber(quote.target)} واحد`],
              [
                'مدت اشتراک',
                `بدون تغییر${quote.coverageEnds ? ` (تا ${quote.coverageEnds})` : ''}`,
              ],
            ]}
            fields={{ purpose: 'units', units: String(quote.target) }}
          />
        ) : (
          <button
            type="button"
            disabled={saving}
            onClick={() => void saveWithoutPayment(quote.target)}
            className="flex items-center gap-2 self-start rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {saving && <Loader2 size={15} className="animate-spin" />}
            ثبت {formatNumber(quote.target)} واحد
          </button>
        )}
        <TextButton onClick={() => setQuote(null)}>تغییر عدد</TextButton>
      </div>
    )
  }

  return (
    <form
      onSubmit={(event) => void calculate(event)}
      className="flex max-w-md flex-col gap-4"
      noValidate
    >
      <label
        className="flex flex-col gap-1.5 text-body font-semibold"
        style={{ color: 'var(--text-primary)' }}
      >
        تعداد کل واحدها بعد از تغییر
        <input
          {...form.register('units')}
          inputMode="numeric"
          autoComplete="off"
          aria-invalid={form.formState.errors.units ? true : undefined}
          className="field rounded-xl px-3.5 py-2.5 text-sm font-normal tabular-nums"
        />
        <span className="text-small font-normal" style={{ color: 'var(--text-tertiary)' }}>
          الان {formatNumber(data.units.current)} واحد دارید؛ مثلاً برای اضافه کردن ۴ واحد،{' '}
          {formatNumber(data.units.current + 4)} بنویسید. ثبت‌شده در داشبورد:{' '}
          {formatNumber(data.units.registered)} واحد
        </span>
        {form.formState.errors.units && (
          <span
            role="alert"
            className="text-small font-normal"
            style={{ color: 'var(--color-danger-600)' }}
          >
            {form.formState.errors.units.message}
          </span>
        )}
      </label>
      <button
        type="submit"
        disabled={form.formState.isSubmitting}
        className="flex items-center gap-2 self-start rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {form.formState.isSubmitting && <Loader2 size={15} className="animate-spin" />}
        محاسبه‌ی مبلغ
      </button>
    </form>
  )
}

/** توضیحِ دقیقِ محاسبه — سند: «باید دقیق نوشته و توضیح داده شود تا کاربر کاملاً متوجه شود» */
function UnitsExplanation({ quote }: { quote: UnitsQuote }) {
  const box = {
    borderColor: 'var(--border-default)',
    backgroundColor: 'var(--surface-base)',
    color: 'var(--text-primary)',
  }

  if (quote.direction === 'decrease') {
    const over = quote.registered > quote.target
    return (
      <div
        role="note"
        className="flex flex-col gap-2 rounded-2xl border p-5 text-body leading-7"
        style={box}
      >
        <p>
          تعداد واحدها از {formatNumber(quote.current)} به {formatNumber(quote.target)} کم می‌شود.
          کاهش هزینه‌ای ندارد و مبلغی هم بازگردانده نمی‌شود؛ مدت اشتراک همان است.
        </p>
        <p>
          ظرفیت داشبورد از همین حالا {formatNumber(quote.target)} واحد (و تا{' '}
          {formatNumber(quote.target * 2)} عضو) است و تمدید بعدی هم با همین تعداد حساب می‌شود.
        </p>
        {over && (
          <p style={{ color: 'var(--color-danger-600)' }}>
            {formatNumber(quote.registered)} واحد در داشبورد ثبت شده است؛ تا وقتی واحدهای اضافه
            ویرایش یا حذف نشوند، داشبورد با پیام ظرفیت قفل می‌ماند.
          </p>
        )}
      </div>
    )
  }

  if (!quote.needsPayment) {
    return (
      <div role="note" className="rounded-2xl border p-5 text-body leading-7" style={box}>
        تعداد واحدها از {formatNumber(quote.current)} به {formatNumber(quote.target)} می‌رسد. این
        واحدها در اشتراک جاری پیش‌تر پرداخت شده‌اند (یا اشتراک فعالی نیست)، پس پرداختی لازم نیست؛
        تمدید بعدی با {formatNumber(quote.target)} واحد حساب می‌شود.
      </div>
    )
  }

  return (
    <div
      role="note"
      className="flex flex-col gap-3 rounded-2xl border p-5 text-body leading-7"
      style={box}
    >
      <p>
        <strong>{formatNumber(quote.current)} واحد</strong> از قبل دارید و پولش پرداخت شده است. با
        رسیدن به {formatNumber(quote.target)} واحد،{' '}
        <strong>{formatNumber(quote.target - quote.current)} واحد جدید</strong> اضافه می‌شود و فقط
        هزینه‌ی همین واحدهای جدید را، برای زمان باقی‌مانده‌ی اشتراک، می‌پردازید.
      </p>
      <UnitsBill quote={quote} />
      <p style={{ color: 'var(--text-secondary)' }}>
        تاریخ پایان اشتراک عوض نمی‌شود. بعد از پرداخت، ظرفیت داشبورد بلافاصله{' '}
        {formatNumber(quote.target)} واحد (و تا {formatNumber(quote.target * 2)} عضو) می‌شود و تمدید
        بعدی هم با همین تعداد است.
      </p>
    </div>
  )
}

/** صورت‌حساب به همان ترتیبِ سند: واحدِ تازه ← روزِ مانده ← مبلغِ بی تخفیف ← تخفیف ← پرداختی («جزئیات ۶»، بندِ ۵) */
function UnitsBill({ quote }: { quote: UnitsQuote }) {
  const { periods, tiers } = quote
  const several = periods.length > 1
  const plan = [quote.planLabel && `پلن ${quote.planLabel}`, quote.complexTypeLabel]
    .filter(Boolean)
    .join('، ')
  const applied = tiers.findIndex((tier) => tier.applied)

  return (
    <section
      aria-label="محاسبه‌ی مبلغ"
      className="flex flex-col gap-3 rounded-xl px-4 py-3"
      style={{ backgroundColor: 'var(--surface-sunken)' }}
    >
      <dl className="flex flex-col divide-y divide-[var(--border-subtle)] tabular-nums">
        <BillRow label="روزهای باقی‌مانده‌ی اشتراک" value={`${formatNumber(quote.days)} روز`} />
        {periods.map((period) => {
          const added = formatNumber(period.addedUnits)
          const until = several ? ` (تا ${period.endsAt})` : ''
          return (
            <Fragment key={period.endsAt}>
              <BillRow
                label={`واحدهای جدید${until}`}
                value={`${formatNumber(quote.target)} − ${formatNumber(period.paidUnits)} = ${added} واحد`}
              />
              <BillRow
                label={`قیمت هر واحد در ماه (${plan})`}
                value={planPrice(period.unitPrice)}
              />
              <BillRow
                label={`مبلغ بدون تخفیف: ${added} واحد × ${planPrice(period.unitPrice)} × ${formatNumber(period.days)} روز ÷ ۳۰`}
                value={planPrice(period.listAmount)}
              />
            </Fragment>
          )
        })}
        {several && <BillRow label="جمع بدون تخفیف" value={planPrice(quote.listAmount)} />}
        <BillRow
          label={
            quote.discountPercent > 0
              ? `تخفیف مدت باقی‌مانده (${formatNumber(quote.discountPercent)}٪)`
              : 'تخفیف مدت باقی‌مانده'
          }
          value={
            quote.discountPercent > 0
              ? `− ${planPrice(quote.listAmount - quote.amount)}`
              : 'بدون تخفیف'
          }
        />
        <div className="flex flex-wrap items-baseline justify-between gap-x-4 pt-2">
          <dt className="font-bold">
            مبلغ قابل پرداخت برای {formatNumber(quote.target - quote.current)} واحد جدید
          </dt>
          <dd className="text-base font-extrabold" style={{ color: 'var(--color-brand-700)' }}>
            {planPrice(quote.amount)}
          </dd>
        </div>
      </dl>
      <div>
        <p className="mb-1.5 text-small" style={{ color: 'var(--text-secondary)' }}>
          تخفیف از روی روزهای باقی‌مانده حساب می‌شود و همان درصد کارت‌های خرید اشتراک است:
        </p>
        <ul aria-label="تخفیف هر مدت" className="flex flex-wrap gap-1.5 text-small">
          {tiers.map((tier, index) => (
            <li
              key={tier.months}
              aria-current={index === applied || undefined}
              className="rounded-lg border px-2 py-0.5"
              style={
                index === applied
                  ? {
                      borderColor: 'var(--color-brand-500)',
                      color: 'var(--color-brand-700)',
                      fontWeight: 700,
                    }
                  : { borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }
              }
            >
              {index === tiers.length - 1
                ? `بیشتر از ${formatNumber((tiers[index - 1]?.months ?? 0) * 30)} روز`
                : `تا ${formatNumber(tier.months * 30)} روز`}
              : {tier.percent > 0 ? `${formatNumber(tier.percent)}٪` : 'بدون تخفیف'}
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

const BillRow = ({ label, value }: { label: string; value: string }) => (
  <div className="flex flex-wrap items-baseline justify-between gap-x-4 py-1.5">
    <dt style={{ color: 'var(--text-secondary)' }}>{label}</dt>
    <dd className="font-semibold">{value}</dd>
  </div>
)

/** خلاصه، مبلغ و دکمه‌ی پرداخت؛ فرمِ پنهانی که فقط «چه» را به درگاه می‌فرستد، نه مبلغ */
function GatewayBox({
  data,
  amount,
  rows,
  fields,
}: {
  data: ManageResponse
  amount: number
  rows: [string, string][]
  fields: Record<string, string>
}) {
  const gatewayForm = useRef<HTMLFormElement>(null)
  const [submitting, setSubmitting] = useState(false)

  return (
    <div
      className="flex max-w-xl flex-col gap-4 rounded-2xl border p-5"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <dl className="grid grid-cols-2 gap-y-2 text-body" style={{ color: 'var(--text-secondary)' }}>
        {rows.map(([label, value]) => (
          <div key={label} className="contents">
            <dt>{label}</dt>
            <dd style={{ color: 'var(--text-primary)' }}>{value}</dd>
          </div>
        ))}
      </dl>
      <div
        className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
        style={{ borderColor: 'var(--border-subtle)' }}
      >
        <p className="text-body" style={{ color: 'var(--text-secondary)' }}>
          مبلغ پرداختی:{' '}
          <strong className="text-lg tabular-nums" style={{ color: 'var(--text-primary)' }}>
            {planPrice(amount)}
          </strong>
        </p>
        <button
          type="button"
          disabled={!data.checkoutEnabled || submitting}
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
      {!data.checkoutEnabled && (
        <p role="note" className="text-small" style={{ color: 'var(--color-danger-600)' }}>
          پرداخت آنلاین فعلاً در دسترس نیست. کمی بعد دوباره تلاش کنید.
        </p>
      )}
      <form ref={gatewayForm} method="POST" action={data.checkoutAction} className="hidden">
        <input type="hidden" name="_token" value={csrfToken()} />
        {Object.entries(fields).map(([name, value]) => (
          <input key={name} type="hidden" name={name} value={value} />
        ))}
      </form>
    </div>
  )
}
