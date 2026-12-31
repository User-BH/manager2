import { Lock } from 'lucide-react'
import { formatNumber } from '@/shared/lib/format'
import { SchemaForm } from './SchemaForm'
import type { SchemaField } from './formSchema'

export interface ComplexInformation {
  fields: SchemaField[]
  values: Record<string, unknown>
  unitsPurchased: number | null
  information: { name: string; typeLabel: string }
  completion: { missing: string[] }
  derived: { units: number; owners: number; tenants: number }
}

/** بی `onSave` همان فرم فقط خوانده می‌شود («نمای کلی» ِ مجتمع در پنلِ سوپر ادمین) */
export function ComplexInformationForm({
  data,
  onSave,
}: {
  data: ComplexInformation
  onSave?: (body: Record<string, unknown>) => Promise<{ message: string }>
}) {
  const d = data.derived
  const facts: [string, string][] = [
    ['نوع مجتمع', data.information.typeLabel],
    ['تعداد واحد', formatNumber(data.unitsPurchased ?? d.units)],
    ['تعداد مالک', formatNumber(d.owners)],
    ['تعداد مستأجر', formatNumber(d.tenants)],
  ]

  return (
    <SchemaForm
      title="اطلاعات مجتمع"
      description={
        onSave && data.completion.missing.length > 0
          ? 'تا فیلدهای الزامی را پر نکنید، فقط «نمای کلی» داشبورد در دسترس است.'
          : undefined
      }
      fields={data.fields}
      values={data.values}
      submitLabel="ذخیره اطلاعات مجتمع"
      onSave={onSave}
      readOnly={!onSave}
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
        {onSave && (
          <p
            className="flex items-center gap-1.5 text-small"
            style={{ color: 'var(--text-tertiary)' }}
          >
            <Lock size={13} className="shrink-0" />
            این چهار مورد خودکار پر می‌شوند و اینجا ویرایش نمی‌شوند.
          </p>
        )}
      </section>
    </SchemaForm>
  )
}
