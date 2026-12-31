import { useQuery } from '@tanstack/react-query'
import { Card } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ManualPlan, type Plan } from './ManualPlan'

interface PlansResponse {
  plans: Plan[]
}

const border = { borderColor: 'var(--border-subtle)', color: 'var(--text-primary)' }

/** فروشِ هر پلن (روشن/خاموش) و «فعال‌سازیِ دستی» برای هدیه — هیچ‌کدام قیمت یا خریدِ ثبت‌شده را عوض نمی‌کند */
export function PlanSales() {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.system.plans(),
    queryFn: ({ signal }) => api<PlansResponse>('/system/plans', { signal }),
  })
  const { call, isBusy } = useApiAction()

  if (isLoading) return <CardListSkeleton items={2} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const invalidate = [queryKeys.system.plans()]

  const toggle = (plan: Plan) =>
    call(
      `/system/plans/${plan.id}/toggle`,
      { method: 'PATCH' },
      {
        key: `plan-${plan.id}`,
        success: plan.is_active ? 'فروش پلن متوقف شد.' : 'پلن دوباره فروخته می‌شود.',
        invalidate,
        confirm: plan.is_active
          ? {
              title: `فروش «${plan.name}» ${plan.complexTypeLabel} متوقف شود؟`,
              text: 'اشتراک‌های جاری این پلن تا پایانشان می‌مانند؛ فقط خرید و تمدید جدید بسته می‌شود.',
              confirmLabel: 'توقف فروش',
              danger: true,
            }
          : undefined,
      },
    )

  return (
    <>
      <Card title="فروش پلن‌ها" subtitle="پلن خاموش در کارت‌های خرید و تمدید نمی‌آید">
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
                    {plan.unitPriceLabel} ریال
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
                    aria-label={`${plan.is_active ? 'توقف فروش' : 'شروع فروش'}: ${plan.tierLabel} ${plan.complexTypeLabel}`}
                    className="rounded-lg border px-3 py-1.5 text-small font-semibold disabled:opacity-60"
                    style={border}
                  >
                    {plan.is_active ? 'توقف فروش' : 'شروع فروش'}
                  </button>
                </div>
              </li>
            ))}
        </ul>
      </Card>

      <ManualPlan plans={data.plans} />
    </>
  )
}
