import { useCallback } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useNotificationStore } from '@/shared/stores/notificationStore'

/**
 * زنگوله و صفحه‌ها یک صندوق‌اند («جزئیات ۷»، بندِ ۸): پس از خواندن یا حذف در هر کدام، عددِ زنگوله و فهرستِ «اعلان‌ها»، «اطلاعیه‌ها» و
 * رویدادهای سوپر ادمین با هم تازه می‌شوند.
 */
export function useInboxSync(): () => void {
  const client = useQueryClient()

  return useCallback(() => {
    for (const queryKey of [
      queryKeys.notifications.all(),
      queryKeys.announcements.all(),
      queryKeys.platform.all(),
    ]) {
      void client.invalidateQueries({ queryKey })
    }
    void useNotificationStore.getState().refresh()
  }, [client])
}
