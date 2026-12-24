import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { MessageSquare, MessageSquareOff, Pencil, ToggleLeft, ToggleRight } from 'lucide-react'
import { PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { SelectField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { SchemaForm } from './SchemaForm'
import type { SchemaField } from './formSchema'

type Relation = 'owner' | 'tenant'
type Tab = Relation | 'registered'

interface Source {
  name: string
  phone: string | null
  savedAt: string | null
  values: Record<string, unknown> | null
}

interface Overview {
  resident: { id: number; name: string; phone: string; isActive: boolean; canMessage: boolean }
  unit: { id: number; number: string } | null
  waitingFor: string | null
  relation: Relation | null
  fields: SchemaField[]
  sources: Record<Relation, Source | null>
  registered: { at: string; values: Record<string, unknown> } | null
  units: { id: number; unit_number: string }[]
}

const TABS: { value: Tab; label: string }[] = [
  { value: 'owner', label: 'اطلاعات مالک' },
  { value: 'tenant', label: 'اطلاعات مستأجر' },
  { value: 'registered', label: 'اطلاعات ثبت شده' },
]

/**
 * «نمای کلی» ِ یک ساکن (مرحلهٔ ۱۶ · فاز ۶): همان فرمِ «اطلاعات واحد»، که با سه دکمه میانِ نوشته‌ی مالک، نوشته‌ی مستأجر و
 * ثبت‌شده‌ی مدیر عوض می‌شود. «ثبت» همیشه ثبت‌شده‌ی مدیر را می‌نویسد، از هر کدام که شروع کرده باشد.
 */
export function ResidentOverviewPage() {
  const { residentId } = useParams()
  const id = Number(residentId)
  useDocumentTitle('نمای کلی ساکن')
  const queryClient = useQueryClient()
  const { run, pendingKey } = useAction()
  const [chosen, setChosen] = useState<Tab | null>(null)
  const [moving, setMoving] = useState(false)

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
  const fallback: Tab =
    registered !== null ? 'registered' : (data.relation ?? (sources.owner ? 'owner' : 'tenant'))
  const tab = chosen !== null && valuesOf(chosen) !== null ? chosen : fallback
  const values = valuesOf(tab)
  const source = tab === 'registered' ? null : sources[tab]
  const number = unit?.number ?? data.waitingFor

  const toggle = (path: string, success: string) =>
    run(() => api(`/residents/${id}/${path}`, { method: 'PATCH' }), {
      key: path,
      success,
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
            <bdi>{toPersianDigits(resident.phone)}</bdi>
            {data.relation && ` · ${data.relation === 'owner' ? 'مالک' : 'مستأجر'}`}
            {number && ` · واحد ${toPersianDigits(number)}`}
            {!resident.isActive && ' · غیرفعال'}
          </>
        }
      />

      <div className="flex flex-wrap gap-2">
        <button
          type="button"
          onClick={() => setMoving(true)}
          className={action}
          style={actionStyle}
        >
          <Pencil size={14} />
          تغییر واحد یا نسبت
        </button>
        <button
          type="button"
          disabled={pendingKey !== null}
          onClick={() =>
            void toggle(
              'toggle-active',
              resident.isActive ? 'دسترسی او به این مجتمع بسته شد.' : 'دسترسی او باز شد.',
            )
          }
          className={action}
          style={actionStyle}
        >
          {resident.isActive ? <ToggleRight size={15} /> : <ToggleLeft size={15} />}
          {resident.isActive ? 'غیرفعال کردن' : 'فعال کردن'}
        </button>
        <button
          type="button"
          disabled={pendingKey !== null}
          onClick={() =>
            void toggle(
              'toggle-messaging',
              resident.canMessage ? 'ارسال پیام بسته شد.' : 'ارسال پیام آزاد شد.',
            )
          }
          className={action}
          style={actionStyle}
        >
          {resident.canMessage ? <MessageSquareOff size={14} /> : <MessageSquare size={14} />}
          {resident.canMessage ? 'بستن ارسال پیام' : 'آزاد کردن ارسال پیام'}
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
          است یا از تعداد واحدهای خریداری‌شده بیشتر می‌شود. با «تغییر واحد یا نسبت» جای درستش را
          تعیین کنید یا او را از «ساکنین» حذف کنید؛ تا آن وقت اطلاعاتش ثبت‌شدنی نیست.
        </p>
      )}

      <div role="group" aria-label="سرچشمه‌ی فرم" className="grid gap-2 sm:grid-cols-3">
        {TABS.map(({ value, label }) => (
          <button
            key={value}
            type="button"
            aria-pressed={tab === value && values !== null}
            disabled={valuesOf(value) === null}
            onClick={() => setChosen(value)}
            className="rounded-xl border px-4 py-3 text-small font-bold disabled:opacity-45"
            style={
              tab === value && values !== null
                ? {
                    backgroundColor: 'var(--color-brand-500)',
                    borderColor: 'var(--color-brand-500)',
                    color: 'white',
                  }
                : { borderColor: 'var(--border-default)', color: 'var(--text-primary)' }
            }
          >
            {label}
          </button>
        ))}
      </div>

      {values === null ? (
        <p
          className="rounded-3xl border px-4 py-12 text-center text-body"
          style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
        >
          {resident.name} هنوز فرم «اطلاعات واحد» را پر نکرده است.
        </p>
      ) : (
        <SchemaForm
          // هر سرچشمه فرمِ خودش را از نو می‌سازد؛ ویرایشِ ذخیره‌نشده‌ی یکی به دیگری نمی‌رود
          key={`${tab}-${registered?.at ?? ''}-${source?.savedAt ?? ''}`}
          title={number ? `واحد ${toPersianDigits(number)}` : 'اطلاعات واحد'}
          description={
            source
              ? `نوشته‌ی ${source.name}${source.savedAt ? ` در ${source.savedAt}` : ''}. اگر «ثبت» را بزنید، همین اطلاعات به نام شما ثبت می‌شود.`
              : `ثبت‌شده‌ی شما در ${registered?.at ?? ''}؛ حتی اگر ساکنان عوض شوند هم باقی می‌ماند.`
          }
          fields={data.fields}
          values={values}
          submitLabel="ثبت"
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
      )}

      <Modal open={moving} title="تغییر واحد یا نسبت" onClose={() => setMoving(false)}>
        <MoveForm
          unitId={unit?.id ?? null}
          relation={data.relation ?? 'owner'}
          units={data.units}
          busy={pendingKey !== null}
          onSave={(body) =>
            run(() => api(`/residents/${id}`, { method: 'PUT', body }), {
              success: 'واحد و نسبت ثبت شد.',
              errorFallback: 'تغییر ممکن نشد.',
              onDone: () => {
                setMoving(false)
                setChosen(null)
                // قفلِ ظرفیت هم شاید همین حالا باز شده باشد
                void queryClient.invalidateQueries()
              },
            })
          }
        />
      </Modal>
    </div>
  )
}

const moveSchema = z.object({
  unit_id: z.string().min(1, 'واحد را انتخاب کنید').transform(Number),
  role: z.enum(['owner', 'tenant']),
})

function MoveForm({
  unitId,
  relation,
  units,
  busy,
  onSave,
}: {
  unitId: number | null
  relation: Relation
  units: Overview['units']
  busy: boolean
  onSave: (body: z.output<typeof moveSchema>) => unknown
}) {
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm({
    resolver: zodResolver(moveSchema),
    defaultValues: { unit_id: unitId === null ? '' : String(unitId), role: relation },
  })

  return (
    <form
      onSubmit={handleSubmit(async (values) => {
        await onSave(values)
      })}
      className="flex flex-col gap-4"
    >
      <SelectField
        label="واحد"
        placeholder="انتخاب کنید"
        options={units.map((unit) => ({
          value: String(unit.id),
          label: `واحد ${toPersianDigits(unit.unit_number)}`,
        }))}
        error={errors.unit_id?.message}
        {...register('unit_id')}
      />
      <SelectField
        label="نسبت"
        options={[
          { value: 'owner', label: 'مالک' },
          { value: 'tenant', label: 'مستأجر' },
        ]}
        error={errors.role?.message}
        {...register('role')}
      />
      <button
        type="submit"
        disabled={busy}
        className="rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        ثبت
      </button>
    </form>
  )
}
