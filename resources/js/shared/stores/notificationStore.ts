import { useEffect } from 'react'
import { create } from 'zustand'
import { api } from '@/shared/lib/api'
import { heard } from '@/shared/lib/notificationSound'
import { useAuthStore } from './authStore'
import type { NotificationItem, NotificationsResponse } from '@/shared/types'

/**
 * وضعیت زنگوله‌ی هدر با zustand.
 *
 * دو مصرف‌کننده باید یک عدد ببینند: خود زنگوله و صفحه‌ی اطلاعیه‌ها. با store‌ی
 * مشترک، خوانده‌شدنِ یک اطلاعیه بلافاصله شمارنده را همه‌جا کم می‌کند.
 *
 * markRead/markAllRead خوش‌بینانه‌اند: عدد بلافاصله کم می‌شود و اگر درخواست
 * شکست بخورد، بازخوانیِ بی‌صدا مقدارِ درستِ سرور را برمی‌گرداند.
 */

interface Counts {
  unreadCount: number
  pendingInvitations?: number
}

/** شمارنده‌های پاسخِ «خوانده شد» — نشانِ آدمک فقط وقتی سرور گفت عوض می‌شود */
function counts(response: Counts): Partial<NotificationState> {
  heard(response.unreadCount)
  return response.pendingInvitations === undefined
    ? { unreadCount: response.unreadCount }
    : { unreadCount: response.unreadCount, pendingInvitations: response.pendingInvitations }
}

/** هر چند وقت یک‌بار شمارنده دوباره خوانده شود. */
const POLL_MS = 60_000

/** تبِ پنهان برای صدای اعلان کندتر می‌پرسد و پس از نیم ساعت می‌خوابد، تا خروجِ خودکارِ نشستِ بی‌کار سرِ جایش بماند */
const HIDDEN_POLL_MS = 180_000
const HIDDEN_LIMIT_MS = 30 * 60_000

interface NotificationState {
  unreadCount: number
  /**
   * نشانِ آدمک: دعوت‌ها و درخواست‌های بی‌پاسخ، از همان پاسخ‌های زنگوله — تا دعوتِ تازه بی بارگذاریِ دوباره دیده شود. null یعنی هنوز پاسخی نیامده (آدمک تا آن وقت عددِ /me را نشان می‌دهد).
   */
  pendingInvitations: number | null
  items: NotificationItem[]
  isLoading: boolean
  /** `background`: پرسشِ تبِ پنهان — کاربر «آنلاین» شمرده نمی‌شود */
  refresh: (background?: boolean) => Promise<void>
  /** اطلاعیه‌ی همگانی — صفحه‌ی اطلاعیه‌ها هم از همین استفاده می‌کند. */
  markAnnouncementRead: (id: number) => Promise<void>
  /** اعلانِ شخصی (نتیجه‌ی بررسیِ رسید و مانندش). */
  markPersonalRead: (id: string) => Promise<void>
  /** دیسپچرِ زنگوله: بر اساس گونه‌ی آیتم یکی از دو تای بالا را صدا می‌زند. */
  markRead: (item: NotificationItem) => Promise<void>
  markAllRead: () => Promise<void>
}

export const useNotificationStore = create<NotificationState>((set, get) => ({
  unreadCount: 0,
  pendingInvitations: null,
  items: [],
  isLoading: true,

  refresh: async (background = false) => {
    // عضوِ غیرفعال و مجتمعِ تعلیق‌شده اعلان ندارند (`DashboardLock::CLOSED_WHEN_DISABLED`)؛ درخواستِ بی‌ثمر نمی‌رود
    const lock = useAuthStore.getState().user?.lock?.code
    if (lock === 'disabled' || lock === 'suspended') {
      set({ unreadCount: 0, items: [], isLoading: false })
      return
    }
    try {
      const response = await api<NotificationsResponse>(
        background ? '/notifications?limit=3&background=1' : '/notifications?limit=3',
      )
      heard(response.unreadCount)
      set({
        unreadCount: response.unreadCount,
        pendingInvitations: response.pendingInvitations ?? null,
        items: response.items,
        isLoading: false,
      })
    } catch {
      // خطای شبکه نباید هدر را بشکند؛ شمارنده همان مقدار قبلی می‌ماند
      set({ isLoading: false })
    }
  },

  /*
   * دو گونه‌ی اعلان دو مسیرِ متفاوت دارند، چون وضعیتِ خواندنشان جای متفاوتی
   * ذخیره می‌شود: اطلاعیه‌ی همگانی در `announcement_reads` و اعلانِ شخصی در
   * ستونِ `read_at` خودش. عمداً دو تابعِ جدا و نه یکی با شرطِ درونی، تا
   * فراخوانی‌کننده مجبور باشد بداند با کدام سروکار دارد.
   *
   * هر دو خوش‌بینانه‌اند: شمارنده فوری کم می‌شود و اگر درخواست شکست بخورد،
   * بازخوانیِ بی‌صدا مقدارِ درستِ سرور را برمی‌گرداند.
   */
  markAnnouncementRead: async (id) => {
    set((state) => ({
      items: state.items.map((row) =>
        row.kind === 'announcement' && row.announcementId === id ? { ...row, isRead: true } : row,
      ),
      unreadCount: Math.max(0, state.unreadCount - 1),
    }))

    try {
      const response = await api<Counts>(`/notifications/${id}/read`, {
        method: 'POST',
      })
      set(counts(response))
    } catch {
      void get().refresh()
    }
  },

  markPersonalRead: async (id) => {
    set((state) => ({
      items: state.items.map((row) => (row.id === `n:${id}` ? { ...row, isRead: true } : row)),
      unreadCount: Math.max(0, state.unreadCount - 1),
    }))

    try {
      const response = await api<Counts>(`/notifications/personal/${id}/read`, {
        method: 'POST',
      })
      set(counts(response))
    } catch {
      void get().refresh()
    }
  },

  markRead: async (item) => {
    // سطرِ تجمیعیِ پیام‌رسان شناسه ندارد؛ در خودِ پیام‌رسان خوانده می‌شود
    if (item.kind === 'messenger') return
    if (item.kind === 'announcement') {
      // `announcementId` همیشه برای اطلاعیه‌ها می‌آید؛ `id` پیشونددار است
      await get().markAnnouncementRead(item.announcementId!)
      return
    }

    // اطلاعیه‌ی تیم ساکنا (۱۴/۸) و رویدادِ سامانه مسیرِ خودشان را دارند؛ شمارنده را پاسخِ سرور می‌سازد
    if (item.kind === 'platform' || item.kind === 'event') {
      const id = item.id.slice(2)
      await api(
        item.kind === 'event' ? `/system/events/${id}/read` : `/notifications/platform/${id}/read`,
        { method: 'POST' },
      ).catch(() => null)
      return get().refresh()
    }

    await get().markPersonalRead(item.id.replace(/^n:/, ''))
  },

  markAllRead: async () => {
    set((state) => ({
      items: state.items.map((item) => ({ ...item, isRead: true })),
      unreadCount: 0,
    }))

    try {
      const response = await api<Counts>('/notifications/read-all', {
        method: 'POST',
      })
      set(counts(response))
    } catch {
      void get().refresh()
    }
  },
}))

/*
 * راه‌اندازی: اولین خواندن + نظرسنجیِ دوره‌ای. این ماژول فقط داخل داشبورد
 * import می‌شود، پس polling هم فقط همان‌جا زنده است. تبِ پنهان سه برابر کندتر
 * و فقط تا نیم ساعت می‌پرسد (صدای اعلان)؛ با صدای خاموش هیچ.
 */
let bootstrapped = false
function bootstrapNotifications(): void {
  if (bootstrapped || typeof window === 'undefined') return
  bootstrapped = true

  void useNotificationStore.getState().refresh()
  let hiddenAt = 0
  let askedAt = Date.now()
  window.setInterval(() => {
    const now = Date.now()
    const hidden = document.visibilityState !== 'visible'
    if (hidden) {
      const silent = useAuthStore.getState().user?.notificationSound === false
      hiddenAt ||= now
      if (silent || now - hiddenAt > HIDDEN_LIMIT_MS || now - askedAt < HIDDEN_POLL_MS) return
    } else hiddenAt = 0
    askedAt = now
    void useNotificationStore.getState().refresh(hidden)
  }, POLL_MS)

  /*
   * ⚠️ بازگشت به تب و وصل‌شدنِ دوباره (مرحلهٔ ۵ · فاز ۶ · بندِ ۵۳).
   *
   * polling در تبِ پنهان کند است؛ ولی پس از بازگشت تا شصت ثانیه عددِ
   * کهنه نشان داده می‌شد — همان لحظه‌ای که کاربر آمده ببیند چه خبر است.
   * همین‌طور پس از قطعیِ اینترنت.
   */
  const refreshIfVisible = () => {
    if (document.visibilityState === 'visible') void useNotificationStore.getState().refresh()
  }
  document.addEventListener('visibilitychange', refreshIfVisible)
  window.addEventListener('online', refreshIfVisible)
}

/** رابطِ سازگار با نسخه‌ی قبلی؛ راه‌اندازی را یک‌بار انجام می‌دهد. */
export function useNotifications() {
  useEffect(() => bootstrapNotifications(), [])
  return useNotificationStore()
}
