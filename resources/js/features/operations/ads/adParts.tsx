import { Megaphone } from 'lucide-react'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { fromIso, isoOf, jalaliMonthLength } from '@/shared/lib/jalali'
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
  /** روز و ساعتِ نمایش؛ null یعنی همه‌ی روزها و تمام‌وقت */
  showLabel: string | null
  note: string | null
  statusLabel: string
  statusColor: string
  canEdit: boolean
  cancelReason: string | null
  files?: OwnedFile[]
}

/** قرارداد با حسابش */
export interface AdContract extends AdBooking {
  paidRial: number
  leftRial: number | null
  payments: AdPayment[]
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
  dailyRial: number | null
  monthlyRial: number | null
  isActive: boolean
  status: 'free' | 'reserved' | 'running' | 'out'
  statusLabel: string
  statusColor: string
  usedToday: number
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

/** «۱ از ۳ جا خالی» */
export function roomLabel(space: AdSpace): string {
  const free = space.capacity - space.usedToday
  if (free === 0) return 'امروز پر است'
  return space.capacity === 1
    ? 'امروز خالی است'
    : `امروز ${formatNumber(free)} از ${formatNumber(space.capacity)} جا خالی است`
}

/** بهای یک بازه: ماه‌های کاملِ شمسی با تعرفه‌ی ماهانه و روزهای باقی‌مانده با روزانه (یا یک‌سی‌امِ ماهانه) */
export function quote(
  space: Pick<AdSpace, 'dailyRial' | 'monthlyRial'>,
  startsOn: string,
  endsOn: string,
): number | null {
  if (!startsOn || !endsOn || endsOn < startsOn) return null
  if (space.dailyRial === null && space.monthlyRial === null) return null
  const DAY = 86_400_000
  const days = Math.round((Date.parse(endsOn) - Date.parse(startsOn)) / DAY) + 1
  const daily = space.dailyRial ?? (space.monthlyRial ?? 0) / 30
  if (space.monthlyRial === null) return days * daily
  let months = 0
  let from = startsOn
  for (;;) {
    const next = addMonths(startsOn, months + 1)
    if (Date.parse(next) - DAY > Date.parse(endsOn)) break
    months += 1
    from = next
  }
  const rest = Math.round((Date.parse(endsOn) - Date.parse(from)) / DAY) + 1
  // مبلغ مضربِ ۱۰ ِ ریال می‌ماند؛ چند روزِ اضافه هم از یک ماهِ کامل گران‌تر نمی‌شود
  const extra = Math.min(space.monthlyRial, rest * daily)
  return months * space.monthlyRial + Math.round(extra / 10) * 10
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
export function AdCover({ space, tall = false }: { space: AdSpace; tall?: boolean }) {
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
