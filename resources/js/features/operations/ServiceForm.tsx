import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { WEEKDAYS, type Rating } from './communityParts'
import { FilePicker, today } from './operationsParts'

export interface Service extends Rating {
  id: number
  title: string
  category: string
  categoryOther: string | null
  categoryLabel: string
  description: string | null
  providerCompany: string | null
  contactName: string | null
  contactPhone: string | null
  location: string | null
  startTime: string
  durationMinutes: number | null
  repeat: string
  repeatLabel: string
  weekdays: number[] | null
  everyDays: number | null
  startDate: string
  endDate: string | null
  status: 'active' | 'paused' | 'ended'
  statusLabel: string
  next: string | null
  hasAttachment: boolean
  hasImage: boolean
  adminNote?: string | null
  estimatedCost?: number | null
  contractEndsOn?: string | null
  expensesTotal?: number
}

export interface ServicesResponse {
  data: Service[]
  can: { manage: boolean; rate: boolean }
  categories: { value: string; label: string }[]
  currency: string
  canLinkExpense: boolean
}

const schema = z
  .object({
    title: z.string().trim().min(2, 'عنوان را بنویسید').max(120),
    category: z.string().min(1, 'نوع را انتخاب کنید'),
    category_other: z.string().max(60).optional(),
    repeat: z.string(),
    every_days: z.string().optional(),
    start_date: z.string().min(1, 'تاریخِ شروع را انتخاب کنید'),
    end_date: z.string().optional(),
    start_time: z.string().min(1, 'ساعت را انتخاب کنید'),
    duration_minutes: z.string().optional(),
    provider_company: z.string().max(120).optional(),
    contact_name: z.string().max(120).optional(),
    contact_phone: z.string().max(30).optional(),
    location: z.string().max(120).optional(),
    description: z.string().max(1000).optional(),
    admin_note: z.string().max(500).optional(),
    estimated_cost: z.string().optional(),
  })
  .refine((v) => v.category !== 'other' || Boolean(v.category_other?.trim()), {
    path: ['category_other'],
    message: 'نوع سرویس را بنویسید',
  })

type Values = z.infer<typeof schema>

/** ثبت و ویرایشِ سرویس؛ برنامه هزینه نمی‌سازد و تصویر با بارگذاریِ دوباره عوض می‌شود */
export function ServiceForm({
  service,
  categories,
  onClose,
  onSaved,
}: {
  service: Service | null
  categories: { value: string; label: string }[]
  onClose: () => void
  onSaved: () => void
}) {
  const [weekdays, setWeekdays] = useState<number[]>(service?.weekdays ?? [])
  const [file, setFile] = useState<File | null>(null)
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      title: service?.title ?? '',
      category: service?.category ?? '',
      category_other: service?.categoryOther ?? '',
      repeat: service?.repeat ?? 'monthly',
      every_days: service?.everyDays ? String(service.everyDays) : '',
      start_date: service?.startDate ?? today(),
      end_date: service?.endDate ?? '',
      start_time: service?.startTime ?? '09:00',
      duration_minutes: service?.durationMinutes ? String(service.durationMinutes) : '',
      provider_company: service?.providerCompany ?? '',
      contact_name: service?.contactName ?? '',
      contact_phone: service?.contactPhone ?? '',
      location: service?.location ?? '',
      description: service?.description ?? '',
      admin_note: service?.adminNote ?? '',
      estimated_cost: service?.estimatedCost != null ? String(service.estimatedCost) : '',
    },
  })
  const repeat = useWatch({ control, name: 'repeat' })
  const category = useWatch({ control, name: 'category' })
  const startDate = useWatch({ control, name: 'start_date' })
  const endDate = useWatch({ control, name: 'end_date' })

  async function onSubmit(values: Values) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => {
      if (value) form.append(key, value)
    })
    if (repeat === 'weekly') weekdays.forEach((d) => form.append('weekdays[]', String(d)))
    if (file) form.append('attachment', file)
    try {
      const res = await api<{ message: string }>(
        service ? `/services/${service.id}` : '/services',
        { method: 'POST', body: form },
      )
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره‌ی سرویس ممکن نشد.')
    }
  }

  return (
    <Modal open title={service ? 'ویرایشِ سرویس' : 'ایجاد سرویس دوره‌ای'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="نوع"
          placeholder="انتخاب کنید…"
          options={categories}
          error={errors.category?.message}
          {...register('category')}
        />
        {category === 'other' && (
          <TextField
            label="نوع سرویس را بنویسید"
            error={errors.category_other?.message}
            {...register('category_other')}
          />
        )}
        <SelectField
          label="تکرار"
          options={[
            { value: 'once', label: 'یک‌باره' },
            { value: 'weekly', label: 'هفتگی' },
            { value: 'every_days', label: 'هر چند روز' },
            { value: 'monthly', label: 'ماهانه' },
          ]}
          {...register('repeat')}
        />
        {repeat === 'weekly' && (
          <div
            className="flex flex-wrap gap-2 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            {WEEKDAYS.map(([day, label]) => (
              <label key={day} className="flex items-center gap-1">
                <input
                  type="checkbox"
                  checked={weekdays.includes(day)}
                  onChange={(e) =>
                    setWeekdays(
                      e.target.checked ? [...weekdays, day] : weekdays.filter((d) => d !== day),
                    )
                  }
                />
                {label}
              </label>
            ))}
          </div>
        )}
        {repeat === 'every_days' && (
          <TextField
            label="هر چند روز"
            type="number"
            error={errors.every_days?.message}
            {...register('every_days')}
          />
        )}
        <JalaliDatePicker
          label="تاریخِ شروع"
          value={startDate}
          onChange={(iso) => setValue('start_date', iso, { shouldValidate: true })}
          error={errors.start_date?.message}
        />
        {repeat !== 'once' && (
          <JalaliDatePicker
            label="تاریخِ پایان (اختیاری)"
            value={endDate ?? ''}
            onChange={(iso) => setValue('end_date', iso)}
            error={errors.end_date?.message}
          />
        )}
        <TextField
          label="ساعت"
          type="time"
          dir="ltr"
          error={errors.start_time?.message}
          {...register('start_time')}
        />
        <TextField label="مدت به دقیقه (اختیاری)" type="number" {...register('duration_minutes')} />
        <TextField label="شرکت (اختیاری)" {...register('provider_company')} />
        <TextField label="نامِ مسئول (اختیاری)" {...register('contact_name')} />
        <TextField
          label="شماره‌ی تماس (اختیاری)"
          dir="ltr"
          inputMode="tel"
          error={errors.contact_phone?.message}
          {...register('contact_phone')}
        />
        <TextField label="مکان (اختیاری)" {...register('location')} />
        <TextAreaField label="توضیحات (اختیاری)" rows={2} {...register('description')} />
        <TextAreaField label="یادداشتِ مدیر؛ ساکن نمی‌بیند" rows={2} {...register('admin_note')} />
        <TextField
          label="هزینه‌ی برآوردی؛ هزینه‌ی ثبت‌شده نمی‌سازد"
          type="number"
          {...register('estimated_cost')}
        />
        <FilePicker
          file={file}
          onChange={setFile}
          label={service?.hasAttachment ? 'عوض‌کردنِ تصویر' : 'تصویر سرویس (اختیاری)'}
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
