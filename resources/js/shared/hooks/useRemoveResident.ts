import { useQueryClient } from '@tanstack/react-query'
import { api } from '@/shared/lib/api'
import { useAction } from './useAction'

/** «حذف کاربر» از مجتمع — یک رفتار برای جدولِ ساکنین و صفحه‌ی «نمای کلی» ِ هر نفر، با تأییدِ دوباره‌ی مدیر. */
export function useRemoveResident() {
  const { run, pendingKey } = useAction()
  const queryClient = useQueryClient()

  const remove = (resident: { id: number; name: string }, onRemoved?: () => void) =>
    run(() => api(`/residents/${resident.id}`, { method: 'DELETE' }), {
      key: resident.id,
      confirm: {
        title: `مطمئنید می‌خواهید ${resident.name} را از مجتمع حذف کنید؟`,
        text: 'داشبورد او در این مجتمع همان لحظه حذف می‌شود. اطلاعات واحد، سابقه و پرداخت‌ها باقی می‌ماند.',
        confirmLabel: 'حذف کاربر',
        danger: true,
      },
      success: `${resident.name} از مجتمع حذف شد.`,
      onDone: () => {
        onRemoved?.()
        // همه‌چیز: جدول، دفترچه، قفلِ ظرفیت و کارت‌های داشبورد
        void queryClient.invalidateQueries()
      },
    })

  return { remove, removing: pendingKey }
}
