import { useQuery } from '@tanstack/react-query'
import {
  ComplexInformationForm,
  type ComplexInformation,
} from '@/shared/information/ComplexInformationForm'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInformationSaved } from './useInformationSaved'

/**
 * «اطلاعات مجتمع» (سندِ «مسکونی - مدیر» و «تجاری - مدیر»، بندِ ۱.۳؛ مرحلهٔ ۱۶ · فاز ۵). فرم از نوعِ مجتمع می‌آید؛ نوع و
 * تعدادِ واحد نوشتنی نیستند: نوع از خرید و تعداد از «تنظیمات اشتراک».
 */
export function ComplexInformationPage() {
  useDocumentTitle('اطلاعات مجتمع')
  const saved = useInformationSaved()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.complexInformation.current(),
    queryFn: ({ signal }) => api<ComplexInformation>('/complex/information', { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <div className="flex flex-col gap-5">
      <ComplexInformationForm
        data={data}
        onSave={async (body) => {
          const answer = await api<{ message: string }>('/complex/information', {
            method: 'PUT',
            body,
          })
          await saved()
          return answer
        }}
      />
    </div>
  )
}
