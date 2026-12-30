import { type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import {
  Ban,
  CalendarDays,
  Check,
  CreditCard,
  Phone,
  Receipt,
  Trash2,
  Undo2,
  X,
} from 'lucide-react'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FileGallery, type OwnedFile } from '../communityParts'

export interface AdOrder {
  id: string
  method: 'online' | 'receipt'
  methodLabel: string
  status: 'pending' | 'success' | 'failed' | 'rejected'
  statusLabel: string
  statusColor: string
  amountRial: number
  trackingCode: string | null
  paidOn: string | null
  description: string | null
  reviewNote: string | null
  /** پولی که رسیده و جایی پشتش نیست: `due` باید برگردد، `done` برگشته */
  refund: 'due' | 'done' | null
  refundedAt: string | null
  refundNote: string | null
  createdAt: string | null
  files: OwnedFile[]
}

export interface AdReservation {
  id: number
  spaceId: number
  spaceName: string | null
  spaceRemoved: boolean
  placeNo: number
  unitLabel: string
  person: string | null
  phone: string | null
  status: 'held' | 'checking' | 'review' | 'confirmed' | 'released' | 'rejected' | 'cancelled'
  statusLabel: string
  statusColor: string
  isLive: boolean
  amountRial: number
  days: number
  title: string | null
  note: string | null
  startLabel: string | null
  endLabel: string | null
  closeReason: string | null
  confirmedAt?: string | null
  /** تمام شده و پولی نمانده که برگردد؛ کارتش برداشتنی است */
  canRemove?: boolean
  createdAt: string | null
  orders: AdOrder[]
}

/** یک رزرو با همه‌ی پرداخت‌هایش؛ همین کارت در صفحه‌ی فضا و تاریخچه‌ی مدیر و واحد است («جزئیات ۴»، بندِ ۱۰) */
export function ReservationCard({
  row,
  manager = false,
  withSpace = false,
  removable = false,
}: {
  row: AdReservation
  /** نامِ واحد و تصمیم‌ها فقط برای مدیر است */
  manager?: boolean
  withSpace?: boolean
  /** دکمه‌ی «حذف» ِ کارتِ تمام‌شده؛ در تاریخچه می‌ماند */
  removable?: boolean
}) {
  const { call, isBusy } = useApiAction()
  const place = `جای ${formatNumber(row.placeNo)}`
  const name = manager ? row.unitLabel : (row.spaceName ?? 'فضا')

  const decide = (path: string, success: string, reason?: string) =>
    call(
      path,
      { method: 'POST', body: reason === undefined ? undefined : { reason } },
      { success, invalidate: [queryKeys.adSpaces.all()] },
    )

  async function withReason(action: 'reject' | 'cancel') {
    const reject = action === 'reject'
    const reason = await promptText({
      title: reject ? `رد رسید ${row.unitLabel}` : `لغو رزرو ${row.unitLabel}`,
      text: reject
        ? 'جا برای همه‌ی واحدها آزاد می‌شود و دلیل به این واحد می‌رسد.'
        : 'جا آزاد می‌شود و دلیل به این واحد می‌رسد. اگر پولی گرفته‌اید باید برگردانید.',
      placeholder: 'دلیل',
      confirmLabel: reject ? 'رد رسید' : 'لغو رزرو',
      required: true,
    })
    if (reason === null) return
    await decide(
      `/ad-spaces/reservations/${row.id}/${action}`,
      reject ? 'رسید رد شد.' : 'رزرو لغو شد.',
      reason,
    )
  }

  const removeCard = () =>
    call(
      `/ad-spaces/reservations/${row.id}/card`,
      { method: 'DELETE' },
      {
        confirm: {
          title: `کارت ${row.unitLabel} حذف شود؟`,
          text: 'فقط از این صفحه برداشته می‌شود؛ رزرو و پرداخت‌هایش در تاریخچه می‌ماند.',
          confirmLabel: 'حذف کارت',
          danger: true,
        },
        success: 'کارت حذف شد.',
        invalidate: [queryKeys.adSpaces.all()],
      },
    )

  async function refund(order: AdOrder) {
    const note = await promptText({
      title: `${formatMoney(order.amountRial)} ریال را به ${row.unitLabel} برگردانده‌اید؟`,
      text: 'این‌جا فقط ثبت می‌شود؛ خود پول را باید از بانک برگردانید. توضیح اختیاری است.',
      placeholder: 'شماره پیگیری یا توضیح',
      confirmLabel: 'بله، برگرداندم',
    })
    if (note === null) return
    await decide(`/ad-spaces/orders/${order.id}/refund`, 'برگرداندن مبلغ ثبت شد.', note)
  }

  return (
    <li
      aria-label={`${name}، ${place}`}
      className="flex flex-col gap-3 rounded-2xl p-4 text-small leading-6"
      style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
    >
      <span className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex flex-wrap items-center gap-2">
          <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
            {manager ? [row.unitLabel, row.person].filter(Boolean).join(' · ') : name}
          </strong>
          <ToneBadge label={row.statusLabel} color={row.statusColor} />
          <span>{place}</span>
          {manager && withSpace && <SpaceName row={row} />}
        </span>
        {manager && row.isLive && (
          <span className="flex flex-wrap gap-2">
            {row.status === 'review' && (
              <>
                <ActionButton
                  label="تایید رسید"
                  ariaLabel={`تایید رسید ${row.unitLabel}`}
                  busy={isBusy}
                  icon={<Check size={13} />}
                  onClick={() =>
                    void decide(
                      `/ad-spaces/reservations/${row.id}/approve`,
                      'رسید تایید و جا رزرو شد.',
                    )
                  }
                />
                <ActionButton
                  label="رد رسید"
                  ariaLabel={`رد رسید ${row.unitLabel}`}
                  danger
                  busy={isBusy}
                  icon={<X size={13} />}
                  onClick={() => void withReason('reject')}
                />
              </>
            )}
            {(row.status === 'confirmed' || row.status === 'checking') && (
              <ActionButton
                label="لغو رزرو"
                ariaLabel={`لغو رزرو ${row.unitLabel}`}
                danger
                busy={isBusy}
                icon={<Ban size={13} />}
                onClick={() => void withReason('cancel')}
              />
            )}
          </span>
        )}
        {removable && row.canRemove && (
          <ActionButton
            label="حذف"
            ariaLabel={`حذف کارت ${row.unitLabel}`}
            danger
            busy={isBusy}
            icon={<Trash2 size={13} />}
            onClick={() => void removeCard()}
          />
        )}
      </span>
      <span className="flex flex-wrap gap-x-5 gap-y-1">
        <span className="flex items-center gap-1.5">
          <CalendarDays size={13} />
          {row.startLabel
            ? `${row.startLabel} تا ${row.endLabel} (${formatNumber(row.days)} روز)`
            : `${formatNumber(row.days)} روز، از روز تایید پرداخت`}
        </span>
        <span className="font-semibold" style={{ color: 'var(--text-primary)' }}>
          {formatMoney(row.amountRial)} ریال
        </span>
        {manager && row.phone && (
          <a href={`tel:${row.phone}`} className="flex items-center gap-1.5">
            <Phone size={13} />
            {toPersianDigits(row.phone)}
          </a>
        )}
        <span>نمایش: کل روزهای هفته، تمام‌وقت</span>
        <span>ثبت: {row.createdAt}</span>
        {row.confirmedAt && <span>تایید: {row.confirmedAt}</span>}
      </span>
      {row.title && <p>عنوان تبلیغ: {row.title}</p>}
      {row.note && <p className="whitespace-pre-line">{row.note}</p>}
      {row.closeReason && <p>دلیل: {row.closeReason}</p>}
      {row.orders.length > 0 && (
        <ul aria-label="پرداخت‌ها" className="flex flex-col gap-2">
          {row.orders.map((order) => (
            <OrderRow key={order.id} order={order}>
              {manager && order.refund === 'due' && (
                <ActionButton
                  label="مبلغ را برگرداندم"
                  busy={isBusy}
                  icon={<Undo2 size={13} />}
                  onClick={() => void refund(order)}
                />
              )}
            </OrderRow>
          ))}
        </ul>
      )}
    </li>
  )
}

function SpaceName({ row }: { row: AdReservation }) {
  return row.spaceRemoved ? (
    <span>{row.spaceName} (حذف شده)</span>
  ) : (
    <Link className="name-link" to={`/ad-spaces/${row.spaceId}`}>
      {row.spaceName}
    </Link>
  )
}

function OrderRow({ order, children }: { order: AdOrder; children?: ReactNode }) {
  const Icon = order.method === 'online' ? CreditCard : Receipt
  return (
    <li
      className="flex flex-col gap-2 rounded-xl border p-3"
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      <span className="flex flex-wrap items-center gap-x-4 gap-y-1.5">
        <span
          className="flex items-center gap-1.5 font-semibold"
          style={{ color: 'var(--text-primary)' }}
        >
          <Icon size={14} style={{ color: 'var(--color-brand-500)' }} />
          {order.methodLabel}
        </span>
        <ToneBadge label={order.statusLabel} color={order.statusColor} />
        {order.refund && (
          <ToneBadge
            label={order.refund === 'due' ? 'باید برگردد' : 'برگردانده شد'}
            color={order.refund === 'due' ? 'amber' : 'slate'}
          />
        )}
        <span>{formatMoney(order.amountRial)} ریال</span>
        <span>{order.createdAt}</span>
        {order.trackingCode && (
          <span>
            پیگیری <bdi dir="ltr">{order.trackingCode}</bdi>
          </span>
        )}
        {order.method === 'receipt' && order.paidOn && <span>واریز: {order.paidOn}</span>}
        {children}
      </span>
      {order.description && <p className="whitespace-pre-line">{order.description}</p>}
      {order.reviewNote && <p>{order.reviewNote}</p>}
      {order.refundedAt && (
        <p>{['برگشت در', order.refundedAt, order.refundNote].filter(Boolean).join(' ')}</p>
      )}
      <FileGallery files={order.files} />
    </li>
  )
}
