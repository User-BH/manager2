import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { isoTodayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { WeekdaySelect } from '../communityParts'
import { addMonths, quote, type AdBooking, type AdSpace } from './adParts'

const DAY = 86_400_000

const schema = z
  .object({
    brand: z.string().trim().min(2, 'نام برند را بنویسید').max(120),
    contract_no: z.string().max(40),
    contact_name: z.string().max(120),
    contact_phone: z.string().trim().min(3, 'شماره تماس را بنویسید').max(20),
    amount_rial: z
      .string()
      .regex(/^\d*$/, 'عدد صحیح بنویسید')
      .refine((value) => value === '' || Number(value) >= 10_000, 'حداقل ۱۰٬۰۰۰ ریال'),
    starts_on: z.string().min(1, 'تاریخ شروع را انتخاب کنید'),
    ends_on: z.string().min(1, 'تاریخ پایان را انتخاب کنید'),
    days: z.enum(['all', 'some']),
    show_weekdays: z.array(z.number()),
    hours: z.enum(['all', 'some']),
    show_from: z.string(),
    show_to: z.string(),
    note: z.string().max(1000),
  })
  .superRefine((v, ctx) => {
    const fail = (path: string, message: string) =>
      ctx.addIssue({ code: 'custom', path: [path], message })
    if (v.starts_on && v.ends_on && v.ends_on < v.starts_on)
      fail('ends_on', 'تاریخ پایان نباید قبل از شروع باشد.')
    if (v.days === 'some' && v.show_weekdays.length === 0)
      fail('show_weekdays', 'حداقل یک روز را انتخاب کنید')
    if (v.hours === 'some') {
      if (!v.show_from) fail('show_from', 'ساعت شروع را بنویسید')
      if (!v.show_to) fail('show_to', 'ساعت پایان را بنویسید')
      else if (v.show_to <= v.show_from) fail('show_to', 'پایان نمایش باید بعد از شروع آن باشد.')
    }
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
  return new Date(Date.parse(`${addMonths(start, months)}T00:00:00Z`) - DAY)
    .toISOString()
    .slice(0, 10)
}

/**
 * قراردادِ یک برند (۱۶/۱۱؛ «جزئیات ۳»، بندِ ۱۹). مدت با یک دکمه تاریخِ پایان و مبلغِ تعرفه را پر می‌کند؛ روز و ساعتِ نمایش جداست و
 * ظرفیت را سرور می‌سنجد.
 */
export function BookingForm({
  space,
  booking,
  from,
  copy,
  onDone,
}: {
  space: AdSpace
  booking: AdBooking | null
  /** شروعِ پیشنهادی: روزِ انتخاب‌شده در زمان‌بندی، یا فردای پایانِ قراردادی که تمدید می‌شود */
  from?: string
  /** قراردادی که تمدید می‌شود؛ تاریخ‌ها و شماره‌اش کپی نمی‌شود */
  copy?: AdBooking
  onDone: () => void
}) {
  const client = useQueryClient()
  const base = booking ?? copy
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
      brand: base?.brand ?? '',
      contract_no: booking?.contractNo ?? '',
      contact_name: base?.contactName ?? '',
      contact_phone: base?.contactPhone ?? '',
      amount_rial: base?.amountRial ? String(base.amountRial) : '',
      starts_on: booking?.startsOn ?? from ?? isoTodayInTehran(),
      ends_on: booking?.endsOn ?? '',
      days: base?.showWeekdays ? 'some' : 'all',
      show_weekdays: base?.showWeekdays ?? [],
      hours: base?.showFrom ? 'some' : 'all',
      show_from: base?.showFrom ?? '',
      show_to: base?.showTo ?? '',
      note: booking?.note ?? '',
    },
  })
  const [startsOn, endsOn, showDays, weekdays, hours, amount] = useWatch({
    control,
    name: ['starts_on', 'ends_on', 'days', 'show_weekdays', 'hours', 'amount_rial'],
  })
  const price = quote(space, startsOn, endsOn)
  const days =
    startsOn && endsOn && endsOn >= startsOn
      ? Math.round((Date.parse(endsOn) - Date.parse(startsOn)) / DAY) + 1
      : null

  function last(months: number) {
    const start = startsOn || isoTodayInTehran()
    const end = endAfter(start, months)
    setValue('ends_on', end, { shouldValidate: true })
    const tariff = quote(space, start, end)
    if (tariff !== null) setValue('amount_rial', String(tariff))
  }

  async function save({ days: which, hours: whole, ...values }: Values) {
    try {
      const result = await api<{ message: string }>(
        booking ? `/ad-spaces/bookings/${booking.id}` : `/ad-spaces/${space.id}/bookings`,
        {
          method: booking ? 'PUT' : 'POST',
          body: {
            ...values,
            contract_no: values.contract_no || null,
            contact_name: values.contact_name || null,
            show_weekdays: which === 'some' ? values.show_weekdays : null,
            show_from: whole === 'some' ? values.show_from : null,
            show_to: whole === 'some' ? values.show_to : null,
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
      if (fields.length === 0) alertError(error, 'ثبت قرارداد ممکن نشد.')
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
        <TextField
          label="شماره قرارداد (اختیاری)"
          error={errors.contract_no?.message}
          {...register('contract_no')}
        />
        <span className="hidden sm:block" />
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
        {price !== null && String(price) !== amount && (
          <button
            type="button"
            onClick={() => setValue('amount_rial', String(price), { shouldValidate: true })}
            className="min-h-9 font-bold"
            style={{ color: 'var(--color-brand-600)' }}
          >
            مبلغ طبق تعرفه: {formatMoney(price)} ریال
          </button>
        )}
      </div>
      <fieldset className="flex flex-col gap-3">
        <legend className="mb-2 text-small font-extrabold" style={{ color: 'var(--text-primary)' }}>
          زمان نمایش
        </legend>
        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField
            label="روزها"
            options={[
              { value: 'all', label: 'همه‌ی روزها' },
              { value: 'some', label: 'روزهای انتخابی هفته' },
            ]}
            {...register('days')}
          />
          <SelectField
            label="ساعت"
            options={[
              { value: 'all', label: 'تمام‌وقت' },
              { value: 'some', label: 'ساعت انتخابی' },
            ]}
            {...register('hours')}
          />
        </div>
        {showDays === 'some' && (
          <WeekdaySelect
            value={weekdays}
            onChange={(next) => setValue('show_weekdays', next, { shouldValidate: true })}
            error={errors.show_weekdays?.message}
          />
        )}
        {hours === 'some' && (
          <div className="grid grid-cols-2 gap-4">
            <TextField
              label="از ساعت"
              type="time"
              dir="ltr"
              error={errors.show_from?.message}
              {...register('show_from')}
            />
            <TextField
              label="تا ساعت"
              type="time"
              dir="ltr"
              error={errors.show_to?.message}
              {...register('show_to')}
            />
          </div>
        )}
      </fieldset>
      <TextField label="توضیحات (اختیاری)" error={errors.note?.message} {...register('note')} />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        {booking ? 'ذخیره‌ی قرارداد' : 'ثبت قرارداد'}
      </button>
    </form>
  )
}
