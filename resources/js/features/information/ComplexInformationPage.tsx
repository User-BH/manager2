import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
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
  information: { typeLabel: string }
  completion: { missing: string[] }
  derived: {
    buildings: number
    units: number
    owners: number
    tenants: number
    occupiedUnits: number
    vacantUnits: number
    managers: string[]
  }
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
    ['واحد خریداری‌شده', data.unitsPurchased === null ? '—' : formatNumber(data.unitsPurchased)],
    ['واحد ثبت‌شده', formatNumber(d.units)],
    ['واحد پر', formatNumber(d.occupiedUnits)],
    ['مالک', formatNumber(d.owners)],
    ['مستأجر', formatNumber(d.tenants)],
  ]

  return (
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
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        {facts.map(([label, value]) => (
          <div
            key={label}
            className="rounded-xl px-3 py-2"
            style={{ backgroundColor: 'var(--surface-sunken)' }}
          >
            <dt className="text-xs" style={{ color: 'var(--text-tertiary)' }}>
              {label}
            </dt>
            <dd className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
              {value}
            </dd>
          </div>
        ))}
      </dl>
      <Link
        to="/account"
        className="self-start text-xs font-semibold underline"
        style={{ color: 'var(--color-brand-500)' }}
      >
        ویرایش تعداد واحد در «تنظیمات اشتراک»
      </Link>
    </SchemaForm>
  )
}
