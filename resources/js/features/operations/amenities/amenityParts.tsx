import {
  Baby,
  Bath,
  BedDouble,
  BookOpen,
  CarFront,
  Clapperboard,
  Dumbbell,
  Flame,
  PartyPopper,
  Presentation,
  Sparkles,
  Sunset,
  Trees,
  Volleyball,
  WashingMachine,
  Waves,
  type LucideIcon,
} from 'lucide-react'
import type { OwnedFile, Week } from '../communityParts'

export interface Amenity {
  id: number
  name: string
  kind: string
  kindLabel: string
  description: string | null
  location: string | null
  cover: string | null
  files: OwnedFile[]
  schedule: Week
  days: string[]
  slotMinutes: number
  gapMinutes: number
  capacity: number
  slotsPerDay: number
  limitDays: number | null
  limitPeriod: number | null
  advanceDays: number
  cancelHours: number
  externalUrl: string | null
  isActive: boolean
  upcomingCount?: number
}

export interface AmenitiesResponse {
  data: Amenity[]
  can: { manage: boolean }
  kinds: { value: string; label: string }[]
}

export interface Booking {
  id: number
  amenity: string
  date: string
  weekday: string
  time: string
  status: 'booked' | 'done' | 'cancelled'
  statusLabel: string
  reason: string | null
  canCancel: boolean
}

export const BOOKING_TONE = { booked: 'emerald', done: 'slate', cancelled: 'rose' } as const

/** رنگِ هر نوع در `app.css` است: `.scene-*` */
const ART: Record<string, LucideIcon> = {
  pool: Waves,
  sauna: Bath,
  gym: Dumbbell,
  hall: PartyPopper,
  roof: Sunset,
  bbq: Flame,
  meeting: Presentation,
  playground: Baby,
  sports: Volleyball,
  parking: CarFront,
  cinema: Clapperboard,
  library: BookOpen,
  guest: BedDouble,
  laundry: WashingMachine,
  garden: Trees,
  other: Sparkles,
}

/**
 * تصویرِ مشاع. «اگر مدیر عکس نگذارد باید برای هر مشاع نسبت به متنش از قبل عکسی جذاب وجود داشته باشد و خودِ سیستم آن را
 * بگذارد»: نوع از نام حدس زده می‌شود (`AmenityKind::guess`) و هر نوع منظره‌ی خودش را دارد — رسم‌شده، نه عکسِ دیگران.
 */
export function AmenityCover({ amenity, tall = false }: { amenity: Amenity; tall?: boolean }) {
  const frame = `relative block w-full overflow-hidden ${tall ? 'h-56' : 'h-40'}`
  if (amenity.cover) {
    return (
      <span className={frame}>
        <img
          src={amenity.cover}
          alt={amenity.name}
          width={640}
          height={360}
          loading="lazy"
          className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
        />
      </span>
    )
  }

  const kind = amenity.kind in ART ? amenity.kind : 'other'
  const Icon = ART[kind]
  return (
    <span
      className={`scene scene-${kind} ${frame}`}
      role="img"
      aria-label={amenity.kindLabel}
      data-default-cover={amenity.kind}
    >
      <svg
        aria-hidden
        viewBox="0 0 400 200"
        preserveAspectRatio="xMidYMax slice"
        className="absolute inset-0 h-full w-full"
      >
        <circle cx="330" cy="46" r="26" fill="#fff" opacity=".22" />
        <circle cx="330" cy="46" r="44" fill="#fff" opacity=".08" />
        <path d="M0 150 Q60 112 130 142 T270 134 T400 146 V200 H0Z" fill="#fff" opacity=".1" />
        <path d="M0 172 Q80 142 170 166 T330 160 T400 170 V200 H0Z" fill="#fff" opacity=".14" />
      </svg>
      <Icon
        aria-hidden
        size={tall ? 92 : 68}
        strokeWidth={1.4}
        className="absolute inset-0 m-auto text-white transition-transform duration-500 group-hover:scale-110"
      />
    </span>
  )
}
