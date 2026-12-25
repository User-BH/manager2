import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { SelectField, TextField } from '@/shared/ui/Field'
import { useApiAction } from '@/shared/hooks/useAction'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, WEEKDAYS, type Week } from '../communityParts'
import type { WorkingHours } from './rulesData'
import { TimeStepper } from './TimeStepper'

const FRIDAY = 5
const ALL = WEEKDAYS.map(([day]) => day)
const DEFAULT = { from: '08:00', to: '20:00' }

const DAY_CHOICES = [
  { value: 'every', label: 'هر روز هفته' },
  { value: 'no_friday', label: 'هر روز به جز جمعه' },
  { value: 'custom', label: 'روزهای انتخابی' },
]
const TIME_CHOICES = [
  { value: 'same', label: 'یکسان برای همه روزها' },
  { value: 'each', label: 'جداگانه برای هر روز' },
]

const span = z.object({ from: z.string(), to: z.string() })
const schema = z.object({
  days: z.enum(['every', 'no_friday', 'custom']),
  picked: z.array(z.number()),
  times: z.enum(['same', 'each']),
  same: span,
  each: z.record(z.string(), span),
  note: z.string().max(500),
})
type Values = z.infer<typeof schema>

const chosenDays = (values: Pick<Values, 'days' | 'picked'>) =>
  values.days === 'every'
    ? ALL
    : values.days === 'no_friday'
      ? ALL.filter((day) => day !== FRIDAY)
      : ALL.filter((day) => values.picked.includes(day))

/** هفته‌ی ذخیره‌شده را به همان دو انتخابی برمی‌گرداند که مدیر دیده بود */
export function fromWeek(week: Week, note: string | null): Values {
  const days = ALL.filter((day) => week[day])
  const spans = days.map((day) => week[day] ?? DEFAULT)
  const same = spans.every((item) => item.from === spans[0].from && item.to === spans[0].to)

  return {
    days:
      days.length === 0 || days.length === 7
        ? 'every'
        : days.length === 6 && !days.includes(FRIDAY)
          ? 'no_friday'
          : 'custom',
    picked: days,
    times: same ? 'same' : 'each',
    same: spans[0] ?? DEFAULT,
    each: Object.fromEntries(ALL.map((day) => [day, week[day] ?? spans[0] ?? DEFAULT])),
    note: note ?? '',
  }
}

export function toWeek(values: Values): Week {
  return Object.fromEntries(
    chosenDays(values).map((day) => [
      day,
      values.times === 'same' ? values.same : values.each[String(day)],
    ]),
  )
}

/**
 * «ساعات کاری مجتمع» («جزئیات ۱»، بندِ ۱۱): اول کدام روزها، بعد یکسان یا جداگانه. پیش از این هر روز جدا تیک می‌خورد و
 * ساعتش نوشته می‌شد. سرور همان هفته‌ی روز به روز را می‌گیرد.
 */
export function WorkingHoursForm({ hours }: { hours: WorkingHours | null }) {
  const { call, isBusy } = useApiAction()
  const invalidate = [queryKeys.rules.all()]
  const { register, control, setValue, handleSubmit } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: fromWeek(hours?.week ?? {}, hours?.note ?? null),
  })
  const values = useWatch({ control }) as Values
  const days = chosenDays(values)
  const week = toWeek(values)
  const wrong = WEEKDAYS.filter(([day]) => week[day] && week[day].to <= week[day].from)

  const togglePicked = (day: number, on: boolean) =>
    setValue('picked', on ? [...values.picked, day] : values.picked.filter((d) => d !== day))

  return (
    <form
      onSubmit={handleSubmit((data) => {
        // دلیل همان بالا نوشته شده است
        if (days.length === 0 || wrong.length > 0) return
        return call(
          '/rules/hours',
          { method: 'PUT', body: { days: toWeek(data), note: data.note.trim() || null } },
          { success: 'ساعات کاری ذخیره شد.', errorFallback: 'ساعات کاری ذخیره نشد.', invalidate },
        )
      })}
      className="flex flex-col gap-5"
      noValidate
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField
          label="مجتمع چه روزهایی باز است؟"
          options={DAY_CHOICES}
          {...register('days')}
        />
        <SelectField label="ساعت کاری روزها" options={TIME_CHOICES} {...register('times')} />
      </div>

      {values.days === 'custom' && (
        <fieldset>
          <legend
            className="mb-2 text-small font-semibold"
            style={{ color: 'var(--text-secondary)' }}
          >
            روزهای کاری
          </legend>
          <div className="flex flex-wrap gap-2">
            {WEEKDAYS.map(([day, name]) => {
              const on = values.picked.includes(day)
              return (
                <label
                  key={day}
                  className="flex min-h-11 cursor-pointer items-center gap-2 rounded-2xl border px-4 text-small font-bold transition-colors"
                  style={{
                    borderColor: on ? 'var(--color-brand-500)' : 'var(--border-default)',
                    backgroundColor: on
                      ? 'color-mix(in srgb, var(--color-brand-500) 12%, transparent)'
                      : 'var(--surface-base)',
                    color: 'var(--text-primary)',
                  }}
                >
                  <input
                    type="checkbox"
                    checked={on}
                    onChange={(event) => togglePicked(day, event.target.checked)}
                  />
                  {name}
                </label>
              )
            })}
          </div>
        </fieldset>
      )}

      {days.length === 0 ? (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          حداقل یک روز را انتخاب کنید.
        </p>
      ) : values.times === 'same' ? (
        <SpanFields value={values.same} onChange={(next) => setValue('same', next)} suffix="" />
      ) : (
        <ul className="grid gap-4 xl:grid-cols-2">
          {WEEKDAYS.filter(([day]) => days.includes(day)).map(([day, name]) => (
            <li
              key={day}
              className="flex flex-col gap-3 rounded-3xl p-3.5"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                {name}
              </strong>
              <SpanFields
                value={values.each[String(day)]}
                onChange={(next) => setValue(`each.${day}`, next)}
                suffix={` ${name}`}
              />
            </li>
          ))}
        </ul>
      )}

      {wrong.length > 0 && (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          {values.times === 'same'
            ? 'ساعت پایان باید بعد از ساعت شروع باشد.'
            : `ساعت پایان باید بعد از ساعت شروع باشد: ${wrong.map(([, name]) => name).join('، ')}`}
        </p>
      )}

      <TextField label="توضیح کوتاه (اختیاری)" maxLength={500} {...register('note')} />

      <div className="flex flex-wrap gap-2">
        <button
          type="submit"
          disabled={isBusy}
          className="flex items-center gap-2 rounded-xl px-5 py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isBusy ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره ساعات کاری
        </button>
        {hours && (
          <ActionButton
            label="حذف ساعات کاری"
            danger
            onClick={() =>
              void call(
                '/rules/hours',
                { method: 'DELETE' },
                {
                  confirm: { title: 'ساعات کاری حذف شود؟', confirmLabel: 'حذف کن', danger: true },
                  success: 'ساعات کاری حذف شد.',
                  invalidate,
                },
              )
            }
          />
        )}
      </div>
    </form>
  )
}

function SpanFields({
  value,
  onChange,
  suffix,
}: {
  value: { from: string; to: string }
  onChange: (next: { from: string; to: string }) => void
  suffix: string
}) {
  return (
    <div className="flex flex-wrap gap-3">
      <TimeStepper
        label={`شروع${suffix}`}
        value={value.from}
        onChange={(from) => onChange({ ...value, from })}
      />
      <TimeStepper
        label={`پایان${suffix}`}
        value={value.to}
        onChange={(to) => onChange({ ...value, to })}
      />
    </div>
  )
}
