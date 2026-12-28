import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Loader2, Minus, Plus } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import type { AdSpacesResponse } from './adParts'

const HINTS: Record<string, string> = {
  billboard: 'تابلوهای بزرگ داخل محوطه یا روی پشت‌بام',
  facade: 'دیوار و شیشه‌ی رو به خیابان',
  entrance: 'درهای ورودی، لابی و پیشخوان',
  elevator: 'داخل کابین، روی در و کنار دکمه‌ها',
  escalator: 'بدنه و دستگیره‌ی پله‌برقی',
  corridor: 'ستون‌ها، سقف‌آویز و کف راهروها',
  screen: 'تلویزیون و نمایشگرهایی که چند تبلیغ می‌چرخانند',
  stand: 'جای غرفه، استند و میز معرفی محصول',
  parking: 'ستون، راه‌بند و دیوار پارکینگ',
  other: 'هر جای دیگری که دیده می‌شود',
}
const MAX = 30

/** «شناسایی فضاها» («جزئیات ۳»، بندِ ۱۹): یک دور در مجتمع بزنید، تعدادِ هر جا را بنویسید و همه با هم ساخته می‌شوند */
export function AdIdentifyPage() {
  useDocumentTitle('شناسایی فضاها')
  const navigate = useNavigate()
  const { call, isBusy } = useApiAction()
  const [counts, setCounts] = useState<Record<string, number>>({})
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.list(),
    queryFn: ({ signal }) => api<AdSpacesResponse>('/ad-spaces', { signal }),
  })
  const items = Object.entries(counts)
    .filter(([, count]) => count > 0)
    .map(([kind, count]) => ({ kind, count }))
  const total = items.reduce((sum, item) => sum + item.count, 0)

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      <div className="flex flex-col gap-5">
        <PageHeader
          title="شناسایی فضاها"
          text="هر جایی که می‌شود در آن تبلیغ گذاشت را بشمارید. فضاها با هم ساخته می‌شوند و مشخصات هر کدام را بعد کامل می‌کنید."
          back="/ad-spaces/manage"
        />
        {isLoading && <CardListSkeleton items={4} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <Card title="در مجتمع شما چند تا هست؟">
            <ul className="grid gap-3 md:grid-cols-2">
              {data.kinds.map(({ value, label }) => {
                const count = counts[value] ?? 0
                const have = data.data.filter((space) => space.kind === value).length
                const set = (next: number) =>
                  setCounts((c) => ({ ...c, [value]: Math.min(MAX, Math.max(0, next)) }))
                return (
                  <li
                    key={value}
                    className="flex items-center justify-between gap-3 rounded-2xl p-4 text-small leading-6"
                    style={{
                      backgroundColor: 'var(--surface-sunken)',
                      color: 'var(--text-secondary)',
                    }}
                  >
                    <span className="min-w-0">
                      <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                        {label}
                      </strong>
                      <span className="block">{HINTS[value]}</span>
                      {have > 0 && <span>{formatNumber(have)} تا ثبت شده</span>}
                    </span>
                    <span className="flex shrink-0 items-center gap-2">
                      <Round label={`یک ${label} کمتر`} onClick={() => set(count - 1)}>
                        <Minus size={15} />
                      </Round>
                      <output
                        aria-label={`تعداد ${label}`}
                        className="w-7 text-center text-body font-extrabold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {formatNumber(count)}
                      </output>
                      <Round label={`یک ${label} بیشتر`} onClick={() => set(count + 1)}>
                        <Plus size={15} />
                      </Round>
                    </span>
                  </li>
                )
              })}
            </ul>
            <button
              type="button"
              disabled={total === 0 || isBusy}
              onClick={() =>
                void call(
                  '/ad-spaces/identify',
                  { method: 'POST', body: { items } },
                  {
                    success: `${formatNumber(total)} فضا ایجاد شد.`,
                    invalidate: [queryKeys.adSpaces.all()],
                    onDone: () => void navigate('/ad-spaces/list'),
                  },
                )
              }
              className="mt-5 flex w-full items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isBusy && <Loader2 size={16} className="animate-spin" />}
              {total === 0 ? 'تعداد فضاها را بنویسید' : `ایجاد ${formatNumber(total)} فضا`}
            </button>
          </Card>
        )}
      </div>
    </FeatureGate>
  )
}

function Round({
  label,
  onClick,
  children,
}: {
  label: string
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className="flex h-10 w-10 items-center justify-center rounded-full border"
      style={{
        borderColor: 'var(--border-default)',
        backgroundColor: 'var(--surface-base)',
        color: 'var(--text-primary)',
      }}
    >
      {children}
    </button>
  )
}
