import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import type { Rating } from './communityParts'
import { FilePicker, today } from './operationsParts'

export interface Guard extends Rating {
  id: number
  name: string
  phone: string | null
  company: string | null
  title: string | null
  note: string | null
  isActive: boolean
  photoUrl: string | null
  showPhone?: boolean
}

export interface Shift {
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

export interface GuardsResponse {
  guards: Guard[]
  shifts: Shift[]
  can: { manage: boolean; rate: boolean; report: boolean }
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

export function GuardForm({
  guard,
  onClose,
  onSaved,
}: {
  guard: Guard | null
  onClose: () => void
  onSaved: () => void
}) {
  const [photo, setPhoto] = useState<File | null>(null)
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
    // چندبخشی به‌خاطرِ تصویر؛ برای همین ویرایش هم POST است
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) =>
      form.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : (value ?? '')),
    )
    if (photo) form.append('photo', photo)
    try {
      const res = await api<{ message: string }>(guard ? `/guards/${guard.id}` : '/guards', {
        method: 'POST',
        body: form,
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
    <Modal open title={guard ? 'ویرایشِ نگهبان' : 'ایجاد نگهبان'} onClose={onClose}>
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
        <FilePicker
          file={photo}
          onChange={setPhoto}
          label={guard?.photoUrl ? 'عوض‌کردنِ تصویر' : 'تصویر نگهبان (اختیاری)'}
        />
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
export function PlanForm({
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
export function ShiftForm({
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
