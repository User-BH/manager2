import { useQuery } from '@tanstack/react-query'
import { Lock } from 'lucide-react'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useInformationSaved } from './useInformationSaved'
import { SchemaForm } from './SchemaForm'
import type { SchemaField } from './formSchema'

interface Response {
  fields: SchemaField[]
  values: Record<string, unknown>
  unitsPurchased: number | null
  information: { name: string; typeLabel: string }
  completion: { missing: string[] }
  derived: { units: number; owners: number; tenants: number }
}

/**
 * «اطلاعات مجتمع» (سندِ «مسکونی - مدیر» و «تجاری - مدیر»، بندِ ۱.۳؛ مرحلهٔ ۱۶ · فاز ۵). فرم از نوعِ مجتمع می‌آید؛ نوع و
 * تعدادِ واحد نوشتنی نیستند: نوع از خرید و تعداد از «تنظیمات اشتراک».
 */
export function ComplexInformationPage() {
  useDocumentTitle('اطلاعات مجتمع')
  const saved = useInformationSaved()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.complexInformation.current(),
    queryFn: ({ signal }) => api<Response>('/complex/information', { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const d = data.derived
  const facts: [string, string][] = [
    ['نوع مجتمع', data.information.typeLabel],
    ['تعداد واحد', formatNumber(data.unitsPurchased ?? d.units)],
    ['تعداد مالک', formatNumber(d.owners)],
    ['تعداد مستأجر', formatNumber(d.tenants)],
  ]

  return (
    <div className="flex flex-col gap-5">
      <SchemaForm
        title="اطلاعات مجتمع"
        description={
          data.completion.missing.length > 0
            ? 'تا فیلدهای الزامی را پر نکنید، فقط «نمای کلی» داشبورد در دسترس است.'
            : undefined
        }
        fields={data.fields}
        values={data.values}
        submitLabel="ذخیره اطلاعات مجتمع"
        onSave={async (body) => {
          const answer = await api<{ message: string }>('/complex/information', {
            method: 'PUT',
            body,
          })
          await saved()
          return answer
        }}
      >
        <section aria-label="اطلاعات خودکار مجتمع" className="flex flex-col gap-2">
          <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {facts.map(([label, value]) => (
              <div key={label} className="auto-fact rounded-xl px-3 py-2.5">
                <dt className="text-xs" style={{ color: 'var(--text-secondary)' }}>
                  {label}
                </dt>
                <dd className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
                  {value}
                </dd>
              </div>
            ))}
          </dl>
          <p
            className="flex items-center gap-1.5 text-small"
            style={{ color: 'var(--text-tertiary)' }}
          >
            <Lock size={13} className="shrink-0" />
            این چهار مورد خودکار پر می‌شوند و اینجا ویرایش نمی‌شوند.
          </p>
        </section>
      </SchemaForm>
    </div>
  )
}
