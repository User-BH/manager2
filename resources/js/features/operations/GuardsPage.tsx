import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, MessageSquareWarning, Pencil, Plus, Save, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, promptText, toastError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Badge, PhoneLink, ReportModal, ReportsCard, today } from './operationsParts'

interface Guard {
  id: number
  name: string
  phone: string | null
  company: string | null
  title: string | null
  note: string | null
  isActive: boolean
  showPhone?: boolean
}

interface Shift {
  id: number
  guardId: number
  guardName: string
  date: string
  dateLabel: string
  startTime: string
  endTime: string
  post: string | null
  note: string | null
  status: 'scheduled' | 'cancelled'
  cancelReason: string | null
}

interface GuardsResponse {
  guards: Guard[]
  shifts: Shift[]
  can: { manage: boolean; report: boolean }
}

const guardSchema = z.object({
  name: z.string().trim().min(2, 'نام را بنویسید').max(120),
  phone: z.string().max(30).optional(),
  show_phone: z.boolean(),
  company: z.string().max(120).optional(),
  title: z.string().max(120).optional(),
  note: z.string().max(255).optional(),
})

type GuardValues = z.infer<typeof guardSchema>

function GuardForm({
  guard,
  onClose,
  onSaved,
}: {
  guard: Guard | null
  onClose: () => void
  onSaved: () => void
}) {
  const {
    register,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<GuardValues>({
    resolver: zodResolver(guardSchema),
    defaultValues: {
      name: guard?.name ?? '',
      phone: guard?.phone ?? '',
      show_phone: guard?.showPhone ?? true,
      company: guard?.company ?? '',
      title: guard?.title ?? '',
      note: guard?.note ?? '',
    },
  })

  async function onSubmit(values: GuardValues) {
    try {
      const res = await api<{ message: string }>(guard ? `/guards/${guard.id}` : '/guards', {
        method: guard ? 'PUT' : 'POST',
        body: values,
      })
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof GuardValues, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره‌ی نگهبان ممکن نشد.')
    }
  }

  return (
    <Modal open title={guard ? 'ویرایشِ نگهبان' : 'نگهبانِ تازه'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="نام" error={errors.name?.message} {...register('name')} />
        <TextField
          label="شماره‌ی کاری (اختیاری)"
          dir="ltr"
          inputMode="tel"
          error={errors.phone?.message}
          {...register('phone')}
        />
        <label
          className="flex items-center gap-2 text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          <input type="checkbox" {...register('show_phone')} />
          ساکنان این شماره را ببینند
        </label>
        <TextField label="شرکت یا مسئولِ استخدام (اختیاری)" {...register('company')} />
        <TextField label="سمت (اختیاری)" {...register('title')} />
        <TextField label="توضیح (اختیاری)" {...register('note')} />
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره
        </button>
      </form>
    </Modal>
  )
}

const planSchema = z.object({
  from: z.string().min(1, 'تاریخ را انتخاب کنید'),
  to: z.string().min(1, 'تاریخ را انتخاب کنید'),
  start_time: z.string().min(1, 'ساعت را انتخاب کنید'),
  end_time: z.string().min(1, 'ساعت را انتخاب کنید'),
  post: z.string().max(120).optional(),
  note: z.string().max(255).optional(),
})

type PlanValues = z.infer<typeof planSchema>

/**
 * برنامه‌ی شیفتِ یک بازه (سندِ مدیر ۱۹.۲): نتیجه‌ی هر روز جدا می‌آید. تداخل یا تکرار همان روز را رد می‌کند، نه کلِ بازه را.
 * پایانِ پیش از شروع یعنی شیفتِ شب و تا صبحِ روزِ بعد.
 */
function PlanForm({
  guard,
  onClose,
  onSaved,
}: {
  guard: Guard
  onClose: () => void
  onSaved: () => void
}) {
  const [outcome, setOutcome] = useState<{ date: string; ok: boolean; message: string }[] | null>(
    null,
  )
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<PlanValues>({
    resolver: zodResolver(planSchema),
    defaultValues: {
      from: today(),
      to: today(),
      start_time: '08:00',
      end_time: '20:00',
      post: '',
      note: '',
    },
  })
  const from = useWatch({ control, name: 'from' })
  const to = useWatch({ control, name: 'to' })

  async function onSubmit(values: PlanValues) {
    try {
      const res = await api<{
        message: string
        results: { date: string; ok: boolean; message: string }[]
      }>(`/guards/${guard.id}/shifts`, { method: 'POST', body: values })
      onSaved()
      if (res.results.every((r) => r.ok)) {
        toastSuccess(res.message)
        onClose()
      } else {
        setOutcome(res.results.filter((r) => !r.ok))
      }
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof PlanValues, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ثبتِ شیفت ممکن نشد.')
    }
  }

  return (
    <Modal open title={`شیفتِ ${guard.name}`} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <JalaliDatePicker
          label="از تاریخ"
          value={from}
          onChange={(iso) => setValue('from', iso, { shouldValidate: true })}
          error={errors.from?.message}
        />
        <JalaliDatePicker
          label="تا تاریخ"
          value={to}
          onChange={(iso) => setValue('to', iso, { shouldValidate: true })}
          error={errors.to?.message}
        />
        <TextField
          label="ساعتِ شروع"
          type="time"
          dir="ltr"
          error={errors.start_time?.message}
          {...register('start_time')}
        />
        <TextField
          label="ساعتِ پایان"
          type="time"
          dir="ltr"
          error={errors.end_time?.message}
          {...register('end_time')}
        />
        <TextField label="پست (اختیاری)" {...register('post')} />
        <TextField label="توضیح (اختیاری)" {...register('note')} />
        {outcome && (
          <ul className="text-small" role="alert" style={{ color: 'var(--color-danger)' }}>
            {outcome.map((row) => (
              <li key={row.date}>
                {row.date}: {row.message}
              </li>
            ))}
          </ul>
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ثبتِ شیفت‌ها
        </button>
      </form>
    </Modal>
  )
}

const shiftSchema = z.object({
  date: z.string().min(1, 'تاریخ را انتخاب کنید'),
  start_time: z.string().min(1, 'ساعت را انتخاب کنید'),
  end_time: z.string().min(1, 'ساعت را انتخاب کنید'),
  post: z.string().max(120).optional(),
  note: z.string().max(255).optional(),
})

type ShiftValues = z.infer<typeof shiftSchema>

/** تغییرِ یک شیفت: تداخل را سرور رد می‌کند و مقدارِ پیشین در تاریخچه می‌ماند. پایانِ پیش از شروع یعنی شیفتِ شب. */
function ShiftForm({
  shift,
  onClose,
  onSaved,
}: {
  shift: Shift
  onClose: () => void
  onSaved: () => void
}) {
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<ShiftValues>({
    resolver: zodResolver(shiftSchema),
    defaultValues: {
      date: shift.date,
      start_time: shift.startTime,
      end_time: shift.endTime,
      post: shift.post ?? '',
      note: shift.note ?? '',
    },
  })
  const date = useWatch({ control, name: 'date' })

  async function onSubmit(values: ShiftValues) {
    try {
      const res = await api<{ message: string }>(`/guard-shifts/${shift.id}`, {
        method: 'PUT',
        body: { ...values, post: values.post || null, note: values.note || null },
      })
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof ShiftValues, { message: messages[0] })
        }
        return
      }
      alertError(error, 'تغییرِ شیفت ممکن نشد.')
    }
  }

  return (
    <Modal open title={`تغییرِ شیفتِ ${shift.guardName}`} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <JalaliDatePicker
          label="تاریخ"
          value={date}
          onChange={(iso) => setValue('date', iso, { shouldValidate: true })}
          error={errors.date?.message}
        />
        <TextField
          label="ساعتِ شروع"
          type="time"
          dir="ltr"
          error={errors.start_time?.message}
          {...register('start_time')}
        />
        <TextField
          label="ساعتِ پایان"
          type="time"
          dir="ltr"
          error={errors.end_time?.message}
          {...register('end_time')}
        />
        <TextField label="پست (اختیاری)" error={errors.post?.message} {...register('post')} />
        <TextField label="توضیح (اختیاری)" error={errors.note?.message} {...register('note')} />
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره‌ی تغییر
        </button>
      </form>
    </Modal>
  )
}

/** نگهبانی (۱۴/۶؛ سندِ مدیر ۱۹، سندِ واحد ۶۶–۷۰). شیفتِ لغوشده برای ساکن نمی‌آید؛ ثبتِ گزارش حقِ تغییرِ شیفت نمی‌دهد. */
export function GuardsPage() {
  useDocumentTitle('نگهبانی')
  const client = useQueryClient()
  const [form, setForm] = useState<{ guard: Guard | null } | null>(null)
  const [planning, setPlanning] = useState<Guard | null>(null)
  const [editingShift, setEditingShift] = useState<Shift | null>(null)
  const [reporting, setReporting] = useState(false)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.guards(),
    queryFn: ({ signal }) => api<GuardsResponse>('/guards', { signal }),
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.operations.all() })

  async function setActive(guard: Guard, active: boolean) {
    try {
      const res = await api<{ message: string }>(`/guards/${guard.id}/active`, {
        method: 'POST',
        body: { active },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'تغییرِ وضعیت ممکن نشد.')
    }
  }

  async function cancel(shift: Shift) {
    const reason = await promptText({
      title: 'لغوِ شیفت',
      text: 'شیفت از تقویم بیرون می‌رود و سابقه‌اش می‌ماند.',
      placeholder: 'دلیلِ لغو',
      confirmLabel: 'لغو کن',
      required: true,
    })
    if (reason === null) return
    if (reason.trim().length < 3) {
      toastError('دلیل را کامل‌تر بنویسید.')
      return
    }
    try {
      const res = await api<{ message: string }>(`/guard-shifts/${shift.id}/cancel`, {
        method: 'POST',
        body: { reason },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'لغوِ شیفت ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          نگهبانی
        </h1>
        <div className="flex flex-wrap gap-2">
          {data?.can.report && (
            <button
              onClick={() => setReporting(true)}
              className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-body font-semibold"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              <MessageSquareWarning size={15} />
              گزارشِ مشکل
            </button>
          )}
          {data?.can.manage && (
            <button
              onClick={() => setForm({ guard: null })}
              className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              <Plus size={16} />
              نگهبانِ تازه
            </button>
          )}
        </div>
      </header>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <>
          <Card title="نگهبانان">
            {data.guards.length === 0 ? (
              <EmptyState message="نگهبانی ثبت نشده است." />
            ) : (
              <ul className="flex flex-col gap-2">
                {data.guards.map((guard) => (
                  <li
                    key={guard.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3"
                    style={{ backgroundColor: 'var(--surface-sunken)' }}
                  >
                    <div className="min-w-0">
                      <p
                        className="text-body font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {guard.name}
                      </p>
                      <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                        {[guard.title, guard.company, guard.note].filter(Boolean).join(' · ')}
                      </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 text-small">
                      {guard.phone && <PhoneLink phone={guard.phone} />}
                      {!guard.isActive && <Badge label="غیرفعال" />}
                      {data.can.manage && (
                        <>
                          {guard.isActive && (
                            <button
                              type="button"
                              aria-label={`شیفت برای ${guard.name}`}
                              onClick={() => setPlanning(guard)}
                              className="flex items-center gap-1 rounded-lg border px-2.5 py-1 font-semibold"
                              style={{
                                borderColor: 'var(--border-default)',
                                color: 'var(--text-primary)',
                              }}
                            >
                              <Plus size={12} />
                              شیفت
                            </button>
                          )}
                          <button
                            type="button"
                            aria-label={`ویرایش ${guard.name}`}
                            onClick={() => setForm({ guard })}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--text-secondary)' }}
                          >
                            <Pencil size={13} />
                          </button>
                          <button
                            type="button"
                            onClick={() => void setActive(guard, !guard.isActive)}
                            className="rounded-lg border px-2.5 py-1 font-semibold"
                            style={{
                              borderColor: 'var(--border-default)',
                              color: 'var(--text-secondary)',
                            }}
                          >
                            {guard.isActive ? 'غیرفعال کن' : 'فعال کن'}
                          </button>
                        </>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Card>

          <Card title="شیفت‌های امروز و آینده">
            {data.shifts.length === 0 ? (
              <EmptyState message="شیفتی برنامه‌ریزی نشده است." />
            ) : (
              <ul className="flex flex-col gap-2">
                {data.shifts.map((shift) => (
                  <li
                    key={shift.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3 text-small"
                    style={{
                      backgroundColor: 'var(--surface-sunken)',
                      color: 'var(--text-secondary)',
                    }}
                  >
                    <span>
                      <strong style={{ color: 'var(--text-primary)' }}>{shift.guardName}</strong>
                      {' · '}
                      {shift.dateLabel} از {shift.startTime} تا {shift.endTime}
                      {shift.post && ` · ${shift.post}`}
                      {shift.note && ` · ${shift.note}`}
                      {shift.cancelReason && ` · لغو: ${shift.cancelReason}`}
                    </span>
                    {shift.status === 'cancelled' ? (
                      <Badge label="لغوشده" color="rose" />
                    ) : (
                      data.can.manage && (
                        <span className="flex items-center gap-1">
                          <button
                            type="button"
                            aria-label={`تغییر شیفت ${shift.guardName} ${shift.dateLabel}`}
                            onClick={() => setEditingShift(shift)}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--text-secondary)' }}
                          >
                            <Pencil size={13} />
                          </button>
                          <button
                            type="button"
                            aria-label={`لغو شیفت ${shift.guardName} ${shift.dateLabel}`}
                            onClick={() => void cancel(shift)}
                            className="flex h-7 w-7 items-center justify-center rounded-lg"
                            style={{ color: 'var(--color-danger)' }}
                          >
                            <X size={14} />
                          </button>
                        </span>
                      )
                    )}
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </>
      )}

      <ReportsCard type="guard" />

      {form && (
        <GuardForm
          guard={form.guard}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            refresh()
          }}
        />
      )}
      {planning && (
        <PlanForm guard={planning} onClose={() => setPlanning(null)} onSaved={refresh} />
      )}
      {editingShift && (
        <ShiftForm
          key={editingShift.id}
          shift={editingShift}
          onClose={() => setEditingShift(null)}
          onSaved={() => {
            setEditingShift(null)
            refresh()
          }}
        />
      )}
      {reporting && (
        <ReportModal
          type="guard"
          subjectId={null}
          title="گزارشِ مشکلِ نگهبانی"
          onClose={() => setReporting(false)}
        />
      )}
    </div>
  )
}
