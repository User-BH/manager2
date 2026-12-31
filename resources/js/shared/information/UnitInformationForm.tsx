import { useMemo } from 'react'
import { toPersianDigits } from '@/shared/lib/format'
import { SchemaForm } from './SchemaForm'
import type { SchemaField } from './formSchema'

export interface MyUnitInformation {
  identity: {
    digits: string
    suffix: string
    number: string | null
    relation: string | null
    assigned: boolean
  }
  fields: SchemaField[]
  values: Record<string, unknown>
  savedAt: string | null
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

/** بی `onSave` همان فرم فقط خوانده می‌شود («نمای کلی» ِ واحد در پنلِ سوپر ادمین) */
export function UnitInformationForm({
  data,
  onSave,
}: {
  data: MyUnitInformation
  onSave?: (body: Record<string, unknown>) => Promise<{ message: string }>
}) {
  const { identity } = data
  const locked = identity.assigned || !onSave
  const fields = useMemo(() => [...identityFields(locked), ...data.fields], [locked, data.fields])

  return (
    <SchemaForm
      title="اطلاعات واحد"
      description={
        onSave && data.completion.missing.length > 0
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
      onSave={onSave}
      readOnly={!onSave}
    />
  )
}
