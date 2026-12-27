import { useForm, useWatch, type Control, type UseFormRegister } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney, formatNumber, toEnglishDigits } from '@/shared/lib/format'
import { RIALS, planPrice } from '@/shared/ui/plans/planCopy'
import { queryKeys } from '@/shared/lib/queryKeys'

export interface Pricing {
  /** نسخه‌ی چیزی که این فرم دیده؛ اگر کسی زودتر ذخیره کرده باشد سرور ۴۰۹ می‌دهد */
  version: string
  types: {
    type: string
    label: string
    plans: { tier: string; label: string; unitPrice: number }[]
  }[]
  discounts: { months: number; percent: number }[]
  limits: { minPrice: number; maxPrice: number; maxPercent: number }
}

/** سوپر ادمین ریال می‌نویسد و سرور تومان نگه می‌دارد */
/** رقمِ فارسی، فاصله و جداکننده‌ی هزارگان هم پذیرفته می‌شود */
const clean = (value: string) => toEnglishDigits(value).replace(/[\s,٬]/g, '')

const whole = (min: number, max: number, message: string, step = 1) =>
  z.string().refine((value) => {
    const text = clean(value)
    return (
      /^\d+$/.test(text) && Number(text) >= min && Number(text) <= max && Number(text) % step === 0
    )
  }, message)

const schemaFor = ({ minPrice, maxPrice, maxPercent }: Pricing['limits']) =>
  z.object({
    prices: z.record(
      z.string(),
      z.record(
        z.string(),
        whole(
          minPrice * RIALS,
          maxPrice * RIALS,
          `مضربی از ۱۰، از ${planPrice(minPrice)} تا ${planPrice(maxPrice)}`,
          RIALS,
        ),
      ),
    ),
    // کلیدِ عددی در RHF آرایه می‌سازد؛ `m` جلویش نام می‌سازد
    discounts: z.record(
      z.string(),
      whole(0, maxPercent, `عدد صحیح از ۰ تا ${formatNumber(maxPercent)}`),
    ),
  })

type Values = z.infer<ReturnType<typeof schemaFor>>

const defaults = (pricing: Pricing): Values => ({
  prices: Object.fromEntries(
    pricing.types.map(({ type, plans }) => [
      type,
      Object.fromEntries(plans.map((plan) => [plan.tier, String(plan.unitPrice * RIALS)])),
    ]),
  ),
  discounts: Object.fromEntries(
    pricing.discounts.map(({ months, percent }) => [`m${months}`, String(percent)]),
  ),
})

export function PricingForm({ pricing, onStale }: { pricing: Pricing; onStale: () => void }) {
  const client = useQueryClient()
  const {
    register,
    control,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting, isDirty },
  } = useForm<Values>({
    resolver: zodResolver(schemaFor(pricing.limits)),
    defaultValues: defaults(pricing),
  })

  async function save(values: Values) {
    try {
      const { message, ...next } = await api<Pricing & { message: string }>('/system/pricing', {
        method: 'PUT',
        body: {
          version: pricing.version,
          prices: Object.fromEntries(
            Object.entries(values.prices).map(([type, tiers]) => [
              type,
              Object.fromEntries(
                Object.entries(tiers).map(([tier, price]) => [tier, Number(clean(price)) / RIALS]),
              ),
            ]),
          ),
          discounts: Object.fromEntries(
            Object.entries(values.discounts).map(([key, percent]) => [
              key.slice(1),
              Number(clean(percent)),
            ]),
          ),
        },
      })
      toastSuccess(message)
      client.setQueryData(queryKeys.system.pricing(), next)
      void client.invalidateQueries({ queryKey: queryKeys.system.plans() })
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        Object.entries(error.errors).forEach(([field, [message]]) =>
          setError(field.replace(/^discounts\.(\d+)$/, 'discounts.m$1') as 'prices', { message }),
        )
        return
      }
      alertError(error, 'ذخیره‌ی قیمت‌ها ممکن نشد.')
      if (error instanceof ApiError && error.code === 'pricing.stale') onStale()
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-5"
    >
      <div className="grid gap-5 lg:grid-cols-2">
        {pricing.types.map(({ type, label, plans }) => (
          <Card
            key={type}
            title={`قیمت هر واحد — ${label}`}
            subtitle="به ریال، برای هر واحد در یک ماه"
          >
            <div className="grid gap-3 sm:grid-cols-3">
              {plans.map((plan) => (
                <PriceField
                  key={plan.tier}
                  name={`prices.${type}.${plan.tier}`}
                  label={plan.label}
                  register={register}
                  control={control}
                  error={errors.prices?.[type]?.[plan.tier]?.message}
                />
              ))}
            </div>
          </Card>
        ))}
      </div>

      <Card title="تخفیف مدت اشتراک" subtitle="به درصد، برای هر دو نوع مجتمع و هر سه پلن">
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          {pricing.discounts.map(({ months }) => (
            <TextField
              key={months}
              label={`${formatNumber(months)} ماهه`}
              inputMode="numeric"
              dir="ltr"
              error={errors.discounts?.[`m${months}`]?.message}
              {...register(`discounts.m${months}`)}
            />
          ))}
        </div>
      </Card>

      <button
        type="submit"
        disabled={isSubmitting || !isDirty}
        className="flex w-fit items-center gap-2 rounded-xl px-5 py-2.5 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        ذخیره‌ی قیمت‌ها
      </button>
    </form>
  )
}

/** زیرِ هر قیمت همان عدد با جداکننده نوشته می‌شود تا یک صفرِ کم یا زیاد به چشم بیاید */
function PriceField({
  name,
  label,
  register,
  control,
  error,
}: {
  name: `prices.${string}.${string}`
  label: string
  register: UseFormRegister<Values>
  control: Control<Values>
  error?: string
}) {
  const value = clean(String(useWatch({ control, name }) ?? ''))

  return (
    <div>
      <TextField label={label} inputMode="numeric" dir="ltr" error={error} {...register(name)} />
      {!error && /^\d+$/.test(value) && (
        <p className="mt-1 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
          {formatMoney(Number(value))} ریال
        </p>
      )}
    </div>
  )
}
