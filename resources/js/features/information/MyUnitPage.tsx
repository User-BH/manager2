import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { SchemaForm } from './SchemaForm'
import type { SchemaField } from './formSchema'
import { useInformationSaved } from './useInformationSaved'

interface Response {
  identity: {
    digits: string
    suffix: string
    number: string | null
    relation: string | null
    assigned: boolean
  }
  fields: SchemaField[]
  values: Record<string, unknown>
  completion: { missing: string[] }
}

const GROUP = 'واحد شما'

/** شماره با دو ورودی (عدد + حرف) تا «۱۲ ب» و «12B» دو چیز نشوند؛ فقط شماره‌ی آزادی که در این دو نمی‌گنجد («QR-1») قفل است */
function identityFields(assigned: boolean): SchemaField[] {
  const readOnly = assigned
  return [
    ...(assigned
      ? [{ name: 'unit_number', label: 'شماره واحد', kind: 'text' as const }]
      : [
          {
            name: 'unit_digits',
            label: 'شماره واحد (عدد)',
            kind: 'text' as const,
            pattern: '^[0-9]{1,6}$',
            patternMessage: 'فقط عدد، تا شش رقم.',
            chars: '0-9۰-۹٠-٩',
            max: 6,
          },
          {
            name: 'unit_suffix',
            label: 'حرف واحد (اگر دارد)',
            kind: 'text' as const,
            pattern: '^\\p{L}{1,8}$',
            patternMessage: 'فقط حرف، تا هشت حرف.',
            chars: '\\p{L}',
            max: 8,
            hint: 'مثلاً ب، A یا شرقی',
            beside: true,
          },
        ]),
    {
      name: 'relation',
      label: 'مالک هستید یا مستأجر؟',
      kind: 'select' as const,
      options: [
        { value: 'owner', label: 'مالک' },
        { value: 'tenant', label: 'مستأجر' },
      ],
    },
  ].map((field) => ({ ...field, group: GROUP, required: !('beside' in field), readOnly }))
}

/**
 * «اطلاعات واحد» ِ مالک یا مستأجر (سندِ «مسکونی - واحد» و «تجاری - واحد»؛ مرحلهٔ ۱۶ · فاز ۵). تا فیلدهای الزامی پر نشوند
 * بقیه‌ی داشبورد بسته است؛ جای پرِ یک واحد هیچ پیامی برای عضو ندارد — مدیر می‌بیند و رفع می‌کند.
 */
export function MyUnitPage() {
  useDocumentTitle('اطلاعات واحد')
  const saved = useInformationSaved()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.myUnit(),
    queryFn: ({ signal }) => api<Response>('/my-unit/information', { signal }),
  })
  const fields = useMemo(
    () => (data ? [...identityFields(data.identity.assigned), ...data.fields] : []),
    [data],
  )

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const { identity } = data
  return (
    <SchemaForm
      title="اطلاعات واحد"
      description={
        data.completion.missing.length > 0
          ? 'بعد از پر کردن فیلدهای الزامی، بقیه‌ی بخش‌های داشبورد باز می‌شوند.'
          : undefined
      }
      fields={fields}
      values={{
        ...data.values,
        unit_digits: identity.digits,
        unit_suffix: identity.suffix,
        unit_number: toPersianDigits(identity.number ?? ''),
        relation: identity.relation,
      }}
      submitLabel="ذخیره اطلاعات واحد"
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
