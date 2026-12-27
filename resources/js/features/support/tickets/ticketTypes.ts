/** شکلِ پاسخِ تیکت (۱۴/۴) — همان `App\Services\Support\TicketPresenter` */

export interface Option {
  value: string
  label: string
}

export interface TicketSummary {
  id: number
  number: string
  title: string
  topic: string
  topicLabel: string
  status: string
  statusLabel: string
  /** رنگِ نشان از سرور (`TicketStatus::color`) — همان واژگانِ `StatusBadge` */
  statusColor: string
  createdAt: string
  lastActivityAt: string | null
  repliesCount: number
  /** فقط برای مالک */
  hasUnreadReply?: boolean
  /** خلاصه‌ی آخرین پیام، فقط در فهرستِ مالک (۱۵/۶) */
  lastMessage?: { fromStaff: boolean; preview: string } | null
  /** فقط برای تیمِ پشتیبانی */
  isUnseen?: boolean
  priority?: string
  priorityLabel?: string
  sender?: { id: number; name: string; phone: string | null } | null
  complex?: string | null
  assignee?: { id: number; name: string } | null
  lastStaffReplyAt?: string | null
}

export interface TicketMessage {
  id: number
  kind: 'reply' | 'note' | 'event'
  internal: boolean
  fromStaff: boolean
  author: string
  body: string | null
  event: string | null
  files: { name: string; url: string; image: boolean; sizeKb: number | null }[]
  /** پیامِ خودم را طرفِ مقابل باز کرده است */
  seen: boolean
  createdAt: string
  day: string
  time: string
}

export interface PageMeta {
  currentPage: number
  lastPage: number
  total: number
}
