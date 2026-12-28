import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { HistoryCard, ToneBadge, type HistoryRow } from '@/shared/ui/DocumentUi'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { isoTodayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import {
  ActionButton,
  FeatureGate,
  FileGallery,
  StagedFiles,
  useFileRemoval,
  useFileSender,
} from '../communityParts'
import {
  AdCover,
  HistoryLink,
  outsidePlaces,
  removal,
  roomLabel,
  sizeLabel,
  Spec,
  useIsManager,
  type AdContract,
  type AdSpace,
  type Place,
} from './adParts'
import { BookingForm } from './BookingForm'
import { ContractCard } from './ContractCard'
import { ReservationCard, type AdReservation } from './ReservationCard'
import { UnitAdSpacePage } from './UnitAdSpaces'

interface Detail {
  space: AdSpace
  places: Place[]
  reservations: AdReservation[]
  bookings: AdContract[]
  history: HistoryRow[]
}

/** یک نشانی، دو نگاه: مدیر رزروها و قراردادها را می‌بیند، واحد جا می‌خرد */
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
          <Reservations data={data} />
          {(outsidePlaces(data.space) > 0 || data.bookings.length > 0) && (
            <Contracts space={data.space} contracts={data.bookings} />
          )}
          <Card title="تصویرها و فایل‌های فضا">
            <Files files={data.space.files} upload={`/ad-spaces/${data.space.id}/files`} />
          </Card>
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
            {space.unitPlaces > 0 && (
              <>
                <Spec
                  label="قیمت هر جا برای واحد"
                  value={`${formatMoney(space.priceRial ?? 0)} ریال برای ${formatNumber(space.periodDays ?? 0)} روز`}
                />
                <Spec label="سقف هر واحد" value={`${formatNumber(space.unitLimit)} جا`} />
              </>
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

const PLACE_LABEL: Record<Place['state'], string> = {
  free: 'خالی',
  busy: 'در حال پرداخت',
  taken: 'گرفته شده',
  mine: 'گرفته شده',
}

/** رزرو و خریدِ واحدها: جاها، رسیدهای منتظر و همه‌ی خریدارها */
function Reservations({ data }: { data: Detail }) {
  const { places, reservations } = data
  if (places.length === 0 && reservations.length === 0) return null
  const waiting = reservations.filter((row) => row.status === 'review')
  const rest = reservations.filter((row) => row.status !== 'review')
  return (
    <>
      {waiting.length > 0 && (
        <Card
          title={`رسیدهای منتظر تایید (${formatNumber(waiting.length)})`}
          subtitle="با تایید، جا از همان روز برای واحد رزرو می‌شود؛ با رد کردن آزاد می‌شود."
        >
          <ul aria-label="رسیدهای منتظر تایید" className="flex flex-col gap-3">
            {waiting.map((row) => (
              <ReservationCard key={row.id} row={row} manager />
            ))}
          </ul>
        </Card>
      )}
      <Card title="جاهای واحدها و خریدارها">
        <div className="flex flex-col gap-4">
          <ul aria-label="جاهای واحدها" className="flex flex-wrap gap-2">
            {places.map((place) => (
              <li
                key={place.no}
                className="flex items-center gap-2 rounded-xl border px-3 py-2 text-small"
                style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
              >
                <strong style={{ color: 'var(--text-primary)' }}>
                  جای {formatNumber(place.no)}
                </strong>
                {place.untilLabel ? `تا ${place.untilLabel}` : PLACE_LABEL[place.state]}
              </li>
            ))}
          </ul>
          {rest.length === 0 && waiting.length === 0 && (
            <EmptyState message="هنوز واحدی جایی نخریده است." />
          )}
          <ul aria-label="رزروهای واحدها" className="flex flex-col gap-3">
            {rest.map((row) => (
              <ReservationCard key={row.id} row={row} manager />
            ))}
          </ul>
        </div>
      </Card>
    </>
  )
}

type FormState = { contract: AdContract | null; from?: string; copy?: AdContract }

function Contracts({ space, contracts }: { space: AdSpace; contracts: AdContract[] }) {
  // پیوندِ «قرارداد از این روز» ِ زمان‌بندی و «ویرایش» ِ فهرستِ قراردادها همین‌جا باز می‌شوند
  const [params, setParams] = useSearchParams()
  const [form, setForm] = useState<FormState | null>(null)
  const asked = contracts.find((row) => String(row.id) === params.get('edit') && row.canEdit)
  const open: FormState | null =
    form ??
    (asked
      ? { contract: asked }
      : params.get('book') !== null && space.isActive
        ? { contract: null, from: params.get('from') ?? undefined }
        : null)
  const close = () => {
    setForm(null)
    setParams({}, { replace: true })
  }

  return (
    <Card
      title="قراردادهای بیرون از مجتمع"
      subtitle="شماره‌ی تماس قراردادهای جاری و آینده خودکار به دفترچه تلفن اضافه می‌شود."
      actions={
        space.isActive &&
        outsidePlaces(space) > 0 && (
          <ActionButton
            label="قرارداد تازه"
            icon={<Plus size={14} />}
            onClick={() => setForm({ contract: null })}
          />
        )
      }
    >
      {contracts.length === 0 && <EmptyState message="هنوز قراردادی ثبت نشده است." />}
      <ul aria-label="قراردادها" className="flex flex-col gap-3">
        {contracts.map((contract) => (
          <ContractCard
            key={contract.id}
            contract={contract}
            onEdit={() => setForm({ contract })}
            onRenew={
              space.isActive && contract.canEdit
                ? () => setForm({ contract: null, from: nextDay(contract.endsOn), copy: contract })
                : undefined
            }
          >
            <Files
              files={contract.files ?? []}
              upload={`/ad-spaces/bookings/${contract.id}/files`}
            />
          </ContractCard>
        ))}
      </ul>
      {open && (
        <Modal
          open
          title={open.contract ? `قرارداد ${open.contract.brand}` : `قرارداد ${space.name}`}
          onClose={close}
        >
          <BookingForm
            key={open.contract?.id ?? open.copy?.id ?? 'new'}
            space={space}
            booking={open.contract}
            from={open.from}
            copy={open.copy}
            onDone={close}
          />
        </Modal>
      )}
    </Card>
  )
}

/** تمدید از فردای پایانِ قرارداد، یا از امروز اگر گذشته */
function nextDay(iso: string): string {
  const next = new Date(Date.parse(`${iso}T00:00:00Z`) + 86_400_000).toISOString().slice(0, 10)
  const today = isoTodayInTehran()
  return next > today ? next : today
}

/** فایل‌های فضا یا یک قرارداد: انتخاب، فرستادن، دیدن و حذف */
function Files({ files, upload }: { files: AdSpace['files']; upload: string }) {
  const [staged, setStaged] = useState<File[]>([])
  const { run, isBusy } = useApiAction()
  const sender = useFileSender()
  const removeFile = useFileRemoval([queryKeys.adSpaces.all()])

  return (
    <div className="flex flex-col gap-3">
      <FileGallery
        files={files}
        onRemove={(file) =>
          removeFile(file, () => api(`/ad-spaces/files/${file.id}`, { method: 'DELETE' }))
        }
      />
      <StagedFiles files={staged} onChange={setStaged} label="افزودن قرارداد، تصویر یا فایل" />
      {sender.bar}
      {staged.length > 0 && (
        <span className="self-start">
          <ActionButton
            label="بارگذاری"
            busy={isBusy}
            onClick={() =>
              void run(
                () =>
                  sender.send(
                    (form, options) => api(upload, { method: 'POST', body: form, ...options }),
                    staged,
                  ),
                { invalidate: [queryKeys.adSpaces.all()], onDone: () => setStaged([]) },
              )
            }
          />
        </span>
      )}
    </div>
  )
}
