import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Gift, Loader2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { SelectField, TextField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { toEnglishDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface Plan {
  id: number
  name: string
  complexTypeLabel: string
  tierLabel: string | null
  unitPriceLabel: string | null
  is_active: boolean
}

interface PlansResponse {
  plans: Plan[]
  complexes: { id: number; name: string; activePlan: string | null; activeUntil: string | null }[]
}

const border = { borderColor: 'var(--border-subtle)', color: 'var(--text-primary)' }

/** فروشِ هر پلن (روشن/خاموش) و «فعال‌سازیِ دستی» برای هدیه — هیچ‌کدام قیمت یا خریدِ ثبت‌شده را عوض نمی‌کند */
export function PlanSales() {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.system.plans(),
    queryFn: ({ signal }) => api<PlansResponse>('/system/plans', { signal }),
  })
  const { call, isBusy, isPending } = useApiAction()
  const [grant, setGrant] = useState({ complex: '', plan: '', months: '' })

  if (isLoading) return <CardListSkeleton items={2} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const active = data.complexes.filter((complex) => complex.activePlan)

  const invalidate = [queryKeys.system.plans()]

  const toggle = (plan: Plan) =>
    call(
      `/system/plans/${plan.id}/toggle`,
      { method: 'PATCH' },
      {
        key: `plan-${plan.id}`,
        success: plan.is_active ? 'فروشِ پلن متوقف شد.' : 'پلن دوباره فروخته می‌شود.',
        invalidate,
        confirm: plan.is_active
          ? {
              title: `فروشِ «${plan.name}» ِ ${plan.complexTypeLabel} متوقف شود؟`,
              text: 'اشتراک‌های جاریِ این پلن تا پایانشان می‌مانند؛ فقط خرید و تمدیدِ تازه بسته می‌شود.',
              confirmLabel: 'توقفِ فروش',
              danger: true,
            }
          : undefined,
      },
    )

  const revoke = (id: number, name: string) =>
    call(
      '/system/plans/revoke',
      { method: 'POST', body: { complex_id: id } },
      {
        key: `complex-${id}`,
        success: 'اشتراکِ مجتمع غیرفعال شد.',
        invalidate,
        confirm: {
          title: `اشتراکِ «${name}» غیرفعال شود؟`,
          text: 'مجتمع همین حالا امکاناتِ پلنش را از دست می‌دهد. سابقه‌ی خرید می‌ماند.',
          confirmLabel: 'غیرفعال‌سازی',
          danger: true,
        },
      },
    )

  const activate = () =>
    call(
      '/system/plans/grant',
      {
        method: 'POST',
        body: {
          complex_id: Number(grant.complex),
          plan_id: Number(grant.plan),
          months: Number(grant.months) || 1,
        },
      },
      {
        key: 'grant',
        success: 'پلن برای مجتمع فعال شد.',
        invalidate,
        onDone: () => setGrant({ complex: '', plan: '', months: '' }),
      },
    )

  return (
    <>
      <Card title="فروش پلن‌ها" subtitle="پلنِ خاموش در کارت‌های خرید و تمدید نمی‌آید">
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {data.plans
            .filter((plan) => plan.tierLabel && plan.unitPriceLabel)
            .map((plan) => (
              <li
                key={plan.id}
                className="flex items-center justify-between gap-3 rounded-2xl border p-4"
                style={border}
              >
                <div className="min-w-0">
                  <p className="text-body font-bold">
                    {plan.tierLabel} · {plan.complexTypeLabel}
                  </p>
                  <p className="mt-1 text-small" style={{ color: 'var(--text-tertiary)' }}>
                    {plan.unitPriceLabel} تومان
                  </p>
                </div>
                <div className="flex flex-col items-end gap-2">
                  <ToneBadge
                    label={plan.is_active ? 'در حال فروش' : 'خاموش'}
                    color={plan.is_active ? 'emerald' : 'slate'}
                  />
                  <button
                    type="button"
                    disabled={isBusy}
                    onClick={() => void toggle(plan)}
                    aria-label={`${plan.is_active ? 'توقفِ فروش' : 'شروعِ فروش'}: ${plan.tierLabel} ${plan.complexTypeLabel}`}
                    className="rounded-lg border px-3 py-1.5 text-small font-semibold disabled:opacity-60"
                    style={border}
                  >
                    {plan.is_active ? 'توقفِ فروش' : 'شروعِ فروش'}
                  </button>
                </div>
              </li>
            ))}
        </ul>
      </Card>

      <Card
        title="فعال‌سازی دستی پلن برای یک مجتمع"
        subtitle="بدون پرداخت، برای هدیه؛ در «خریدها» و جمعِ فروش نمی‌آید"
      >
        <div className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_2fr_1fr_auto]">
          <SelectField
            label="مجتمع"
            placeholder="انتخاب کنید…"
            options={data.complexes.map(({ id, name }) => ({ value: id, label: name }))}
            value={grant.complex}
            onChange={(event) => setGrant({ ...grant, complex: event.target.value })}
          />
          <SelectField
            label="پلن"
            placeholder="انتخاب کنید…"
            options={data.plans.map((plan) => ({
              value: plan.id,
              label: `${plan.name} · ${plan.complexTypeLabel}`,
            }))}
            value={grant.plan}
            onChange={(event) => setGrant({ ...grant, plan: event.target.value })}
          />
          <TextField
            label="مدت (ماه)"
            dir="ltr"
            inputMode="numeric"
            placeholder="1"
            value={grant.months}
            onChange={(event) =>
              setGrant({ ...grant, months: toEnglishDigits(event.target.value).replace(/\D/g, '') })
            }
          />
          <button
            type="button"
            disabled={isBusy || !grant.complex || !grant.plan}
            onClick={() => void activate()}
            className="flex items-center justify-center gap-1.5 rounded-xl px-5 py-2.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-accent-600)' }}
          >
            {isPending('grant') ? (
              <Loader2 size={15} className="animate-spin" />
            ) : (
              <Gift size={15} />
            )}
            فعال کن
          </button>
        </div>

        <ul className="mt-4 flex flex-col">
          {active.map((complex) => (
            <li
              key={complex.id}
              className="flex items-center justify-between gap-3 border-t py-2.5 text-small"
              style={border}
            >
              <span>
                <b>{complex.name}</b> — {complex.activePlan}
                {complex.activeUntil && ` (تا ${complex.activeUntil})`}
              </span>
              <button
                type="button"
                disabled={isBusy}
                onClick={() => void revoke(complex.id, complex.name)}
                className="rounded-lg border px-3 py-1 text-small font-semibold disabled:opacity-60"
                style={{ ...border, color: 'var(--color-danger)' }}
              >
                غیرفعال‌سازی
              </button>
            </li>
          ))}
          {active.length === 0 && (
            <li className="py-3 text-center text-small" style={{ color: 'var(--text-tertiary)' }}>
              هیچ مجتمعی اشتراک فعال ندارد.
            </li>
          )}
        </ul>
      </Card>
    </>
  )
}
