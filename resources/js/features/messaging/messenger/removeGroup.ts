import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { messageActions } from './messageActions'

/** حذفِ کاملِ گروهی که مدیر ساخته، از فهرست یا از «اطلاعات گروه»؛ true یعنی حذف شد */
export async function removeGroup(id: number, title: string): Promise<boolean> {
  const ok = await confirmAction({
    title: `حذف گروه «${title}»`,
    text: 'گروه با همه‌ی پیام‌ها، نظرسنجی‌ها و فایل‌هایش برای همه‌ی اعضا حذف می‌شود و برنمی‌گردد.',
    confirmLabel: 'حذف گروه',
    danger: true,
  })
  if (!ok) return false
  try {
    await messageActions.dissolve(id)
    toastSuccess('گروه حذف شد.')
    return true
  } catch (error) {
    alertError(error, 'حذف گروه انجام نشد.')
    return false
  }
}
