export interface Announcement {
  id: number
  /** اطلاعیه‌ی تیم ساکنا: شناسه‌اش از جدولِ دیگری است و مسیرِ خواندنش جدا */
  fromTeam?: boolean
  title: string
  body: string
  audience: string
  audienceLabel: string
  isPinned: boolean
  isActive: boolean
  isRead: boolean
  publishedAt: string | null
  expiresOn: string | null
  expiresOnLabel: string | null
  isExpired: boolean
  editedAt: string | null
  /** تا سه پیوست */
  files: { id: number; name: string; url: string }[]
  /** نامِ گیرنده‌ها؛ برای «همه» همان عنوانِ مخاطب */
  recipients: string
  unitIds: number[]
  userIds: number[]
}

export interface AnnouncementsResponse {
  data: Announcement[]
  meta: { currentPage: number; lastPage: number; total: number }
  unreadCount: number
  canManage: boolean
  audienceOptions: { value: string; label: string }[]
}
