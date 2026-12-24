import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { CalendarDays, MapPin, Pencil, Phone, Plus, Trash2, X } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { HistoryCard, ToneBadge, type HistoryRow } from '@/shared/ui/DocumentUi'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'
import { api } from '@/shared/lib/api'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import {
  ActionButton,
  FeatureGate,
  FileGallery,
  StagedFiles,
  useFileRemoval,
  useFileSender,
} from '../communityParts'
import { AdCover, type AdBooking, type AdSpace } from './adParts'
import { BookingForm } from './BookingForm'

interface Detail {
  space: AdSpace
  bookings: AdBooking[]
  history: HistoryRow[]
}

export function AdSpaceDetailPage() {
  const { id = '' } = useParams()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.adSpaces.one(id),
    queryFn: ({ signal }) => api<Detail>(`/ad-spaces/${encodeURIComponent(id)}`, { signal }),
  })
  useDocumentTitle(data?.space.name ?? 'فضای تبلیغاتی')

  return (
    <FeatureGate feature="ad_spaces" label="فضاهای تبلیغاتی">
      {isLoading && <CardListSkeleton items={3} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <div className="flex flex-col gap-5">
          <Overview space={data.space} />
          <Bookings space={data.space} bookings={data.bookings} />
          <Card title="تصویرها و فایل‌های فضا">
            <Files files={data.space.files} upload={`/ad-spaces/${data.space.id}/files`} />
          </Card>
          <HistoryCard rows={[...data.history].reverse()} />
        </div>
      )}
    </FeatureGate>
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
        confirm: {
          title: `«${space.name}» حذف شود؟`,
          text: 'رزروهای جاری و آینده‌اش لغو می‌شوند.',
          confirmLabel: 'حذف کن',
          danger: true,
        },
        success: 'فضا حذف شد.',
        invalidate: [queryKeys.adSpaces.list()],
        onDone: () => void navigate('/ad-spaces/list'),
      },
    )
  }

  return (
    <>
      <PageHeader title={space.name} back="/ad-spaces/list">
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
            {space.location && (
              <span className="flex items-center gap-1.5">
                <MapPin size={13} />
                {space.location}
              </span>
            )}
            {space.monthlyRial !== null && (
              <span>تعرفه‌ی ماهانه {formatMoney(space.monthlyRial)} ریال</span>
            )}
          </span>
          {space.description && <p className="whitespace-pre-line">{space.description}</p>}
        </div>
      </section>
    </>
  )
}

function Bookings({ space, bookings }: { space: AdSpace; bookings: AdBooking[] }) {
  const [params, setParams] = useSearchParams()
  const [editing, setEditing] = useState<AdBooking | null>(null)
  const creating = params.get('book') !== null && space.isActive
  const close = () => {
    setEditing(null)
    setParams({}, { replace: true })
  }

  return (
    <Card
      title="رزروها"
      subtitle="شماره‌ی تماس رزروهای جاری و آینده خودکار به دفترچه تلفن اضافه می‌شود."
      actions={
        space.isActive && (
          <ActionButton
            label="رزرو جدید"
            icon={<Plus size={14} />}
            onClick={() => setParams({ book: '1' }, { replace: true })}
          />
        )
      }
    >
      {bookings.length === 0 && <EmptyState message="هنوز رزروی ثبت نشده است." />}
      <ul aria-label="رزروها" className="flex flex-col gap-3">
        {bookings.map((booking) => (
          <BookingCard key={booking.id} booking={booking} onEdit={() => setEditing(booking)} />
        ))}
      </ul>
      <Modal
        open={creating || editing !== null}
        title={editing ? `رزرو ${editing.brand}` : `رزرو ${space.name}`}
        onClose={close}
      >
        {(creating || editing) && (
          <BookingForm key={editing?.id ?? 'new'} space={space} booking={editing} onDone={close} />
        )}
      </Modal>
    </Card>
  )
}

function BookingCard({ booking, onEdit }: { booking: AdBooking; onEdit: () => void }) {
  const { call, isBusy } = useApiAction()

  async function cancel() {
    const reason = await promptText({
      title: `لغو رزرو «${booking.brand}»`,
      text: 'دلیل در تاریخچه می‌ماند.',
      placeholder: 'دلیل لغو',
      confirmLabel: 'لغو رزرو',
      required: true,
    })
    if (reason === null) return
    await call(
      `/ad-spaces/bookings/${booking.id}/cancel`,
      { method: 'POST', body: { reason } },
      { success: 'رزرو لغو شد.', invalidate: [queryKeys.adSpaces.all()] },
    )
  }

  return (
    <li
      className="flex flex-col gap-3 rounded-2xl p-4 text-small leading-6"
      style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
    >
      <span className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex items-center gap-2">
          <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
            {booking.brand}
          </strong>
          <ToneBadge label={booking.statusLabel} color={booking.statusColor} />
        </span>
        {booking.canEdit && (
          <span className="flex gap-2">
            <ActionButton
              label="ویرایش"
              ariaLabel={`ویرایش رزرو ${booking.brand}`}
              icon={<Pencil size={13} />}
              onClick={onEdit}
            />
            <ActionButton
              label="لغو"
              ariaLabel={`لغو رزرو ${booking.brand}`}
              danger
              busy={isBusy}
              icon={<X size={13} />}
              onClick={() => void cancel()}
            />
          </span>
        )}
      </span>
      <span className="flex flex-wrap gap-x-5 gap-y-1">
        <span className="flex items-center gap-1.5">
          <CalendarDays size={13} />
          {booking.startLabel} تا {booking.endLabel} ({formatNumber(booking.days)} روز)
        </span>
        <a href={`tel:${booking.contactPhone}`} className="flex items-center gap-1.5">
          <Phone size={13} />
          {[booking.contactName, toPersianDigits(booking.contactPhone)].filter(Boolean).join(' · ')}
        </a>
        {booking.amountRial !== null && <span>مبلغ {formatMoney(booking.amountRial)} ریال</span>}
      </span>
      {booking.note && <p className="whitespace-pre-line">{booking.note}</p>}
      {booking.cancelReason && <p>دلیل لغو: {booking.cancelReason}</p>}
      <Files files={booking.files ?? []} upload={`/ad-spaces/bookings/${booking.id}/files`} />
    </li>
  )
}

/** فایل‌های فضا یا یک رزرو: انتخاب، فرستادن، دیدن و حذف */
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
