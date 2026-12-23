import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { fromIso, isoOf, isoTodayInTehran, jalaliMonthLength } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { AdBooking, AdSpace } from './adParts'

const DAY = 86_400_000

const schema = z
  .object({
    brand: z.string().trim().min(2, 'نام برند را بنویسید').max(120),
    contact_name: z.string().max(120),
    contact_phone: z.string().trim().min(3, 'شماره تماس را بنویسید').max(20),
    amount_rial: z
      .string()
      .regex(/^\d*$/, 'عددِ صحیح بنویسید')
      .refine((value) => value === '' || Number(value) >= 10_000, 'دستِ کم ۱۰٬۰۰۰ ریال'),
    starts_on: z.string().min(1, 'تاریخ شروع را انتخاب کنید'),
    ends_on: z.string().min(1, 'تاریخ پایان را انتخاب کنید'),
    note: z.string().max(1000),
  })
  .refine((v) => !v.starts_on || !v.ends_on || v.ends_on >= v.starts_on, {
    path: ['ends_on'],
    message: 'تاریخ پایان نباید پیش از شروع باشد.',
  })

type Values = z.infer<typeof schema>

const DURATIONS = [
  { months: 1, label: 'یک ماه' },
  { months: 3, label: 'سه ماه' },
  { months: 6, label: 'شش ماه' },
  { months: 12, label: 'یک سال' },
]

/** آخرین روزِ یک دوره‌ی چندماهه‌ی شمسی که از `start` آغاز شده */
export function endAfter(start: string, months: number): string {
  const { jy, jm, jd } = fromIso(start)
  const index = jm - 1 + months
  const year = jy + Math.floor(index / 12)
  const month = (index % 12) + 1
  const next = isoOf(year, month, Math.min(jd, jalaliMonthLength(year, month)))
  return new Date(Date.parse(`${next}T00:00:00Z`) - DAY).toISOString().slice(0, 10)
}

/** رزروِ فضا برای یک برند (۱۶/۱۱). مدت با یک دکمه تاریخِ پایان و مبلغِ تعرفه را پر می‌کند؛ تداخل را سرور رد می‌کند. */
export function BookingForm({
  space,
  booking,
  onDone,
}: {
  space: AdSpace
  booking: AdBooking | null
  onDone: () => void
}) {
  const client = useQueryClient()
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
      brand: booking?.brand ?? '',
      contact_name: booking?.contactName ?? '',
      contact_phone: booking?.contactPhone ?? '',
      amount_rial: booking?.amountRial ? String(booking.amountRial) : '',
      starts_on: booking?.startsOn ?? isoTodayInTehran(),
      ends_on: booking?.endsOn ?? '',
      note: booking?.note ?? '',
    },
  })
  const [startsOn, endsOn] = useWatch({ control, name: ['starts_on', 'ends_on'] })
  const days =
    startsOn && endsOn && endsOn >= startsOn
      ? Math.round((Date.parse(endsOn) - Date.parse(startsOn)) / DAY) + 1
      : null

  function last(months: number) {
    setValue('ends_on', endAfter(startsOn || isoTodayInTehran(), months), { shouldValidate: true })
    if (space.monthlyRial) setValue('amount_rial', String(space.monthlyRial * months))
  }

  async function save(values: Values) {
    try {
      const result = await api<{ message: string }>(
        booking ? `/ad-spaces/bookings/${booking.id}` : `/ad-spaces/${space.id}/bookings`,
        {
          method: booking ? 'PUT' : 'POST',
          body: {
            ...values,
            contact_name: values.contact_name || null,
            note: values.note || null,
            amount_rial: values.amount_rial === '' ? null : Number(values.amount_rial),
          },
        },
      )
      toastSuccess(result.message)
      void client.invalidateQueries({ queryKey: queryKeys.adSpaces.all() })
      onDone()
    } catch (error) {
      const fields = error instanceof ApiError ? Object.entries(error.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof Values, { message }))
      if (fields.length === 0) alertError(error, 'ثبتِ رزرو ممکن نشد.')
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-4"
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="نام برند" error={errors.brand?.message} {...register('brand')} />
        <TextField
          label="شماره تماس"
          inputMode="tel"
          dir="ltr"
          error={errors.contact_phone?.message}
          {...register('contact_phone')}
        />
        <TextField
          label="نام رابط (اختیاری)"
          error={errors.contact_name?.message}
          {...register('contact_name')}
        />
        <TextField
          label="مبلغ کل به ریال (اختیاری)"
          inputMode="numeric"
          error={errors.amount_rial?.message}
          {...register('amount_rial')}
        />
        <JalaliDatePicker
          opens="bottom"
          label="تاریخ شروع"
          value={startsOn}
          onChange={(value) => setValue('starts_on', value, { shouldValidate: true })}
          error={errors.starts_on?.message}
        />
        <JalaliDatePicker
          opens="bottom"
          label="تاریخ پایان"
          value={endsOn}
          onChange={(value) => setValue('ends_on', value, { shouldValidate: true })}
          error={errors.ends_on?.message}
        />
      </div>
      <div
        role="group"
        aria-label="مدت"
        className="flex flex-wrap items-center gap-2 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        مدت:
        {DURATIONS.map(({ months, label }) => (
          <button
            key={months}
            type="button"
            onClick={() => last(months)}
            className="min-h-9 rounded-lg px-3 py-1.5 font-semibold"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
          >
            {label}
          </button>
        ))}
        {days !== null && <span aria-live="polite">{formatNumber(days)} روز</span>}
      </div>
      <TextField label="توضیحات (اختیاری)" error={errors.note?.message} {...register('note')} />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        {booking ? 'ذخیره‌ی رزرو' : 'ثبت رزرو'}
      </button>
    </form>
  )
}
