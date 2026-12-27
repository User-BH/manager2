import { useMemo } from 'react'
import { useFieldArray, useForm, useWatch, type FieldErrors } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Plus, Save, Trash2 } from 'lucide-react'
import { z } from 'zod'
import { CheckField, SelectField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { Modal } from '@/shared/ui/Modal'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { normalizeDigits } from '@/shared/lib/calculator'
import { formatNumber } from '@/shared/lib/format'
import { ActionButton, WEEKDAYS, type Rating } from './communityParts'
import { nextShiftDays, PATTERNS, type Pattern } from './guardShifts'
import { FilePicker, today } from './operationsParts'

export interface GuardPerson {
  id: number
  name: string
  phone: string | null
  photoUrl: string | null
  showPhone?: boolean
}

export interface GuardShift {
  date: string
  dateLabel: string
  startTime: string
  endTime: string
  endsNextDay: boolean
  isNow: boolean
}

export interface Guard extends Rating {
  id: number
  name: string
  people: GuardPerson[]
  company: string | null
  title: string | null
  note: string | null
  isActive: boolean
  employedFrom: string | null
  employedTo: string | null
  employment: string | null
  shiftPattern: Pattern | null
  shiftWeekdays: number[] | null
  shiftStart: string | null
  shiftGap: number | null
  shiftFrom: string | null
  shiftTo: string | null
  shiftLabel: string | null
  onShiftUntil: string | null
  next: GuardShift | null
}

export interface GuardsResponse {
  guards: Guard[]
  can: { manage: boolean; rate: boolean; report: boolean }
}

const MAX_PEOPLE = 10

const schema = z
  .object({
    people: z
      .array(
        z.object({
          key: z.number().nullable(),
          name: z.string().trim().min(2, 'نام و نام خانوادگی را بنویسید').max(120),
          phone: z
            .string()
            .transform((value) => normalizeDigits(value).replace(/[\s-]/g, ''))
            .refine((value) => /^\+?\d{3,15}$/.test(value), 'شماره موبایل را درست بنویسید'),
          show_phone: z.boolean(),
          photo: z.instanceof(File).nullable(),
          hasPhoto: z.boolean(),
        }),
      )
      .min(1),
    company: z.string().max(120),
    title: z.string().max(120),
    note: z.string().max(255),
    employed_from: z.string().min(1, 'شروع استخدام را انتخاب کنید'),
    employed_to: z.string().min(1, 'پایان استخدام را انتخاب کنید'),
    shift_pattern: z.string().min(1, 'روزهای شیفت را انتخاب کنید'),
    shift_weekdays: z.array(z.number()),
    shift_start: z.string(),
    shift_gap: z.string().transform(normalizeDigits),
    shift_from: z.string().min(1, 'ساعت شروع را بنویسید'),
    shift_to: z.string().min(1, 'ساعت پایان را بنویسید'),
  })
  .superRefine((v, ctx) => {
    const fail = (path: string, message: string) =>
      ctx.addIssue({ code: 'custom', path: [path], message })
    if (v.employed_from && v.employed_to && v.employed_to < v.employed_from)
      fail('employed_to', 'پایان استخدام پیش از شروع آن است')
    if (v.shift_pattern === 'weekdays' && v.shift_weekdays.length === 0)
      fail('shift_weekdays', 'حداقل یک روز هفته را انتخاب کنید')
    if (v.shift_pattern === 'interval') {
      if (!v.shift_start) fail('shift_start', 'تاریخ شروع به کار را انتخاب کنید')
      if (!/^\d+$/.test(v.shift_gap) || Number(v.shift_gap) < 1 || Number(v.shift_gap) > 60)
        fail('shift_gap', 'عددی از ۱ تا ۶۰ بنویسید')
    }
  })

type Values = z.input<typeof schema>

const EMPTY_PERSON: Values['people'][number] = {
  key: null,
  name: '',
  phone: '',
  show_phone: true,
  photo: null,
  hasPhoto: false,
}

/**
 * ایجاد و ویرایشِ کارتِ نگهبانی («جزئیات ۳»، بندِ ۱۸) — یک فرم برای هر دو: هر تعداد نگهبان با شماره و تصویرِ خودشان، و یک برنامه‌ی
 * شیفت که برای همه‌شان یکی است.
 */
export function GuardForm({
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
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: {
      people: guard?.people.length
        ? guard.people.map((person) => ({
            key: person.id,
            name: person.name,
            phone: person.phone ?? '',
            show_phone: person.showPhone ?? true,
            photo: null,
            hasPhoto: person.photoUrl !== null,
          }))
        : [EMPTY_PERSON],
      company: guard?.company ?? '',
      title: guard?.title ?? '',
      note: guard?.note ?? '',
      employed_from: guard?.employedFrom ?? today(),
      employed_to: guard?.employedTo ?? '',
      shift_pattern: guard?.shiftPattern ?? '',
      shift_weekdays: guard?.shiftWeekdays ?? [],
      shift_start: guard?.shiftStart ?? '',
      shift_gap: guard?.shiftGap ? String(guard.shiftGap) : '',
      shift_from: guard?.shiftFrom ?? '',
      shift_to: guard?.shiftTo ?? '',
    },
  })
  const people = useFieldArray({ control, name: 'people' })
  const watched = useWatch({ control }) as Values
  const pattern = watched.shift_pattern

  async function onSubmit(values: z.output<typeof schema>) {
    const form = new FormData()
    values.people.forEach((person, index) => {
      const at = (key: string) => `people[${index}][${key}]`
      if (person.key !== null) form.append(at('id'), String(person.key))
      form.append(at('name'), person.name)
      form.append(at('phone'), person.phone)
      form.append(at('show_phone'), person.show_phone ? '1' : '0')
      if (person.photo) form.append(at('photo'), person.photo)
    })
    const { people: _people, shift_weekdays: weekdays, shift_start, shift_gap, ...rest } = values
    Object.entries(rest).forEach(([key, value]) => {
      if (value) form.append(key, value)
    })
    if (values.shift_pattern === 'weekdays')
      weekdays.forEach((day) => form.append('shift_weekdays[]', String(day)))
    if (values.shift_pattern === 'interval') {
      form.append('shift_start', shift_start)
      form.append('shift_gap', shift_gap)
    }
    try {
      const res = await api<{ message: string }>(guard ? `/guards/${guard.id}` : '/guards', {
        method: 'POST',
        body: form,
      })
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors))
          setError(field as keyof Values, { message: messages[0] })
        return
      }
      alertError(error, 'ذخیره‌ی نگهبانی ممکن نشد.')
    }
  }

  return (
    <Modal open title={guard ? 'ویرایش نگهبانی' : 'ایجاد نگهبانی'} onClose={onClose}>
      <form
        onSubmit={(event) => void handleSubmit(onSubmit)(event)}
        className="flex flex-col gap-5"
        noValidate
      >
        <Group
          title="نگهبان‌ها"
          text="نگهبان‌های یک کارت با هم هستند: در همان روزها و همان ساعت‌ها سر کار می‌آیند و می‌روند."
        >
          {people.fields.map((field, index) => (
            <div
              key={field.id}
              role="group"
              aria-label={`نگهبان ${formatNumber(index + 1)}`}
              className="flex flex-col gap-3 rounded-2xl border p-4"
              style={{ borderColor: 'var(--border-subtle)' }}
            >
              <div className="flex items-center justify-between gap-2">
                <ToneBadge label={`نگهبان ${formatNumber(index + 1)}`} color="sky" />
                {people.fields.length > 1 && (
                  <button
                    type="button"
                    aria-label={`برداشتن نگهبان ${formatNumber(index + 1)}`}
                    onClick={() => people.remove(index)}
                    className="flex h-9 w-9 items-center justify-center rounded-lg"
                    style={{ color: 'var(--color-danger)' }}
                  >
                    <Trash2 size={15} />
                  </button>
                )}
              </div>
              <TextField
                label="نام و نام خانوادگی"
                error={errors.people?.[index]?.name?.message}
                {...register(`people.${index}.name`)}
              />
              <TextField
                label="شماره موبایل (کاری)"
                dir="ltr"
                inputMode="tel"
                error={errors.people?.[index]?.phone?.message}
                {...register(`people.${index}.phone`)}
              />
              <CheckField
                label="ساکنین این شماره را ببینند"
                {...register(`people.${index}.show_phone`)}
              />
              <FilePicker
                file={watched.people[index]?.photo ?? null}
                onChange={(file) => setValue(`people.${index}.photo`, file)}
                label={
                  watched.people[index]?.hasPhoto ? 'عوض کردن تصویر' : 'تصویر نگهبان (اختیاری)'
                }
              />
            </div>
          ))}
          {people.fields.length < MAX_PEOPLE && (
            <span className="self-start">
              <ActionButton
                label="افزودن نگهبان دیگر"
                icon={<Plus size={14} />}
                onClick={() => people.append(EMPTY_PERSON)}
              />
            </span>
          )}
        </Group>

        <Group title="استخدام">
          <div className="grid gap-3 sm:grid-cols-2">
            <JalaliDatePicker
              label="از تاریخ"
              value={watched.employed_from}
              onChange={(iso) => setValue('employed_from', iso, { shouldValidate: true })}
              error={errors.employed_from?.message}
            />
            <JalaliDatePicker
              label="تا تاریخ"
              value={watched.employed_to}
              onChange={(iso) => setValue('employed_to', iso, { shouldValidate: true })}
              error={errors.employed_to?.message}
            />
          </div>
        </Group>

        <Group title="شیفت">
          <SelectField
            label="روزهای شیفت"
            placeholder="انتخاب کنید…"
            options={PATTERNS}
            error={errors.shift_pattern?.message}
            {...register('shift_pattern')}
          />
          {pattern === 'weekdays' && (
            <WeekdaySelect
              value={watched.shift_weekdays}
              onChange={(days) => setValue('shift_weekdays', days, { shouldValidate: true })}
              error={(errors.shift_weekdays as FieldErrors[string])?.message as string | undefined}
            />
          )}
          {pattern === 'interval' && (
            <div className="grid gap-3 sm:grid-cols-2">
              <JalaliDatePicker
                label="تاریخ شروع به کار"
                value={watched.shift_start}
                onChange={(iso) => setValue('shift_start', iso, { shouldValidate: true })}
                error={errors.shift_start?.message}
              />
              <TextField
                label="چند روز در میان"
                inputMode="numeric"
                placeholder="مثلاً ۳"
                error={errors.shift_gap?.message}
                {...register('shift_gap')}
              />
            </div>
          )}
          {pattern !== '' && (
            <>
              <div className="grid grid-cols-2 gap-3">
                <TextField
                  label="از ساعت"
                  type="time"
                  dir="ltr"
                  error={errors.shift_from?.message}
                  {...register('shift_from')}
                />
                <TextField
                  label="تا ساعت"
                  type="time"
                  dir="ltr"
                  error={errors.shift_to?.message}
                  {...register('shift_to')}
                />
              </div>
              <ShiftPreview values={watched} />
            </>
          )}
        </Group>

        <Group title="توضیحات">
          <TextField label="سمت (اختیاری)" {...register('title')} />
          <TextField label="شرکت (اختیاری)" {...register('company')} />
          <TextField label="توضیح (اختیاری)" {...register('note')} />
        </Group>

        <button
          type="submit"
          disabled={isSubmitting}
          className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره
        </button>
      </form>
    </Modal>
  )
}

function Group({
  title,
  text,
  children,
}: {
  title: string
  text?: string
  children: React.ReactNode
}) {
  return (
    <fieldset className="flex flex-col gap-3">
      <legend className="mb-3 text-body font-extrabold" style={{ color: 'var(--text-primary)' }}>
        {title}
      </legend>
      {text && (
        <p className="text-small leading-6" style={{ color: 'var(--text-tertiary)' }}>
          {text}
        </p>
      )}
      {children}
    </fieldset>
  )
}

/** چک‌باکسِ روزها درونِ یک سلکتِ بازشو */
function WeekdaySelect({
  value,
  onChange,
  error,
}: {
  value: number[]
  onChange: (days: number[]) => void
  error?: string
}) {
  const chosen = WEEKDAYS.filter(([day]) => value.includes(day)).map(([, label]) => label)
  return (
    <div className="flex flex-col gap-1.5">
      <details className="rounded-xl border" style={{ borderColor: 'var(--border-default)' }}>
        <summary
          className="flex min-h-11 cursor-pointer items-center px-3.5 text-small font-semibold"
          style={{ color: 'var(--text-primary)' }}
        >
          {chosen.length > 0 ? chosen.join('، ') : 'روزهای هفته را انتخاب کنید'}
        </summary>
        <div className="grid grid-cols-2 gap-x-3 gap-y-1 px-3.5 pb-3">
          {WEEKDAYS.map(([day, label]) => (
            <label
              key={day}
              className="flex min-h-10 items-center gap-2 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <input
                type="checkbox"
                className="h-4 w-4"
                checked={value.includes(day)}
                onChange={(event) =>
                  onChange(event.target.checked ? [...value, day] : value.filter((d) => d !== day))
                }
              />
              {label}
            </label>
          ))}
        </div>
      </details>
      {error && (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
    </div>
  )
}

/** پیش از ذخیره معلوم است شیفت دقیقاً روی کدام روزها می‌افتد */
function ShiftPreview({ values }: { values: Values }) {
  const days = useMemo(() => nextShiftDays(values, 5), [values])
  if (days.length === 0) return null
  return (
    <p
      role="status"
      className="rounded-2xl px-4 py-3 text-small leading-7"
      style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
    >
      <b style={{ color: 'var(--text-primary)' }}>شیفت‌های پیش رو: </b>
      {days.join('، ')}
      {values.shift_from && values.shift_to && values.shift_to <= values.shift_from && (
        <> (تا روز بعد ادامه دارد)</>
      )}
    </p>
  )
}
