import { useQuery } from '@tanstack/react-query'
import { Navigate, useParams } from 'react-router-dom'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAuth } from '@/shared/stores/authStore'
import { SchemaForm } from '@/shared/information/SchemaForm'
import type { SchemaField } from '@/shared/information/formSchema'
import { useInformationSaved } from './useInformationSaved'

interface Response {
  fields: SchemaField[]
  values: Record<string, unknown>
  registeredAt: string | null
  managed: { unitNumber: string; building: string | null }
  people: { name: string; phone: string; relationLabel: string }[]
}

/**
 * «اطلاعاتِ ثبت‌شده» ِ یک واحد برای مدیر (مرحلهٔ ۱۶ · فاز ۵). همان فرمِ ساکن است؛ پس از ثبتِ مدیر، این مقدارها مبنا
 * می‌مانند و نوشته‌ی ساکن عوضشان نمی‌کند. ساکن فرمِ خودش را در «اطلاعات واحد» دارد.
 */
export function UnitInformationPage() {
  const { user } = useAuth()
  return user?.isAdmin ? <RegisteredInformation /> : <Navigate to="/my-unit" replace />
}

function RegisteredInformation() {
  const { unitId } = useParams()
  useDocumentTitle('اطلاعات واحد')
  const saved = useInformationSaved()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.units.information(Number(unitId)),
    queryFn: ({ signal }) => api<Response>(`/units/${unitId}/information`, { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <SchemaForm
      title={`اطلاعات واحد ${toPersianDigits(data.managed.unitNumber)}`}
      description={
        data.registeredAt === null
          ? 'این اطلاعات را مالک یا مستأجر واحد وارد کرده است؛ وقتی ذخیره کنید، اطلاعات شما ملاک قرار می‌گیرد.'
          : undefined
      }
      fields={data.fields}
      values={data.values}
      submitLabel="ثبت اطلاعات واحد"
      onSave={async (body) => {
        const answer = await api<{ message: string }>(`/units/${unitId}/information`, {
          method: 'PUT',
          body,
        })
        await saved()
        return answer
      }}
    >
      <ul className="flex flex-col gap-1.5 text-small" aria-label="مالک و مستأجر فعلی">
        {data.people.length === 0 && (
          <li style={{ color: 'var(--text-tertiary)' }}>هنوز ساکنی برای این واحد ثبت نشده است.</li>
        )}
        {data.people.map((person) => (
          <li key={`${person.name}${person.phone}`} style={{ color: 'var(--text-secondary)' }}>
            {person.relationLabel}: {person.name}
            {person.phone && (
              <>
                {' · '}
                <bdi>{toPersianDigits(person.phone)}</bdi>
              </>
            )}
          </li>
        ))}
      </ul>
    </SchemaForm>
  )
}
