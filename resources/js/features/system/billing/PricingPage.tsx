import { useQuery } from '@tanstack/react-query'
import { PageHeader } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { PlanSales } from './PlanSales'
import { PricingForm, type Pricing } from './PricingForm'

/**
 * «تنظیمات حساب» ِ سوپر ادمین (۱۶/۱۲؛ سندِ «ادمین»): قیمتِ هر واحد برای سه پلن در دو نوعِ مجتمع و تخفیفِ شش مدت. زیرش دو
 * ابزارِ پیشین که سند جابه‌جایشان نکرده: روشن و خاموش‌کردنِ فروشِ هر پلن و فعال‌سازیِ دستی.
 */
export function PricingPage() {
  useDocumentTitle('تنظیمات حساب')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.system.pricing(),
    queryFn: ({ signal }) => api<Pricing>('/system/pricing', { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="تنظیمات حساب"
        text="قیمت و تخفیفِ تازه از همان لحظه برای خرید، تمدید، تغییر پلن و افزایش واحد به کار می‌رود. خریدهای ثبت‌شده عوض نمی‌شوند."
      />
      {isLoading && <CardListSkeleton items={3} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {/* نسخه‌ی تازه یعنی عددهای تازه: فرم از نو با همان‌ها ساخته می‌شود */}
      {data && <PricingForm key={data.version} pricing={data} onStale={() => void refetch()} />}
      <PlanSales />
    </div>
  )
}
