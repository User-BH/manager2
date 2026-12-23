import { Megaphone } from 'lucide-react'
import type { OwnedFile } from '../communityParts'

export interface AdBooking {
  id: number
  brand: string
  contactName: string | null
  contactPhone: string
  amountRial: number | null
  startsOn: string
  endsOn: string
  startLabel: string
  endLabel: string
  days: number
  note: string | null
  statusLabel: string
  statusColor: string
  canEdit: boolean
  cancelReason: string | null
  files?: OwnedFile[]
}

export interface AdSpace {
  id: number
  name: string
  location: string | null
  description: string | null
  monthlyRial: number | null
  isActive: boolean
  status: 'free' | 'reserved' | 'running' | 'out'
  statusLabel: string
  statusColor: string
  cover: string | null
  files: OwnedFile[]
  booking: AdBooking | null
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
