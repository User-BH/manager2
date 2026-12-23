import { useDocumentTitle } from '@/shared/hooks'
import { SecurityCard } from './SecurityCard'

/**
 * نشست‌ها، دستگاه‌ها و تاریخچه‌ی ورود در صفحه‌ی خودش (مرحلهٔ ۱۶ · فاز ۴): سند در «اطلاعات کاربری» جز سه بخش نمی‌پذیرد، ولی
 * کسی که هشدارِ «ورود از دستگاهِ تازه» می‌گیرد باید بتواند همان لحظه بقیه را خارج کند. راهش همان اعلان است؛ در هیچ منویی
 * آیتمی ندارد.
 */
export function SecurityPage() {
  useDocumentTitle('نشست‌ها و دستگاه‌ها')

  return (
    <div className="mx-auto max-w-3xl">
      <SecurityCard />
    </div>
  )
}
