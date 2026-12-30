import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Eye, Pencil, Trash2 } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { HistoryCard, ToneBadge, type HistoryRow } from '@/shared/ui/DocumentUi'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate } from '../communityParts'
import {
  AdCover,
  HistoryLink,
  outsidePlaces,
  removal,
  roomLabel,
  sizeLabel,
  Spec,
  useIsManager,
  type AdSpace,
} from './adParts'
import { UnitAdSpacePage } from './UnitAdSpaces'

interface Detail {
  space: AdSpace
  outside: {
    total: number
    running: number
    upcoming: number
    amountRial: number
    owedRial: number
    nextEnd: { name: string; label: string } | null
  }
  units: {
    bought: number
    waiting: number
    total: number
    paidRial: number
    refundRial: number
    nextEnd: { name: string; label: string } | null
  }
  history: HistoryRow[]
}

/** یک نشانی، دو نگاه: مدیر مشخصات و خلاصه‌ی خریدها و قراردادها را می‌بیند، واحد جا می‌خرد */
export function AdSpaceDetailPage() {
  const { id = '' } = useParams()
  const manager = useIsManager()
  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      {manager ? <ManagerDetail id={id} /> : <UnitAdSpacePage id={id} />}
    </FeatureGate>
  )
}

function ManagerDetail({ id }: { id: string }) {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.one(id),
    queryFn: ({ signal }) => api<Detail>(`/ad-spaces/${encodeURIComponent(id)}`, { signal }),
  })
  useDocumentTitle(data?.space.name ?? 'فضای تبلیغاتی')

  return (
    <>
      {isLoading && <CardListSkeleton items={3} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <div className="flex flex-col gap-5">
          <Overview space={data.space} />
          {(data.space.unitPlaces > 0 || data.units.total > 0) && (
            <UnitsBox id={data.space.id} units={data.units} />
          )}
          {(outsidePlaces(data.space) > 0 || data.outside.total > 0) && (
            <OutsideBox id={data.space.id} outside={data.outside} />
          )}
          <HistoryCard rows={[...data.history].reverse()} />
        </div>
      )}
    </>
  )
}

function Overview({ space }: { space: AdSpace }) {
  const navigate = useNavigate()
  const { call, isBusy } = useApiAction()

  function remove() {
    void call(
      `/ad-spaces/${space.id}`,
      { method: 'DELETE' },
      {
        confirm: removal(space),
        success: 'فضا حذف شد.',
        invalidate: [queryKeys.adSpaces.list()],
        onDone: () => void navigate('/ad-spaces/list'),
      },
    )
  }

  return (
    <>
      <PageHeader title={space.name} back="/ad-spaces/list">
        <HistoryLink />
        <Link
          to={`/ad-spaces/${space.id}/edit`}
          className="flex min-h-9 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          <Pencil size={13} />
          ویرایش
        </Link>
        <ActionButton
          label="حذف فضا"
          danger
          busy={isBusy}
          icon={<Trash2 size={13} />}
          onClick={remove}
        />
      </PageHeader>
      <section
        className="overflow-hidden rounded-3xl border"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <AdCover space={space} tall />
        <div
          className="flex flex-col gap-2 p-5 text-small leading-7"
          style={{ color: 'var(--text-secondary)' }}
        >
          <span className="flex flex-wrap items-center gap-3">
            <ToneBadge label={space.statusLabel} color={space.statusColor} />
            <ToneBadge label={space.kindLabel} />
            {space.isActive && <span>{roomLabel(space)}</span>}
          </span>
          <dl className="grid gap-x-6 gap-y-1.5 sm:grid-cols-2 xl:grid-cols-3">
            <Spec label="کد" value={space.code && toPersianDigits(space.code)} />
            <Spec
              label="محل"
              value={[space.location, space.floor && `طبقه ${toPersianDigits(space.floor)}`]
                .filter(Boolean)
                .join('، ')}
            />
            <Spec label="ابعاد" value={sizeLabel(space)} />
            <Spec label="نور" value={space.isLit ? 'دارد' : 'ندارد'} />
            <Spec
              label="تعداد جا"
              value={`${formatNumber(space.capacity)}؛ ${formatNumber(space.unitPlaces)} برای واحدها، ${formatNumber(outsidePlaces(space))} برای بیرون`}
            />
            <Spec
              label="جای باقی‌مانده"
              value={[
                `${formatNumber(space.capacity - space.usedToday)} از ${formatNumber(space.capacity)}`,
                space.unitPlaces > 0 && `${formatNumber(space.unitFree)} برای واحدها`,
                outsidePlaces(space) > 0 && `${formatNumber(space.outsideFree)} برای بیرون`,
              ]
                .filter(Boolean)
                .join('؛ ')}
            />
            <Spec
              label="قیمت هر جا"
              value={
                space.priceRial !== null &&
                `${formatMoney(space.priceRial)} ریال برای ${formatNumber(space.periodDays ?? 0)} روز`
              }
            />
            {space.unitPlaces > 0 && (
              <Spec label="سقف هر واحد" value={`${formatNumber(space.unitLimit)} جا`} />
            )}
            <Spec label="سی روز آینده" value={`${formatNumber(space.sold30)}٪ فروخته شده`} />
            <Spec
              label="تعرفه‌ی روزانه"
              value={space.dailyRial !== null && `${formatMoney(space.dailyRial)} ریال`}
            />
            <Spec
              label="تعرفه‌ی ماهانه"
              value={space.monthlyRial !== null && `${formatMoney(space.monthlyRial)} ریال`}
            />
            <Spec
              label="اولین روز خالی"
              value={space.isActive && space.usedToday >= space.capacity && space.freeFromLabel}
            />
          </dl>
          {space.description && <p className="whitespace-pre-line">{space.description}</p>}
        </div>
      </section>
    </>
  )
}

/** یک باکسِ کوتاه؛ خودِ کارت‌ها در صفحه‌ی خودش است («جزئیات ۶»، بندِ ۱) */
function SummaryBox({
  title,
  to,
  action,
  facts,
}: {
  title: string
  to: string
  action: string
  facts: { label: string; value: string | false | null; tone?: string }[]
}) {
  const shown = facts.filter((fact) => fact.value)
  return (
    <Card
      title={title}
      actions={
        <Link
          to={to}
          aria-label={`${action} ${title}`}
          className="flex min-h-9 items-center gap-1.5 rounded-lg px-3 py-1.5 text-small font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Eye size={14} />
          {action}
        </Link>
      }
    >
      {shown.length > 0 && (
        <dl className="grid grid-cols-2 gap-3 text-small sm:grid-cols-3 xl:grid-cols-4">
          {shown.map((fact) => (
            <div
              key={fact.label}
              className="flex flex-col gap-0.5 rounded-xl px-3 py-2.5"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <dt style={{ color: 'var(--text-tertiary)' }}>{fact.label}</dt>
              <dd
                className="font-bold tabular-nums"
                style={{ color: fact.tone ?? 'var(--text-primary)' }}
              >
                {fact.value}
              </dd>
            </div>
          ))}
        </dl>
      )}
    </Card>
  )
}

const rial = (amount: number) => amount > 0 && `${formatMoney(amount)} ریال`
const count = (value: number, noun: string) => value > 0 && `${formatNumber(value)} ${noun}`

function UnitsBox({ id, units }: { id: number; units: Detail['units'] }) {
  return (
    <SummaryBox
      title="جاهای واحدها و خریدارها"
      to={`/ad-spaces/${id}/units`}
      action="مشاهده کل"
      facts={[
        { label: 'خریدار فعلی', value: count(units.bought, 'واحد') },
        {
          label: 'رسید منتظر تایید',
          value: count(units.waiting, 'رسید'),
          tone: 'var(--color-brand-600)',
        },
        { label: 'همه‌ی خریدها', value: count(units.total, 'خرید') },
        { label: 'پرداخت‌شده', value: rial(units.paidRial) },
        {
          label: 'باید برگردد',
          value: rial(units.refundRial),
          tone: 'var(--color-danger)',
        },
        {
          label: 'نزدیک‌ترین پایان',
          value: units.nextEnd && `${units.nextEnd.name}، ${units.nextEnd.label}`,
        },
      ]}
    />
  )
}

function OutsideBox({ id, outside }: { id: number; outside: Detail['outside'] }) {
  return (
    <SummaryBox
      title="قراردادهای بیرون از مجتمع"
      to={`/ad-spaces/${id}/contracts`}
      action="مشاهده"
      facts={[
        { label: 'تعداد کل', value: `${formatNumber(outside.total)} قرارداد` },
        { label: 'در حال نمایش', value: count(outside.running, 'قرارداد') },
        { label: 'رزرو شده برای بعد', value: count(outside.upcoming, 'قرارداد') },
        { label: 'مبلغ قراردادها', value: rial(outside.amountRial) },
        {
          label: 'مانده‌ی دریافت‌نشده',
          value: rial(outside.owedRial),
          tone: 'var(--color-danger)',
        },
        {
          label: 'نزدیک‌ترین پایان',
          value: outside.nextEnd && `${outside.nextEnd.name}، ${outside.nextEnd.label}`,
        },
      ]}
    />
  )
}
