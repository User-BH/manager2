import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import { Check, Loader2, Lock, MapPin } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { SelectField } from '@/shared/ui/Field'
import { useGatewayError } from '@/shared/ui/GatewayForm'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { alertError, alertInfo, alertSuccess } from '@/shared/lib/alert'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { looseMatch } from '@/shared/lib/looseMatch'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FileGallery } from '../communityParts'
import { AdCover, HistoryLink, sizeLabel, Spec, type Place } from './adParts'
import { Checkout, type UnitSpace, type UnitSpaceResponse } from './AdCheckout'
import { ReservationCard } from './ReservationCard'

const priceLabel = (space: Pick<UnitSpace, 'priceRial' | 'periodDays'>) =>
  `${formatMoney(space.priceRial)} ریال برای ${formatNumber(space.periodDays)} روز`

/** واحد، بی دو کارت، مستقیم خودِ فضاها را می‌بیند («جزئیات ۴»، بندِ ۱۰) */
export function UnitAdSpaces() {
  useDocumentTitle('فضاهای تبلیغاتی')
  const [search, setSearch] = useState('')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.units(),
    queryFn: ({ signal }) => api<{ data: UnitSpace[] }>('/my-ad-spaces', { signal }),
    // جایی که دیگری گرفت یا رها کرد بی تازه کردنِ صفحه دیده شود
    refetchInterval: 20_000,
  })
  const all = data?.data ?? []
  const rows = all.filter((s) =>
    looseMatch([s.name, s.code, s.kindLabel, s.location, s.floor].join(' '), search),
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="فضاهای تبلیغاتی"
        text="جای تبلیغ مجتمع برای واحدها؛ یک جا را انتخاب کنید و از درگاه یا با رسید واریز بخرید."
      >
        <HistoryLink />
      </PageHeader>
      {isLoading && <CardListSkeleton items={3} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {all.length > 3 && (
        <SearchInput placeholder="نام، محل یا نوع فضا…" delay={150} onSearch={setSearch} />
      )}
      {data && rows.length === 0 && (
        <Card>
          <EmptyState
            message={
              all.length === 0
                ? 'هنوز فضای تبلیغاتی برای واحدها باز نشده است.'
                : 'فضایی با این مشخصات نیست.'
            }
            hint={
              all.length === 0 ? 'وقتی مدیر جایی برای واحدها بگذارد خبرش به شما می‌رسد.' : undefined
            }
          />
        </Card>
      )}
      <ul aria-label="فضاها" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {rows.map((space, index) => (
          <motion.li
            key={space.id}
            initial={{ opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: Math.min(index * 0.06, 0.4) }}
            className="group overflow-hidden rounded-3xl border"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            <Link to={`/ad-spaces/${space.id}`} className="flex h-full flex-col">
              <AdCover space={space} />
              <span
                className="flex flex-1 flex-col gap-1.5 p-4 text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <span className="flex items-center justify-between gap-2">
                  <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                    {space.name}
                  </strong>
                  <FreeBadge space={space} />
                </span>
                <span>{[space.kindLabel, sizeLabel(space)].filter(Boolean).join(' · ')}</span>
                {space.location && (
                  <span className="flex items-center gap-1.5">
                    <MapPin size={12} className="shrink-0" />
                    {space.location}
                  </span>
                )}
                {space.freePlaces === 0 && space.freeFromLabel && (
                  <span>اولین جای خالی بعد از {space.freeFromLabel}</span>
                )}
                <b className="mt-auto pt-1" style={{ color: 'var(--color-brand-600)' }}>
                  {priceLabel(space)}
                </b>
              </span>
            </Link>
          </motion.li>
        ))}
      </ul>
    </div>
  )
}

function FreeBadge({ space }: { space: UnitSpace }) {
  return space.freePlaces === 0 ? (
    <ToneBadge label="پر شده" color="rose" />
  ) : (
    <ToneBadge
      label={`${formatNumber(space.freePlaces)} از ${formatNumber(space.places.length)} جا خالی`}
      color="emerald"
    />
  )
}

/** صفحه‌ی یک فضا برای واحد: انتخابِ جا، شمارشِ معکوس و پرداخت */
export function UnitAdSpacePage({ id }: { id: string }) {
  const client = useQueryClient()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const { data, error, isLoading, refetch, dataUpdatedAt } = useQuery({
    queryKey: queryKeys.adSpaces.unitSpace(id),
    queryFn: ({ signal }) =>
      api<UnitSpaceResponse>(`/my-ad-spaces/${encodeURIComponent(id)}`, { signal }),
    refetchInterval: 10_000,
  })
  useDocumentTitle(data?.space.name ?? 'فضای تبلیغاتی')
  useGatewayError(params, (next) => setParams(next, { replace: true }))
  usePaymentResult(params, setParams)

  const refresh = useCallback(
    () => client.invalidateQueries({ queryKey: queryKeys.adSpaces.all() }),
    [client],
  )
  const expire = useCallback(() => {
    void refresh()
    void alertInfo('مهلت پرداخت تمام شد.', 'جا برای همه‌ی واحدها آزاد شد؛ دوباره انتخاب کنید.')
    void navigate('/ad-spaces')
  }, [navigate, refresh])

  if (isLoading) return <CardListSkeleton items={3} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null
  const { space, held } = data

  return (
    <div className="flex flex-col gap-5" data-money-flow>
      <PageHeader title={space.name} text={priceLabel(space)} back="/ad-spaces">
        <HistoryLink />
      </PageHeader>
      {held ? (
        <Checkout
          key={held.id}
          held={held}
          deadline={dataUpdatedAt + held.secondsLeft * 1000}
          data={data}
          onExpire={expire}
          onChange={refresh}
        />
      ) : null}
      {data.mine.length > 0 && (
        <Card title="رزروهای شما در این فضا">
          <ul aria-label="رزروهای شما" className="flex flex-col gap-3">
            {data.mine.map((row) => (
              <ReservationCard key={row.id} row={row} />
            ))}
          </ul>
        </Card>
      )}
      <Places data={data} onChange={refresh} />
      <section
        className="overflow-hidden rounded-3xl border"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <AdCover space={space} tall />
        <div
          className="flex flex-col gap-3 p-5 text-small leading-7"
          style={{ color: 'var(--text-secondary)' }}
        >
          <dl className="grid gap-x-6 gap-y-1.5 sm:grid-cols-2 xl:grid-cols-3">
            <Spec label="نوع" value={space.kindLabel} />
            <Spec
              label="محل"
              value={[space.location, space.floor && `طبقه ${toPersianDigits(space.floor)}`]
                .filter(Boolean)
                .join('، ')}
            />
            <Spec label="ابعاد" value={sizeLabel(space)} />
            <Spec label="نور" value={space.isLit ? 'دارد' : 'ندارد'} />
            <Spec label="کد" value={space.code && toPersianDigits(space.code)} />
            <Spec label="قیمت هر جا" value={`${formatMoney(space.priceRial)} ریال`} />
            <Spec
              label="مدت نمایش"
              value={`${formatNumber(space.periodDays)} روز از روز تایید پرداخت`}
            />
            <Spec label="سقف هر واحد" value={`${formatNumber(space.unitLimit)} جا`} />
          </dl>
          {space.description && <p className="whitespace-pre-line">{space.description}</p>}
          <FileGallery files={space.files} />
        </div>
      </section>
    </div>
  )
}

const RESULTS: Record<string, [string, string]> = {
  success: ['پرداخت انجام شد.', 'جا برای شما رزرو شد و مدیر مجتمع خبردار شد.'],
  failed: ['پرداخت انجام نشد.', 'جا چند دقیقه‌ی دیگر برای شما می‌ماند؛ می‌توانید دوباره بپردازید.'],
  unknown: [
    'نتیجه‌ی پرداخت هنوز معلوم نیست.',
    'بانک پاسخ نداد. جا برای شما نگه داشته شده و نتیجه خودکار روشن می‌شود؛ دوباره نپردازید.',
  ],
  late: [
    'پول رسید ولی جا پر شده بود.',
    'پرداخت پس از پایان مهلت رسید. مبلغ در تاریخچه با نشان «باید برگردد» ثبت شد و مدیر آن را برمی‌گرداند.',
  ],
}

/** نتیجه‌ی برگشت از بانک یک بار گفته و از نشانی برداشته می‌شود */
function usePaymentResult(
  params: URLSearchParams,
  setParams: ReturnType<typeof useSearchParams>[1],
) {
  const result = params.get('payment')
  const tracking = params.get('tracking')
  useEffect(() => {
    const message = result ? RESULTS[result] : undefined
    if (!message) return
    const text = tracking ? `${message[1]} شماره پیگیری: ${tracking}` : message[1]
    void (result === 'success' ? alertSuccess(message[0], text) : alertInfo(message[0], text))
    setParams({}, { replace: true })
  }, [result, tracking, setParams])
}

const STATE_LABEL: Record<Place['state'], string> = {
  free: 'خالی؛ انتخاب کنید',
  busy: 'واحد دیگری در حال پرداخت است',
  taken: 'گرفته شده',
  mine: 'جای شما',
}

function Places({ data, onChange }: { data: UnitSpaceResponse; onChange: () => Promise<void> }) {
  const { space, units, held } = data
  const [chosen, setChosen] = useState<number | null>(null)
  const [pending, setPending] = useState<number | null>(null)
  const unit =
    units.find((u) => u.id === (chosen ?? held?.unitId)) ??
    units.find((u) => u.left > 0) ??
    units[0]
  const full = unit !== undefined && unit.left === 0

  async function take(place: number) {
    setPending(place)
    try {
      await api(`/my-ad-spaces/${space.id}/hold`, {
        method: 'POST',
        body: { place, unit_id: unit?.id },
      })
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (error) {
      alertError(error, 'گرفتن این جا ممکن نشد.')
    } finally {
      // چه گرفته باشد چه دیگری زودتر گرفته باشد، جاها باید تازه شوند
      await onChange()
      setPending(null)
    }
  }

  return (
    <Card
      title={held ? 'جای دیگری می‌خواهید؟' : 'یک جا را انتخاب کنید'}
      subtitle="جایی که انتخاب کنید چند دقیقه فقط برای شما نگه داشته می‌شود تا پرداخت کنید."
    >
      <div className="flex flex-col gap-4">
        {units.length > 1 && (
          <SelectField
            label="برای کدام واحد"
            value={unit?.id ?? ''}
            options={units.map((u) => ({
              value: u.id,
              label: u.left > 0 ? u.label : `${u.label} (سهمش پر است)`,
            }))}
            onChange={(event) => setChosen(Number(event.target.value))}
          />
        )}
        <ul aria-label="جاها" className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {space.places.map((place) => {
            const free = place.state === 'free' && !full
            const mine = place.state === 'mine'
            return (
              <li key={place.no}>
                <button
                  type="button"
                  disabled={!free || pending !== null}
                  aria-label={`جای ${formatNumber(place.no)}، ${STATE_LABEL[place.state]}`}
                  onClick={() => void take(place.no)}
                  className="flex h-full min-h-24 w-full flex-col items-center justify-center gap-1 rounded-2xl border-2 p-3 text-center text-small enabled:hover:border-[var(--color-brand-500)]"
                  style={{
                    borderColor: mine
                      ? 'var(--color-brand-500)'
                      : free
                        ? 'var(--border-default)'
                        : 'transparent',
                    backgroundColor: free ? 'var(--surface-base)' : 'var(--surface-sunken)',
                    color: 'var(--text-secondary)',
                  }}
                >
                  <strong
                    className="flex items-center gap-1.5 text-body"
                    style={{ color: free || mine ? 'var(--text-primary)' : 'var(--text-tertiary)' }}
                  >
                    {pending === place.no ? (
                      <Loader2 size={14} className="animate-spin" />
                    ) : mine ? (
                      <Check size={14} style={{ color: 'var(--color-brand-500)' }} />
                    ) : (
                      place.state !== 'free' && <Lock size={13} />
                    )}
                    جای {formatNumber(place.no)}
                  </strong>
                  <span>
                    {place.untilLabel ? `تا ${place.untilLabel}` : STATE_LABEL[place.state]}
                  </span>
                </button>
              </li>
            )
          })}
        </ul>
        {full && (
          <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
            {unit.label} سهمش را از این فضا گرفته است؛ هر واحد حداکثر{' '}
            {formatNumber(space.unitLimit)} جا.
          </p>
        )}
      </div>
    </Card>
  )
}
