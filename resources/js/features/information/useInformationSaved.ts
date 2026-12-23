import { useQueryClient } from '@tanstack/react-query'
import { useAuthStore } from '@/shared/stores/authStore'

/**
 * پس از ذخیره‌ی اطلاعات: قفلِ داشبورد و منو از `/me` ‌اند، پس حساب هم تازه می‌شود — وگرنه بخش‌های بازشده تا بارگذاریِ
 * دوباره‌ی صفحه بلورین می‌ماندند.
 */
export function useInformationSaved(): () => Promise<void> {
  const client = useQueryClient()
  const refresh = useAuthStore((state) => state.refresh)

  return async () => {
    await Promise.all([client.invalidateQueries(), refresh()])
  }
}
