import { api } from '@/shared/lib/api'
import { useAuthStore } from '@/shared/stores/authStore'

/** صدا تنبل می‌آید و نیامدنش (آفلاین) چیزی را نمی‌شکند */
function chime(play: (sound: typeof import('@/shared/lib/chime')) => void): void {
  void import('@/shared/lib/chime').then(play).catch(() => undefined)
}

/** هر عددی که از سرور می‌آید از این‌جا می‌گذرد تا زنگِ اعلان همان را بشنود */
export function heard(count: number): void {
  const user = useAuthStore.getState().user
  if (!user) return
  chime((sound) => sound.hear(user.id, count, user.notificationSound !== false))
}

/** قطع و وصلِ صدای اعلان روی حساب: سایت، اپ و همه‌ی داشبوردهای همین کاربر. پاسخِ وصل‌کردن یک زنگِ نمونه است. */
export async function setNotificationSound(enabled: boolean): Promise<string> {
  const { message } = await api<{ message: string }>('/notifications/sound', {
    method: 'PUT',
    body: { enabled },
  })
  const { user, setUser } = useAuthStore.getState()
  if (user) setUser({ ...user, notificationSound: enabled })
  if (enabled) chime((sound) => void sound.ring())
  return message
}
