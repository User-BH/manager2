import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Lock, Trash2 } from 'lucide-react'
import { PageHeader } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { useRemoveResident } from '@/shared/hooks/useRemoveResident'
import { SchemaForm } from '@/shared/information/SchemaForm'
import type { SchemaField } from '@/shared/information/formSchema'

type Relation = 'owner' | 'tenant'
type Tab = Relation | 'registered'

interface Source {
  name: string
  phone: string | null
  savedAt: string | null
  values: Record<string, unknown> | null
}

interface Overview {
  resident: { id: number; name: string; phone: string | null; isActive: boolean }
  unit: { id: number; number: string } | null
  waitingFor: string | null
  relation: Relation | null
  fields: SchemaField[]
  sources: Record<Relation, Source | null>
  registered: { at: string; values: Record<string, unknown> } | null
}

const TABS: { value: Tab; label: string }[] = [
  { value: 'owner', label: 'اطلاعات مالک' },
  { value: 'tenant', label: 'اطلاعات مستأجر' },
  { value: 'registered', label: 'اطلاعات ثبت شده' },
]

/** زیرِ هر دکمه: نوشته‌ی چه کسی می‌آید، یا چرا چیزی نیست. سرچشمه‌ها با شماره و حرفِ واحد به هم وصل‌اند (سرور). */
function sourceNote(tab: Tab, { sources, registered }: Overview, number: string | null): string {
  if (tab === 'registered') return registered ? registered.at : 'هنوز ثبت نکرده‌اید'
  const source = sources[tab]
  if (source) return source.values ? source.name : `${source.name} هنوز فرمش را پر نکرده`
  return `${number ? `واحد ${toPersianDigits(number)}` : 'این واحد'} ${tab === 'owner' ? 'مالک' : 'مستأجر'} ندارد`
}

/**
 * «نمای کلی» ِ یک ساکن (۱۶/۶؛ «جزئیات ۱»، بندِ ۱۲): فرمِ «اطلاعات واحد» همیشه هست و خالی باز می‌شود — جز نام، شماره‌ی واحد
 * و نسبت که خودکارند. سه دکمه آن را با نوشته‌ی مالک، نوشته‌ی مستأجر یا ثبت‌شده‌ی مدیر پر می‌کنند. «ثبت» همیشه ثبت‌شده‌ی
 * مدیر را می‌نویسد و نوشته‌ی خودِ ساکن در داشبوردش عوض نمی‌شود.
 */
export function ResidentOverviewPage() {
  const { residentId } = useParams()
  const id = Number(residentId)
  useDocumentTitle('نمای کلی عضو')
  const queryClient = useQueryClient()
  const { run, pendingKey } = useAction()
  const [chosen, setChosen] = useState<Tab | null>(null)
  const navigate = useNavigate()
  const { remove, removing } = useRemoveResident()

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.residents.overview(id),
    queryFn: ({ signal }) => api<Overview>(`/residents/${id}/overview`, { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const { resident, unit, sources, registered } = data
  const valuesOf = (tab: Tab) =>
    tab === 'registered' ? (registered?.values ?? null) : (sources[tab]?.values ?? null)
  const tab = chosen !== null && valuesOf(chosen) !== null ? chosen : null
  const source = tab === null || tab === 'registered' ? null : sources[tab]
  const number = unit?.number ?? data.waitingFor

  const relation = data.relation && (data.relation === 'owner' ? 'مالک' : 'مستأجر')
  const auto: SchemaField[] = [
    { name: 'auto_name', label: 'نام و نام خانوادگی' },
    { name: 'auto_unit', label: 'شماره واحد' },
    { name: 'auto_relation', label: 'مالک یا مستأجر' },
  ].map((field) => ({ ...field, kind: 'text', required: true, readOnly: true, group: 'خودکار' }))
  const autoValues = {
    auto_name: resident.name,
    auto_unit: number ? toPersianDigits(number) : 'ننوشته',
    auto_relation: relation ?? 'ننوشته',
  }

  const toggleActive = () =>
    run(() => api(`/residents/${id}/toggle-active`, { method: 'PATCH' }), {
      key: 'toggle',
      confirm: resident.isActive
        ? {
            title: `داشبورد ${resident.name} در این مجتمع غیرفعال شود؟`,
            text: 'عضویتش می‌ماند، ولی همه‌ی بخش‌های داشبوردش جز پشتیبانی بسته می‌شود. هر وقت بخواهید دوباره فعالش کنید.',
            confirmLabel: 'غیرفعال کردن کاربر',
          }
        : undefined,
      success: resident.isActive ? 'کاربر غیرفعال شد.' : 'کاربر دوباره فعال شد.',
      invalidate: [queryKeys.residents.all()],
    })

  const action =
    'flex items-center gap-1.5 rounded-lg border px-3 py-2 text-small font-semibold disabled:opacity-60'
  const actionStyle = { borderColor: 'var(--border-default)', color: 'var(--text-primary)' }

  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-5">
      <PageHeader
        title={resident.name}
        back="/residents"
        text={
          <>
            {/* حسابِ بی شماره «null» نشان نمی‌دهد */}
            {[
              resident.phone && toPersianDigits(resident.phone),
              relation,
              number && `واحد ${toPersianDigits(number)}`,
              !resident.isActive && 'غیرفعال',
            ]
              .filter(Boolean)
              .join(' · ')}
          </>
        }
      />

      <div className="flex flex-wrap gap-2">
        <button
          type="button"
          disabled={pendingKey !== null}
          onClick={() => void toggleActive()}
          className={action}
          style={actionStyle}
        >
          {resident.isActive ? <Lock size={15} /> : <Check size={15} />}
          {resident.isActive ? 'غیرفعال کردن کاربر' : 'فعال کردن کاربر'}
        </button>
        <button
          type="button"
          disabled={removing !== null}
          onClick={() =>
            void remove({ id, name: resident.name }, () => void navigate('/residents'))
          }
          className={action}
          style={{
            borderColor: 'color-mix(in srgb, var(--color-danger) 35%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <Trash2 size={15} />
          حذف کاربر
        </button>
      </div>

      {data.waitingFor && (
        <p
          role="note"
          className="rounded-2xl border p-4 text-small leading-7"
          style={{
            borderColor: 'color-mix(in srgb, var(--color-danger) 35%, transparent)',
            color: 'var(--text-primary)',
          }}
        >
          این فرد شماره‌ی واحد {toPersianDigits(data.waitingFor)} را نوشته، ولی جای او در آن واحد پر
          است یا از تعداد واحدهای خریداری‌شده بیشتر می‌شود. از او بخواهید شماره یا نسبتش را در
          «اطلاعات واحد» اصلاح کند، تعداد واحد را از «تنظیمات اشتراک» بیشتر کنید یا او را حذف کنید؛
          تا آن وقت این فرم ثبت نمی‌شود.
        </p>
      )}

      <div role="group" aria-label="سرچشمه‌ی فرم" className="grid gap-2 sm:grid-cols-3">
        {TABS.map(({ value, label }) => (
          <button
            key={value}
            type="button"
            aria-pressed={tab === value}
            disabled={valuesOf(value) === null}
            onClick={() => setChosen(value)}
            className="rounded-xl border px-4 py-3 text-small font-bold disabled:opacity-45"
            style={
              tab === value
                ? {
                    backgroundColor: 'var(--color-brand-500)',
                    borderColor: 'var(--color-brand-500)',
                    color: 'white',
                  }
                : { borderColor: 'var(--border-default)', color: 'var(--text-primary)' }
            }
          >
            {label}
            <span className="mt-0.5 block text-tiny font-normal opacity-80">
              {sourceNote(value, data, number)}
            </span>
          </button>
        ))}
      </div>

      <SchemaForm
        // هر سرچشمه فرمِ خودش را از نو می‌سازد؛ ویرایشِ ذخیره‌نشده‌ی یکی به دیگری نمی‌رود
        key={`${tab ?? 'empty'}-${registered?.at ?? ''}-${source?.savedAt ?? ''}`}
        title={number ? `واحد ${toPersianDigits(number)}` : 'اطلاعات واحد'}
        description={
          source
            ? `نوشته‌ی ${source.name}${source.savedAt ? ` در ${source.savedAt}` : ''}. اگر ثبتش کنید، فقط برای شما ذخیره می‌شود و فرم خود عضو عوض نمی‌شود.`
            : tab === 'registered'
              ? `ثبت‌شده‌ی شما در ${registered?.at ?? ''}؛ حتی اگر مالک یا مستأجر عوض شود هم باقی می‌ماند.`
              : 'فرم را خودتان پر کنید، یا با دکمه‌های بالا از نوشته‌ی مالک یا مستأجر شروع کنید.'
        }
        fields={[...auto, ...data.fields]}
        values={{ ...(tab ? valuesOf(tab) : {}), ...autoValues }}
        submitLabel="ثبت اطلاعات واحد"
        onSave={async (body) => {
          if (!unit) throw new Error('unit')
          const answer = await api<{ message: string }>(`/units/${unit.id}/information`, {
            method: 'PUT',
            body,
          })
          setChosen('registered')
          await queryClient.invalidateQueries({ queryKey: queryKeys.residents.all() })
          return answer
        }}
        disabled={unit === null}
      />
    </div>
  )
}
