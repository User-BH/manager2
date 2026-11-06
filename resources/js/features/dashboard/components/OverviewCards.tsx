import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'

type CardState = 'ready' | 'denied' | 'plan' | 'setup' | 'failed'

interface OverviewCard {
  key: string
  title: string
  state: CardState
  to: string | null
  message: string | null
  lines: { label: string; value: string; tone?: string; to?: string }[]
  items: { title: string; meta?: string | null; to?: string | null }[]
  bars?: { label: string; value: number; tone: 'warning' | 'success' }[]
}

interface OverviewResponse {
  locked: boolean
  cards: OverviewCard[]
}

const NOTICE_COLOR: Record<CardState, string> = {
  ready: 'var(--text-secondary)',
  denied: 'var(--text-tertiary)',
  plan: 'var(--text-tertiary)',
  setup: 'var(--state-warning)',
  failed: 'var(--color-danger)',
}

/**
 * کارت‌های نمای کلی (۱۴/۱۱؛ سندِ مدیر ۳–۳.۴، سندِ واحد ۹–۱۰). همه‌ی متن و عدد از سرور است؛ این‌جا فقط چیدمان.
 *
 * ⚠️ `gcTime: 0` و بازخوانی با هر ورود: کارِ اصلی در صفحه‌های دیگر انجام می‌شود، پس برگشت به داشبورد عددِ کهنه نشان
 * نمی‌دهد و Polling هم لازم نیست (سندِ مدیر ۳.۳). خطا پیامِ خطا است، نه صفر.
 */
export function OverviewCards() {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: [...queryKeys.dashboard.all(), 'overview'],
    queryFn: ({ signal }) => api<OverviewResponse>('/dashboard/overview', { signal }),
    staleTime: 0,
    gcTime: 0,
    refetchOnMount: 'always',
  })

  if (isLoading) return <CardListSkeleton items={3} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data?.cards?.length) return null

  return (
    <section
      aria-label="نمای کلی"
      className="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 xl:grid-cols-3"
    >
      {data.cards.map((card) => (
        <OverviewTile key={card.key} card={card} />
      ))}
    </section>
  )
}

function OverviewTile({ card }: { card: OverviewCard }) {
  return (
    <article
      data-state={card.state}
      className="relative flex flex-col gap-2.5 rounded-2xl border p-4 transition-colors hover:bg-(--surface-sunken)"
      style={{
        borderColor: card.state === 'setup' ? 'var(--state-warning)' : 'var(--border-subtle)',
        backgroundColor: 'var(--surface-base)',
      }}
    >
      <h2 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
        {card.to ? (
          // پیوندِ کشیده روی کلِ کارت؛ پیوندهای درونی با `z-10` جدا می‌مانند و پیوندِ تودرتو نداریم
          <Link to={card.to} className="flex items-center justify-between gap-2">
            <span className="absolute inset-0" aria-hidden="true" />
            {card.title}
            <ArrowLeft size={14} style={{ color: 'var(--color-brand-500)' }} aria-hidden="true" />
          </Link>
        ) : (
          card.title
        )}
      </h2>

      {card.message && (
        <p className="text-small leading-6" style={{ color: NOTICE_COLOR[card.state] }}>
          {card.message}
        </p>
      )}

      {card.lines.length > 0 && (
        <dl className="flex flex-col gap-1.5 text-small">
          {card.lines.map((line) => (
            <div key={line.label} className="flex items-start justify-between gap-3">
              <dt style={{ color: 'var(--text-tertiary)' }}>
                {line.to ? (
                  <Link to={line.to} className="relative z-10 underline">
                    {line.label}
                  </Link>
                ) : (
                  line.label
                )}
              </dt>
              <dd
                className="font-semibold tabular-nums"
                style={{
                  color: line.tone === 'danger' ? 'var(--color-danger)' : 'var(--text-primary)',
                }}
              >
                {line.value}
              </dd>
            </div>
          ))}
        </dl>
      )}

      {card.bars && <Bars bars={card.bars} />}

      {card.items.length > 0 && (
        <ul
          className="flex flex-col gap-1.5 border-t pt-2 text-small"
          style={{ borderColor: 'var(--border-subtle)' }}
        >
          {card.items.map((item) => (
            <li key={`${item.title}|${item.meta ?? ''}`} className="min-w-0">
              {item.to ? (
                <Link
                  to={item.to}
                  className="relative z-10 block truncate font-medium"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {item.title}
                </Link>
              ) : (
                <span
                  className="block truncate font-medium"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {item.title}
                </span>
              )}
              {item.meta && (
                <span
                  className="block truncate text-tiny"
                  style={{ color: 'var(--text-tertiary)' }}
                >
                  {item.meta}
                </span>
              )}
            </li>
          ))}
        </ul>
      )}
    </article>
  )
}

/** نمودارِ خلاصه‌ی هزینه و درآمد (سندِ واحد ۹.۶): عرض نسبت به بزرگ‌ترین مقدار؛ رقمِ دقیق در ردیف‌های بالا است */
function Bars({ bars }: { bars: NonNullable<OverviewCard['bars']> }) {
  const max = Math.max(...bars.map((bar) => bar.value), 1)

  return (
    <div className="flex flex-col gap-1" aria-hidden="true">
      {bars.map((bar) => (
        <div
          key={bar.label}
          className="h-1.5 rounded-full"
          style={{
            width: `${Math.max(2, (bar.value / max) * 100)}%`,
            backgroundColor:
              bar.tone === 'success' ? 'var(--state-success)' : 'var(--color-accent-500)',
          }}
        />
      ))}
    </div>
  )
}
