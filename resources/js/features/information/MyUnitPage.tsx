import { useQuery } from '@tanstack/react-query'
import {
  UnitInformationForm,
  type MyUnitInformation,
} from '@/shared/information/UnitInformationForm'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInformationSaved } from './useInformationSaved'

/**
 * «اطلاعات واحد» ِ مالک یا مستأجر (سندِ «مسکونی - واحد» و «تجاری - واحد»؛ مرحلهٔ ۱۶ · فاز ۵). تا فیلدهای الزامی پر نشوند
 * بقیه‌ی داشبورد بسته است؛ جای پرِ یک واحد هیچ پیامی برای عضو ندارد — مدیر می‌بیند و رفع می‌کند.
 */
export function MyUnitPage() {
  useDocumentTitle('اطلاعات واحد')
  const saved = useInformationSaved()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.myUnit(),
    queryFn: ({ signal }) => api<MyUnitInformation>('/my-unit/information', { signal }),
  })
  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <UnitInformationForm
      data={data}
      onSave={async (body) => {
        const answer = await api<{ message: string }>('/my-unit/information', {
          method: 'PUT',
          body,
        })
        await saved()
        return answer
      }}
    />
  )
}
