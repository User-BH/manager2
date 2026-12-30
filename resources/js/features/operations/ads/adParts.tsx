import { History, Megaphone } from 'lucide-react'
import { Link } from 'react-router-dom'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { fromIso, isoOf, jalaliMonthLength } from '@/shared/lib/jalali'
import { useAuth } from '@/shared/stores/authStore'
import type { OwnedFile } from '../communityParts'

export interface AdPayment {
  id: number
  amountRial: number
  date: string
  note: string | null
  voidReason: string | null
}

export interface AdBooking {
  id: number
  brand: string
  contractNo: string | null
  contactName: string | null
  contactPhone: string
  amountRial: number | null
  startsOn: string
  endsOn: string
  startLabel: string
  endLabel: string
  days: number
  showWeekdays: number[] | null
  showFrom: string | null
  showTo: string | null
  /** «کل روزهای هفته» یا نامِ روزها */
  showDays: string
  /** «تمام‌وقت» یا «ساعت ۱۰:۰۰ تا ۲۲:۰۰» */
  showHours: string
  note: string | null
  statusLabel: string
  statusColor: string
  canEdit: boolean
  /** از رزروِ یک واحد ساخته شده و فقط با همان رزرو عوض می‌شود */
  fromUnit?: boolean
  cancelReason: string | null
  cancelledAt?: string | null
  createdAt?: string | null
  /** لغو شده یا روزِ آخرش گذشته */
  isOver?: boolean
  /** کارتش از صفحه برداشته شده و فقط در تاریخچه است */
  cardRemoved?: boolean
  files?: OwnedFile[]
}

/** قرارداد با حسابش */
export interface AdContract extends AdBooking {
  paidRial: number
  leftRial: number | null
  payments: AdPayment[]
}

/** یک جای تبلیغِ واحدها و وضعیتِ همین لحظه‌اش */
export interface Place {
  no: number
  state: 'free' | 'busy' | 'taken' | 'mine'
  untilLabel: string | null
}

export interface AdSpace {
  id: number
  name: string
  kind: string
  kindLabel: string
  code: string | null
  location: string | null
  floor: string | null
  widthCm: number | null
  heightCm: number | null
  isLit: boolean
  description: string | null
  /** چند تبلیغ همزمان جا می‌شود */
  capacity: number
  /** چند جا از ظرفیت مالِ واحدهای مجتمع است؛ بقیه مالِ بیرون */
  unitPlaces: number
  priceRial: number | null
  periodDays: number | null
  unitLimit: number
  places?: Place[]
  /** رسیدهای منتظرِ تأیید */
  waiting?: number
  /** روزانه و ماهانه را سرور از همان قیمت حساب می‌کند */
  dailyRial: number | null
  monthlyRial: number | null
  isActive: boolean
  status: 'free' | 'reserved' | 'running' | 'out'
  statusLabel: string
  statusColor: string
  usedToday: number
  /** جای خالیِ همین امروز، جدا برای واحدها و برای بیرون */
  unitFree: number
  outsideFree: number
  outsideFreeFromLabel: string | null
  freeFrom: string | null
  freeFromLabel: string | null
  /** درصدِ فروخته‌ی سی روزِ پیش رو، و روزهای خالی‌مانده‌اش */
  sold30: number
  freeDays30: number
  cover: string | null
  files: OwnedFile[]
  booking: AdBooking | null
}

export interface AdSpacesResponse {
  data: AdSpace[]
  kinds: { value: string; label: string }[]
}

/** «۳ × ۱٫۵ متر» */
export function sizeLabel(space: Pick<AdSpace, 'widthCm' | 'heightCm'>): string | null {
  const metres = (cm: number) => toPersianDigits(String(cm / 100)).replace('.', '٫')
  if (space.widthCm && space.heightCm)
    return `${metres(space.widthCm)} × ${metres(space.heightCm)} متر`
  if (space.widthCm) return `عرض ${metres(space.widthCm)} متر`
  return space.heightCm ? `ارتفاع ${metres(space.heightCm)} متر` : null
}

/** جاهایی که مالِ شرکت‌ها و افرادِ بیرون است؛ قراردادِ بیرونی فقط همین‌ها را پر می‌کند */
export const outsidePlaces = (space: Pick<AdSpace, 'capacity' | 'unitPlaces'>) =>
  Math.max(0, space.capacity - space.unitPlaces)

/** «۱ از ۳ جا خالی» */
export function roomLabel(space: AdSpace): string {
  const rooms = space.capacity
  const free = Math.max(0, rooms - space.usedToday)
  if (free === 0) return 'امروز پر است'
  return rooms === 1
    ? 'امروز خالی است'
    : `امروز ${formatNumber(free)} از ${formatNumber(rooms)} جا خالی است`
}

/** چرا همین حالا نمی‌شود قرارداد بست؛ `null` یعنی می‌شود */
export function contractBlock(space: AdSpace): string | null {
  if (!space.isActive) return 'فضا غیرفعال است؛ اول آن را فعال کنید.'
  if (outsidePlaces(space) === 0) return 'همه‌ی جاهای این فضا برای واحدهای مجتمع است.'
  if (space.priceRial === null) return 'قیمت این فضا نوشته نشده است؛ آن را از «ویرایش» بنویسید.'
  if (space.outsideFree > 0) return null
  return space.outsideFreeFromLabel
    ? `فضا پر است و از ${space.outsideFreeFromLabel} خالی می‌شود.`
    : 'فضا پر است و هنوز جای خالی ندارد.'
}

/** متنِ تأییدِ حذفِ یک فضا */
export const removal = (space: Pick<AdSpace, 'name'>) => ({
  title: `«${space.name}» حذف شود؟`,
  text: 'قراردادها و رزروهای جاری و آینده‌اش لغو می‌شوند. اگر واحدی پول داده باشد، در تاریخچه «باید برگردد» می‌ماند.',
  confirmLabel: 'حذف کن',
  danger: true,
})

/** بهای چند روزِ یک جا از قیمتِ آن، گرد به ده ریال؛ همان `AdTariff::for` ِ سرور */
export function tariff(space: Pick<AdSpace, 'priceRial' | 'periodDays'>, days: number) {
  if (space.priceRial === null || !space.periodDays) return null
  return Math.round((space.priceRial * days) / space.periodDays / 10) * 10
}

/**
 * مبلغِ یک بازه از تعرفه: هر ماهِ کاملِ شمسی ۳۰ روز، و روزهای مانده تا سقفِ یک ماه. فقط برای نمایش؛ مبلغ را سرور با همین حساب
 * می‌نویسد (`AdTariff::amount`).
 */
export function quote(
  space: Pick<AdSpace, 'priceRial' | 'periodDays'>,
  startsOn: string,
  endsOn: string,
): number | null {
  if (!startsOn || !endsOn || endsOn < startsOn) return null
  const DAY = 86_400_000
  const days = Math.round((Date.parse(endsOn) - Date.parse(startsOn)) / DAY) + 1
  if (days === space.periodDays) return space.priceRial
  let months = 0
  let from = startsOn
  for (;;) {
    const next = addMonths(startsOn, months + 1)
    if (Date.parse(next) - DAY > Date.parse(endsOn)) break
    months += 1
    from = next
  }
  const rest = Math.max(0, Math.round((Date.parse(endsOn) - Date.parse(from)) / DAY) + 1)
  return tariff(space, months * 30 + Math.min(30, rest))
}

/** همان روز در چند ماهِ شمسیِ بعد */
export function addMonths(iso: string, months: number): string {
  const { jy, jm, jd } = fromIso(iso)
  const index = jm - 1 + months
  const year = jy + Math.floor(index / 12)
  const month = (index % 12) + 1
  return isoOf(year, month, Math.min(jd, jalaliMonthLength(year, month)))
}

/** تصویرِ فضا؛ بی تصویر یک تابلوی رسم‌شده با نامِ برندِ جاری */
export function AdCover({
  space,
  tall = false,
}: {
  space: Pick<AdSpace, 'id' | 'name' | 'cover'> & Partial<Pick<AdSpace, 'booking'>>
  tall?: boolean
}) {
  const frame = `relative block w-full overflow-hidden ${tall ? 'h-56' : 'h-40'}`
  if (space.cover) {
    return (
      <span className={frame}>
        <img
          src={space.cover}
          alt={space.name}
          width={640}
          height={360}
          loading="lazy"
          className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
        />
      </span>
    )
  }
  return (
    <span
      className={`scene scene-board-${(space.id % 5) + 1} ${frame}`}
      role="img"
      aria-label={space.name}
    >
      <svg
        aria-hidden
        viewBox="0 0 400 200"
        preserveAspectRatio="xMidYMid meet"
        className="absolute inset-0 h-full w-full"
      >
        <path d="M130 150h10v50h-10zM260 150h10v50h-10z" fill="#fff" opacity=".25" />
        <rect x="80" y="36" width="240" height="116" rx="10" fill="#fff" opacity=".16" />
        <rect x="90" y="46" width="220" height="96" rx="6" fill="#fff" opacity=".12" />
      </svg>
      <span className="absolute inset-x-0 top-1/2 mx-auto flex max-w-[50%] -translate-y-1/2 flex-col items-center gap-1 text-white">
        <Megaphone aria-hidden size={tall ? 44 : 32} strokeWidth={1.5} />
        <strong className="max-w-full truncate text-small">
          {space.booking?.brand ?? 'جای تبلیغ شما'}
        </strong>
      </span>
    </span>
  )
}

/** دکمه‌های فیلترِ یک‌انتخابی */
export function Chips({
  label,
  options,
  value,
  onChange,
}: {
  label: string
  options: { value: string; label: string }[]
  value: string
  onChange: (value: string) => void
}) {
  return (
    <div role="group" aria-label={label} className="flex flex-wrap gap-2 text-small">
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          aria-pressed={value === option.value}
          onClick={() => onChange(option.value)}
          className="min-h-9 rounded-full px-4 py-1.5 font-semibold"
          style={{
            backgroundColor:
              value === option.value ? 'var(--color-brand-500)' : 'var(--surface-sunken)',
            color: value === option.value ? 'white' : 'var(--text-secondary)',
          }}
        >
          {option.label}
        </button>
      ))}
    </div>
  )
}

export const useIsManager = () => {
  const { user } = useAuth()
  return user?.role === 'complex_admin' || user?.role === 'super_admin'
}

export function HistoryLink() {
  return (
    <Link
      to="/ad-spaces/history"
      className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
      style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
    >
      <History size={15} />
      تاریخچه
    </Link>
  )
}

export function Spec({ label, value }: { label: string; value: string | false | null }) {
  if (!value) return null
  return (
    <div className="flex gap-1.5">
      <dt>{label}:</dt>
      <dd className="font-semibold" style={{ color: 'var(--text-primary)' }}>
        {value}
      </dd>
    </div>
  )
}
