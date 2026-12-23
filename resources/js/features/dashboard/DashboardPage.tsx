import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { motion } from 'framer-motion'
import {
  TrendingUp,
  TrendingDown,
  Wallet,
  AlertTriangle,
  Building2,
  Users,
  Receipt,
  ArrowLeft,
} from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { StatCard, type StatCardProps } from '@/shared/ui/StatCard'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton, DashboardSkeleton } from '@/shared/ui/Skeleton'
import { LazyVisible } from '@/shared/ui/LazyVisible'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAuth } from '@/shared/stores/authStore'
import { useCheckoutReturn } from '@/shared/hooks/useCheckoutReturn'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import type { BillStatus } from '@/shared/types'
import { OpenPollsCard } from './components/OpenPollsCard'
import { OverviewTile, useOverviewCards } from './components/OverviewCards'
import { CompletionPrompt } from '@/shared/ui/CompletionPrompt'
import type { MessagePoll } from '@/shared/ui/PollCard'

/** نظرسنجی‌های باز (R24) و چینشِ خودِ کاربر از «تنظیمات داشبورد» (۱۶/۵)، مشترکِ هر سه نوع */
interface Shared {
  openPolls?: MessagePoll[]
  widgets: string[]
}

interface AdminDashboard {
  type: 'admin'
  /** از فیلدهای لازم (۱۴/۱، د-۵) — تا پر نشوند قبض، دعوت و QR و پیامک بسته است */
  complexInformationCompleted?: boolean
  complexInformationMissing?: string[]
  periodLabel: string
  currency: string
  // null یعنی مدیرِ فرعی مجوزِ این بخش را ندارد (۱۴/۱۱)؛ سرور اصلاً نمی‌فرستد
  income: number | null
  expense: number | null
  totalDebt: number | null
  statusCounts: Record<BillStatus, number> | null
  trend: { label: string; income: number; expense: number }[] | null
  debtors: { id: number; label: string; floor: number; balance: number }[] | null
}

interface SystemDashboard {
  type: 'system'
  totalComplexes: number
  totalUnits: number
  totalUsers: number
  complexes: { id: number; name: string; units: number; users: number }[]
}

interface ResidentDashboard {
  type: 'resident'
  /** از فیلدهای لازم (۱۶/۵) — تا تکمیل، بقیه‌ی داشبوردِ واحد بسته است */
  informationCompleted?: boolean
  informationMissing?: string[]
  informationPercent?: number
  unitCount: number
  totalDebt: number
  currency: string
  units: {
    id: number
    label: string
    balance: number
    latestBill: { id: number; periodLabel: string; total: number; status: BillStatus } | null
  }[]
}

type DashboardData = (AdminDashboard | SystemDashboard | ResidentDashboard) & Shared

export function DashboardPage() {
  const { user } = useAuth()
  // بازگشت از خریدِ مجتمعِ تازه: رفتن به همان مجتمع (مرحلهٔ ۱۰ · فاز ۵)
  useCheckoutReturn()

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.dashboard.all(),
    queryFn: ({ signal }) => api<DashboardData>('/dashboard', { signal }),
  })

  useDocumentTitle('داشبورد')

  // ثبت‌نام‌کننده‌ی اولیه به این صفحه نمی‌رسد: تجربه‌ی جدای خودش را دارد
  // (`features/registrant`، مرحلهٔ ۸ · فاز ۱)

  if (isLoading) return <DashboardSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <div className="flex flex-col gap-5">
      <motion.header
        initial={{ opacity: 0, y: -8 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{ duration: 0.3 }}
      >
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          سلام {user?.name} 👋
        </h1>
        <p className="mt-1 text-[13px]" style={{ color: 'var(--text-tertiary)' }}>
          {data.type === 'admin'
            ? `دوره‌ی جاری: ${data.periodLabel}`
            : data.type === 'system'
              ? 'نمای کلی سیستم'
              : 'خلاصه‌ی وضعیت واحدهای شما'}
        </p>
      </motion.header>

      <InformationPrompt data={data} />
      <Widgets data={data} />
    </div>
  )
}

function InformationPrompt({ data }: { data: DashboardData }) {
  if (data.type === 'admin' && data.complexInformationCompleted === false) {
    return (
      <CompletionPrompt
        title="اطلاعات مجتمع خود را تکمیل کنید"
        text={`تا تکمیل، صدورِ قبض، دعوت و QR و پیامکِ یادآوری بسته است. مانده: ${(data.complexInformationMissing ?? []).join('، ')}.`}
        to="/settings/information"
      />
    )
  }
  if (data.type === 'resident' && data.informationCompleted === false) {
    return (
      <CompletionPrompt
        title="اطلاعات واحد خود را تکمیل کنید"
        text={`${formatNumber(data.informationPercent ?? 0)}٪ تکمیل است و تا تکمیل، بقیه‌ی داشبورد بسته است. مانده: ${(data.informationMissing ?? []).join('، ')}.`}
        to="/my-unit"
      />
    )
  }
  return null
}

/**
 * نماها به ترتیبِ خودِ کاربر (۱۶/۵). نمای این‌جا یا یکی از «نماهای خودِ صفحه» (`BUILT_IN`) است یا کارتی که `/dashboard/overview`
 * با همان کلید می‌فرستد؛ کارتی که سرور نداده (مجوز، نوعِ مجتمع) جای خالی نمی‌گذارد.
 */
function Widgets({ data }: { data: DashboardData }) {
  const overview = useOverviewCards(data.type !== 'system')
  const cards = new Map(overview.data?.cards.map((card) => [card.key, card]))

  return (
    <section
      aria-label="نمای کلی"
      className="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 xl:grid-cols-3"
    >
      {data.widgets.map((key) => {
        const own = BUILT_IN[key]?.(data)
        if (own !== undefined)
          return (
            own && (
              <div key={key} className={own.span}>
                {own.node}
              </div>
            )
          )
        const card = cards.get(key)
        return card && <OverviewTile key={key} card={card} />
      })}
      {overview.isLoading && (
        <div className="col-span-full">
          <CardListSkeleton items={3} />
        </div>
      )}
      {overview.error && (
        <div className="col-span-full">
          <ErrorState error={overview.error} onRetry={() => void overview.refetch()} />
        </div>
      )}
      {data.widgets.length === 0 && (
        <div className="col-span-full">
          <EmptyState
            message="همه‌ی نماهای داشبورد پنهان‌اند."
            hint="از «تنظیمات داشبورد» انتخابشان کنید."
          />
        </div>
      )}
    </section>
  )
}

interface BuiltIn {
  node: ReactNode
  span: string
}

const FULL = 'col-span-full'
const wide = (node: ReactNode): BuiltIn => ({ node, span: FULL })

/** null یعنی در این حالت چیزی برای نشان‌دادن نیست (نظرسنجیِ باز، یا آمارِ بی‌مجوز) */
const BUILT_IN: Record<string, ((data: DashboardData) => BuiltIn | null) | undefined> = {
  // نظرسنجیِ باز مهلت دارد؛ پیش‌فرضش بالای همه است
  polls: ({ openPolls, type }) =>
    openPolls?.length
      ? wide(<OpenPollsCard polls={openPolls} isAdmin={type !== 'resident'} />)
      : null,
  'finance-summary': (data) => wide(<Summary data={data} />),
  trend: (data) =>
    data.type === 'admin' && data.trend
      ? {
          span: 'sm:col-span-2',
          node: (
            <Card title="روند درآمد و هزینه" subtitle="شش ماه اخیر">
              {/*
                ⚠️ Recharts عمداً تنبل بار می‌شود: importِ ایستایش کلِ کتابخانه را داخلِ چانکِ داشبورد می‌گذاشت (‎۴۰۶KB
                خام). حالا فقط وقتی می‌آید که کاربر تا نزدیکیِ نمودار اسکرول کند.
              */}
              <LazyVisible
                load={() => import('./components/TrendChart')}
                height={288}
                data={data.trend}
                currency={data.currency}
              />
            </Card>
          ),
        }
      : null,
  'payment-status': (data) =>
    data.type === 'admin' && data.statusCounts
      ? {
          span: '',
          node: (
            <Card title="وضعیت پرداخت" subtitle="دوره‌ی جاری">
              <LazyVisible
                load={() => import('./components/PaymentStatusChart')}
                height={256}
                counts={data.statusCounts}
              />
            </Card>
          ),
        }
      : null,
  debtors: (data) =>
    data.type === 'admin' && data.debtors
      ? { span: '', node: <Debtors rows={data.debtors} /> }
      : null,
  units: (data) => (data.type === 'resident' ? wide(<MyUnits data={data} />) : null),
  complexes: (data) => (data.type === 'system' ? wide(<Complexes rows={data.complexes} />) : null),
}

function Summary({ data }: { data: DashboardData }) {
  const tiles = summaryTiles(data)
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
      {tiles.map((tile, index) => (
        <StatCard key={tile.label} {...tile} delay={index * 0.05} />
      ))}
    </div>
  )
}

type Tile = Pick<StatCardProps, 'label' | 'value' | 'unit' | 'icon' | 'tone'>

function summaryTiles(data: DashboardData): Tile[] {
  if (data.type === 'system') {
    return [
      {
        label: 'مجتمع‌ها',
        value: formatNumber(data.totalComplexes),
        icon: Building2,
        tone: 'brand',
      },
      { label: 'کل واحدها', value: formatNumber(data.totalUnits), icon: Receipt, tone: 'info' },
      { label: 'کل کاربران', value: formatNumber(data.totalUsers), icon: Users, tone: 'success' },
    ]
  }
  const unit = data.currency
  if (data.type === 'resident') {
    return [
      {
        label: 'تعداد واحدهای شما',
        value: formatNumber(data.unitCount),
        icon: Building2,
        tone: 'brand',
      },
      {
        label: 'بدهی فعلی',
        value: formatMoney(data.totalDebt),
        unit,
        icon: Wallet,
        tone: data.totalDebt > 0 ? 'danger' : 'success',
      },
    ]
  }
  const tiles: Tile[] = []
  if (data.income !== null)
    tiles.push({
      label: 'درآمد این ماه',
      value: formatMoney(data.income),
      unit,
      icon: TrendingUp,
      tone: 'success',
    })
  if (data.expense !== null)
    tiles.push({
      label: 'هزینه این ماه',
      value: formatMoney(data.expense),
      unit,
      icon: TrendingDown,
      tone: 'warning',
    })
  if (data.totalDebt !== null)
    tiles.push({
      label: 'بدهی کل ساکنین',
      value: formatMoney(data.totalDebt),
      unit,
      icon: AlertTriangle,
      tone: 'danger',
    })
  return tiles
}

function Debtors({ rows }: { rows: NonNullable<AdminDashboard['debtors']> }) {
  return (
    <Card
      title="بدهکاران"
      subtitle="بیشترین بدهی"
      actions={
        <Link
          to="/bills"
          className="flex items-center gap-1 text-xs font-semibold"
          style={{ color: 'var(--color-brand-600)' }}
        >
          همه قبوض
          <ArrowLeft size={13} />
        </Link>
      }
    >
      {rows.length === 0 ? (
        <EmptyState message="بدهکاری ثبت نشده است." />
      ) : (
        <ul className="flex flex-col gap-1">
          {rows.map((row) => (
            <li
              key={row.id}
              className="flex items-center justify-between rounded-xl px-3 py-2.5 text-sm"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <span style={{ color: 'var(--text-primary)' }}>{row.label}</span>
              <span className="tabular-nums font-semibold" style={{ color: 'var(--color-danger)' }}>
                {formatMoney(row.balance)}
              </span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

function Complexes({ rows }: { rows: SystemDashboard['complexes'] }) {
  return (
    <Card title="مجتمع‌ها" subtitle="برای ورود به هر مجتمع، آن را انتخاب کنید">
      {rows.length === 0 ? (
        <EmptyState
          message="هنوز مجتمعی ثبت نشده است."
          hint="از «مدیریت مجتمع‌ها» اولین مجتمع را بسازید."
        />
      ) : (
        <ul className="flex flex-col gap-1">
          {rows.map((complex) => (
            <li
              key={complex.id}
              className="flex items-center justify-between rounded-xl px-3 py-3 text-sm"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <span className="font-medium" style={{ color: 'var(--text-primary)' }}>
                {complex.name}
              </span>
              <span className="text-xs" style={{ color: 'var(--text-tertiary)' }}>
                {formatNumber(complex.units)} واحد · {formatNumber(complex.users)} کاربر
              </span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

function MyUnits({ data }: { data: ResidentDashboard }) {
  return (
    <Card title="واحدها و صورت‌حساب‌ها">
      {data.units.length === 0 ? (
        <EmptyState message="واحدی به شما اختصاص نیافته است." hint="با مدیر مجتمع تماس بگیرید." />
      ) : (
        <ul className="flex flex-col gap-2">
          {data.units.map((unit) => (
            <li
              key={unit.id}
              className="rounded-xl border p-3.5"
              style={{ borderColor: 'var(--border-subtle)' }}
            >
              <div className="flex items-center justify-between">
                <span className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                  {unit.label}
                </span>
                <span
                  className="tabular-nums text-sm font-semibold"
                  style={{
                    color: unit.balance > 0 ? 'var(--color-danger)' : 'var(--state-success)',
                  }}
                >
                  {formatMoney(unit.balance)} {data.currency}
                </span>
              </div>

              {unit.latestBill && (
                <p className="mt-1.5 text-xs" style={{ color: 'var(--text-tertiary)' }}>
                  آخرین قبض: {unit.latestBill.periodLabel} — {formatMoney(unit.latestBill.total)}{' '}
                  {data.currency}
                </p>
              )}
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
