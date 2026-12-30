import type { ReactNode } from 'react'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import type { ConversationSummary, ConversationType } from './types'

/**
 * نشان‌های پیام‌رسان («جزئیات ۶»، بندِ ۲).
 *
 * درون‌خطی، نه از lucide: آیکونِ تازه چانکِ مشترکِ آیکون‌ها را که صفحه‌ی پشتیبانی هم بار می‌کند بزرگ می‌کرد
 * (`bundleBudget`)؛ این‌ها فقط در چانکِ تنبلِ پیام‌رسان‌اند.
 */
function Glyph({
  size,
  children,
  filled,
}: {
  size: number
  children: ReactNode
  filled?: boolean
}) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill={filled ? 'currentColor' : 'none'}
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      {children}
    </svg>
  )
}

type IconProps = { size?: number }

export const BookmarkIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size} filled>
    <path d="M7 3h10a1.5 1.5 0 0 1 1.5 1.5V21L12 16.5 5.5 21V4.5A1.5 1.5 0 0 1 7 3Z" />
  </Glyph>
)

/** مجتمع: دو ساختمان کنارِ هم */
export const ComplexIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size}>
    <path d="M4 21V5.5A1.5 1.5 0 0 1 5.5 4h7A1.5 1.5 0 0 1 14 5.5V21" />
    <path d="M14 10h4.5A1.5 1.5 0 0 1 20 11.5V21M2.5 21h19" />
    <path d="M7.5 8h3M7.5 12h3M17 14h.01M17 17.5h.01M7.5 21v-4h3v4" />
  </Glyph>
)

/** گروه: سه نفر */
export const GroupIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size}>
    <circle cx="12" cy="8.5" r="3" />
    <path d="M6.5 19.5c0-3 2.5-5 5.5-5s5.5 2 5.5 5" />
    <path d="M5.5 11.5a2.2 2.2 0 1 1 .8-4.2M2.5 17c0-1.8 1-3.2 2.7-3.8M18.5 11.5a2.2 2.2 0 1 0-.8-4.2M21.5 17c0-1.8-1-3.2-2.7-3.8" />
  </Glyph>
)

export const PersonIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size} filled>
    <circle cx="12" cy="8" r="4" />
    <path d="M4.5 20.5c0-4 3.3-6.5 7.5-6.5s7.5 2.5 7.5 6.5Z" />
  </Glyph>
)

/** مدیریت: کسی با نشانِ تأیید */
export const ManagementIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size}>
    <circle cx="10" cy="7.5" r="3.5" />
    <path d="M3.5 20c0-3.7 2.8-6 6.5-6 .9 0 1.7.1 2.4.4" />
    <path d="m18 12.5 3.5 1.3v2.4c0 2.2-1.4 3.9-3.5 4.8-2.1-.9-3.5-2.6-3.5-4.8v-2.4Z" />
    <path d="m16.7 16.7 1 1 1.7-1.9" />
  </Glyph>
)

export const ArchiveIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size}>
    <path d="M3.5 4.5h17v4h-17zM5 8.5V19a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8.5M10 12.5h4" />
  </Glyph>
)

export const DotsIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size} filled>
    <circle cx="12" cy="5" r="1.2" />
    <circle cx="12" cy="12" r="1.2" />
    <circle cx="12" cy="19" r="1.2" />
  </Glyph>
)

export const PlayIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size} filled>
    <path d="M8 5.5v13l10.5-6.5Z" />
  </Glyph>
)

export const PauseIcon = ({ size = 20 }: IconProps) => (
  <Glyph size={size} filled>
    <path d="M7.5 5.5h2.5v13H7.5zM14 5.5h2.5v13H14z" />
  </Glyph>
)

export const FullscreenIcon = ({ size = 18 }: IconProps) => (
  <Glyph size={size}>
    <path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" />
  </Glyph>
)

export const PollIcon = ({ size = 18 }: IconProps) => (
  <Glyph size={size}>
    <path d="M4 6h9M4 12h16M4 18h6" strokeWidth="3" />
  </Glyph>
)

/** پیکانِ «هدایت»، قرینه‌ی «پاسخ» مثلِ تلگرام */
export const ForwardIcon = ({ size = 14 }: { size?: number | string }) => (
  <Glyph size={Number(size)}>
    <path d="m15 17 5-5-5-5" />
    <path d="M4 18v-2a4 4 0 0 1 4-4h12" />
  </Glyph>
)

const KIND: Record<ConversationType, { tone: string; Icon: (props: IconProps) => ReactNode }> = {
  channel: { tone: 'brand', Icon: ComplexIcon },
  group: { tone: 'accent', Icon: GroupIcon },
  saved: { tone: 'info', Icon: BookmarkIcon },
  user: { tone: 'warning', Icon: PersonIcon },
  pair: { tone: 'warning', Icon: PersonIcon },
  direct: { tone: 'warning', Icon: PersonIcon },
  unit: { tone: 'neutral', Icon: ArchiveIcon },
}

/**
 * نشانِ یک گفت‌وگو: عکسِ خودِ فرد اگر دارد، وگرنه نشانِ نوعِ گفت‌وگو. «مدیریت ساختمان» از دیدِ ساکن نشانِ خودش را دارد،
 * چون یک نقش است نه یک نفر.
 */
export function ChatAvatar({
  conversation,
  isAdmin,
  size = 44,
}: {
  conversation: Pick<ConversationSummary, 'type' | 'title' | 'avatarUrl'>
  isAdmin: boolean
  size?: number
}) {
  if (conversation.avatarUrl) {
    return <UserAvatar name={conversation.title} url={conversation.avatarUrl} size={size} />
  }

  const { tone, Icon } =
    conversation.type === 'user' && !isAdmin
      ? { tone: 'success', Icon: ManagementIcon }
      : KIND[conversation.type]

  return (
    <span
      className="flex shrink-0 items-center justify-center rounded-full"
      style={{
        width: size,
        height: size,
        backgroundColor: `var(--tone-${tone}-bg)`,
        color: `var(--tone-${tone}-fg)`,
      }}
      aria-hidden="true"
    >
      <Icon size={Math.round(size * 0.52)} />
    </span>
  )
}
