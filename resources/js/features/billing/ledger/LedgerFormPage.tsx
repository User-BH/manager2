import { useNavigate } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, PageHeader } from '@/shared/ui/Card'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { JALALI_MONTHS, faDigits, fromIso, isoTodayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { RialField } from '../billParts'
import {
  LEDGER_TEXT,
  MAX_DAYS,
  MAX_PICKED,
  OTHER_TYPE,
  dayShares,
  daysBetween,
  type LedgerFormData,
  type LedgerKind,
} from './ledgerData'

const digits = z.string().regex(/^\d+$/, 'مبلغ را وارد کنید')

const schema = z
  .object({
    title: z.string().trim().min(1, 'نام را بنویسید').max(150, 'حداکثر ۱۵۰ کاراکتر'),
    amount: digits.refine((value) => Number(value) > 0, 'مبلغ را وارد کنید'),
    type: z.string().min(1, 'دسته را انتخاب کنید'),
    type_note: z.string().trim().max(60, 'حداکثر ۶۰ کاراکتر'),
    mode: z.enum(['one', 'range', 'picked']),
    date: z.string(),
    from: z.string(),
    to: z.string(),
    count: z.string(),
    picked: z.array(z.string()),
    spread: z.enum(['same', 'split']),
    method: z.enum(['equal', 'custom']),
    shares: z.record(z.string(), z.string()),
    description: z.string().max(255, 'حداکثر ۲۵۵ کاراکتر'),
  })
  .superRefine((values, ctx) => {
    const fail = (path: (string | number)[], message: string) =>
      ctx.addIssue({ code: 'custom', path, message })
    if (values.type === OTHER_TYPE && !values.type_note) fail(['type_note'], 'نام دسته را بنویسید')

    if (values.mode === 'one' && !values.date) fail(['date'], 'تاریخ را انتخاب کنید')
    if (values.mode === 'range') {
      if (!values.from) fail(['from'], 'روز شروع را انتخاب کنید')
      if (!values.to) fail(['to'], 'روز پایان را انتخاب کنید')
      const days = daysBetween(values.from, values.to).length
      if (values.from && values.to && values.to <= values.from)
        fail(['to'], 'روز پایان باید بعد از روز شروع باشد')
      else if (days > MAX_DAYS) fail(['to'], `حداکثر ${formatNumber(MAX_DAYS)} روز پشت سر هم`)
    }
    if (values.mode === 'picked') {
      if (values.picked.length < 2)
        fail(['count'], `تعداد روزها را از ۲ تا ${formatNumber(MAX_PICKED)} بنویسید`)
      values.picked.forEach((day, index) => {
        if (!day) fail(['picked', index], 'تاریخ را انتخاب کنید')
        else if (values.picked.indexOf(day) !== index) fail(['picked', index], 'این روز تکراری است')
      })
    }

    const days = datesOf(values)
    if (days.length < 2 || values.spread === 'same') return
    if (values.method === 'equal') {
      if (Number(values.amount) < days.length)
        fail(['amount'], 'این مبلغ برای تقسیم بین این تعداد روز کم است')
      return
    }
    days.forEach((day) => {
      if (!(Number(values.shares[day]) > 0)) fail(['shares', day], 'مبلغ این روز را وارد کنید')
    })
    if (sharesTotal(days, values.shares) !== Number(values.amount))
      fail(['method'], 'جمع مبلغ روزها باید با مبلغ کل یکی باشد')
  })

type Values = z.infer<typeof schema>

/** روزهای این ثبت، به ترتیب و بی تکرار */
function datesOf(values: Pick<Values, 'mode' | 'date' | 'from' | 'to' | 'picked'>): string[] {
  if (values.mode === 'one') return values.date ? [values.date] : []
  if (values.mode === 'range') return daysBetween(values.from, values.to)
  return [...new Set(values.picked.filter(Boolean))].sort()
}

const sharesTotal = (days: string[], shares: Values['shares']) =>
  days.reduce((sum, day) => sum + (Number(shares[day]) || 0), 0)

const dayLabel = (iso: string) => {
  const { jy, jm, jd } = fromIso(iso)
  return faDigits(`${jd} ${JALALI_MONTHS[jm - 1]} ${jy}`)
}

/** ثبت و ویرایشِ هزینه یا درآمد در صفحه‌ی خودش («جزئیات ۳»، بندِ ۸): برای یک روز، چند روزِ پشتِ هم یا چند روزِ دلخواه */
export function LedgerFormPage({
  kind,
  mine,
  entryId,
  back,
}: {
  kind: LedgerKind
  mine: boolean
  entryId?: string
  back: string
}) {
  const text = LEDGER_TEXT[kind]
  const title = entryId ? `ویرایش ${text.one}` : `ثبت ${text.one}`
  useDocumentTitle(title)
  const { data, error, refetch } = useQuery({
    queryKey: queryKeys.ledger.form(kind, mine, entryId ?? ''),
    queryFn: ({ signal }) =>
      entryId
        ? mine
          ? api<LedgerFormData>(`/my-ledger/${kind}/${entryId}`, { signal })
          : api<LedgerFormData>(`/ledger/${kind}/${entryId}`, { signal })
        : mine
          ? api<LedgerFormData>(`/my-ledger/${kind}/form`, { signal })
          : api<LedgerFormData>(`/ledger/${kind}/form`, { signal }),
    // فرمِ نیمه‌کاره با تازه‌شدنِ داده زیرِ دستِ کاربر عوض نشود
    refetchOnWindowFocus: false,
    gcTime: 0,
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} text="همه‌ی مبلغ‌ها به ریال است." back={back} />
      {error ? (
        <ErrorState error={error} onRetry={() => void refetch()} />
      ) : data ? (
        <LedgerForm kind={kind} mine={mine} data={data} back={back} />
      ) : (
        <FormSkeleton fields={6} />
      )}
    </div>
  )
}

/** مقدارِ اولِ فرم؛ ثبتِ چندروزه با همه‌ی روزها و سهم‌هایش باز می‌شود */
function initial({ item, days = [] }: LedgerFormData): Values {
  const dates = days.map((day) => day.date)
  const many = days.length > 1
  const consecutive = many && daysBetween(dates[0], dates[dates.length - 1]).length === dates.length
  const same = days.every((day) => day.amount === days[0].amount)
  const total = days.reduce((sum, day) => sum + day.amount, 0)

  return {
    title: item?.title ?? '',
    amount: item ? String(same ? item.amount : total) : '',
    type: item?.type ?? '',
    type_note: item?.typeNote ?? '',
    mode: many ? (consecutive ? 'range' : 'picked') : 'one',
    // بیشترِ ردیف‌ها همان روز ثبت می‌شوند
    date: item?.dateIso ?? isoTodayInTehran(),
    from: consecutive ? dates[0] : '',
    to: consecutive ? dates[dates.length - 1] : '',
    count: many && !consecutive ? String(dates.length) : '',
    picked: many && !consecutive ? dates : [],
    spread: same ? 'same' : 'split',
    method: same ? 'equal' : 'custom',
    shares: Object.fromEntries(days.map((day) => [day.date, String(day.amount)])),
    description: item?.description ?? '',
  }
}

function LedgerForm({
  kind,
  mine,
  data,
  back,
}: {
  kind: LedgerKind
  mine: boolean
  data: LedgerFormData
  back: string
}) {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const text = LEDGER_TEXT[kind]
  const entry = data.item
  const {
    register,
    handleSubmit,
    setValue,
    setError,
    control,
    formState: { errors, isSubmitting, isSubmitted },
  } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: initial(data) })
  const values = useWatch({ control }) as Values
  const days = datesOf(values)
  const several = days.length > 1
  const amount = Number(values.amount) || 0
  const custom = several && values.spread === 'split' && values.method === 'custom'
  const perDay = dayShares(days, amount, values.spread === 'same' ? 'same' : 'equal')
  const total = custom
    ? sharesTotal(days, values.shares)
    : perDay.reduce((sum, share) => sum + share, 0)
  const pick = (field: 'date' | 'from' | 'to', value: string) =>
    setValue(field, value, { shouldValidate: isSubmitted })

  /** «تعداد روزها»: به همان شمار فیلدِ تاریخ باز می‌شود و تاریخ‌های انتخاب‌شده می‌مانند */
  function resize(raw: string) {
    // ثبتِ قدیمی که پس از حذفِ یک روز بیش از سقف روزِ جدا دارد کوتاه نمی‌شود
    const count = Math.min(Number(raw) || 0, Math.max(MAX_PICKED, data.days?.length ?? 0))
    setValue('count', raw === '' ? '' : String(count))
    setValue(
      'picked',
      Array.from({ length: count }, (_, index) => values.picked[index] ?? ''),
      { shouldValidate: isSubmitted },
    )
  }

  async function save(input: Values) {
    const dates = datesOf(input)
    const many = dates.length > 1
    const spread = many ? (input.spread === 'same' ? 'same' : input.method) : null
    const init = {
      method: entry ? ('PUT' as const) : ('POST' as const),
      body: {
        title: input.title,
        amount: Number(input.amount),
        type: input.type,
        type_note: input.type === OTHER_TYPE ? input.type_note : null,
        dates,
        spread,
        amounts:
          spread === 'custom'
            ? Object.fromEntries(dates.map((day) => [day, Number(input.shares[day])]))
            : null,
        description: input.description || null,
      },
    }
    const path = entry ? `/${entry.id}` : ''
    try {
      const result = await (mine
        ? api<{ message: string }>(`/my-ledger/${kind}${path}`, init)
        : api<{ message: string }>(`/ledger/${kind}${path}`, init))
      toastSuccess(result.message)
      await Promise.all(
        [queryKeys.ledger.all(), queryKeys.dashboard.all()].map((queryKey) =>
          queryClient.invalidateQueries({ queryKey }),
        ),
      )
      void navigate(back)
    } catch (err) {
      const fields = err instanceof ApiError ? Object.entries(err.errors) : []
      const known = fields.filter(([field]) => field in input)
      known.forEach(([field, [message]]) => setError(field as keyof Values, { message }))
      if (known.length === 0) alertError(err, fields[0]?.[1][0] ?? 'ذخیره ممکن نشد.')
    }
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-5"
      noValidate
    >
      <Card>
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField
            label={`نام ${text.one}`}
            error={errors.title?.message}
            {...register('title')}
          />
          <RialField
            label="مبلغ (ریال)"
            amount={values.amount}
            error={errors.amount?.message}
            {...register('amount')}
          />
          <SelectField
            label="دسته‌بندی"
            placeholder="انتخاب کنید"
            options={data.types}
            error={errors.type?.message}
            {...register('type')}
          />
          {values.type === OTHER_TYPE && (
            <TextField
              label="نام دسته"
              placeholder={kind === 'expenses' ? 'مثلاً خرید گل' : 'مثلاً فروش بلیت'}
              error={errors.type_note?.message}
              {...register('type_note')}
            />
          )}
        </div>
      </Card>

      <Card title="تاریخ">
        <div className="flex flex-col gap-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField
              label={`این ${text.one} برای چه روزی است؟`}
              options={[
                { value: 'one', label: 'یک روز' },
                { value: 'range', label: 'چند روز پشت سر هم' },
                { value: 'picked', label: 'چند روز دلخواه' },
              ]}
              {...register('mode')}
            />
            {values.mode === 'one' && (
              <JalaliDatePicker
                label="تاریخ"
                opens="bottom"
                maxToday
                value={values.date}
                onChange={(value) => pick('date', value)}
                error={errors.date?.message}
              />
            )}
            {values.mode === 'picked' && (
              <TextField
                label={`تعداد روزها (تا ${formatNumber(MAX_PICKED)})`}
                type="number"
                inputMode="numeric"
                min={2}
                max={MAX_PICKED}
                value={values.count}
                onChange={(event) => resize(event.target.value)}
                error={errors.count?.message}
              />
            )}
          </div>
          {values.mode === 'range' && (
            <div className="grid gap-4 sm:grid-cols-2">
              <JalaliDatePicker
                label="از روز"
                opens="bottom"
                maxToday
                value={values.from}
                onChange={(value) => pick('from', value)}
                error={errors.from?.message}
              />
              <JalaliDatePicker
                label="تا روز"
                opens="bottom"
                maxToday
                value={values.to}
                onChange={(value) => pick('to', value)}
                error={errors.to?.message}
              />
            </div>
          )}
          {values.mode === 'picked' && values.picked.length > 0 && (
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {values.picked.map((day, index) => (
                <JalaliDatePicker
                  key={index}
                  label={`روز ${faDigits(index + 1)}`}
                  opens="bottom"
                  maxToday
                  value={day}
                  onChange={(value) =>
                    setValue(
                      'picked',
                      values.picked.map((old, i) => (i === index ? value : old)),
                      { shouldValidate: isSubmitted },
                    )
                  }
                  error={errors.picked?.[index]?.message}
                />
              ))}
            </div>
          )}
        </div>
      </Card>

      {several && (
        <Card title="مبلغ روزها">
          <div className="flex flex-col gap-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <SelectField
                label="مبلغی که نوشته‌اید"
                options={[
                  { value: 'same', label: 'برای هر روز جداگانه حساب شود' },
                  { value: 'split', label: 'بین روزها تقسیم شود' },
                ]}
                {...register('spread')}
              />
              {values.spread === 'split' && (
                <SelectField
                  label="روش تقسیم"
                  options={[
                    { value: 'equal', label: 'مساوی بین همه‌ی روزها' },
                    { value: 'custom', label: 'دلخواه؛ مبلغ هر روز را خودم می‌نویسم' },
                  ]}
                  error={errors.method?.message}
                  {...register('method')}
                />
              )}
            </div>
            {custom && (
              <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {days.map((day) => (
                  <RialField
                    key={day}
                    label={`${dayLabel(day)} (ریال)`}
                    amount={values.shares[day]}
                    error={errors.shares?.[day]?.message}
                    {...register(`shares.${day}`)}
                  />
                ))}
              </div>
            )}
            <p
              role="status"
              className="rounded-xl px-4 py-3 text-body leading-7"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
            >
              <strong>{formatNumber(days.length)} روز</strong>
              {!custom && amount > 0 && (
                <>
                  ، هر روز <strong className="tabular-nums">{formatMoney(perDay[0])}</strong> ریال
                </>
              )}
              ، جمعاً <strong className="tabular-nums">{formatMoney(total)}</strong> ریال
              {custom && total !== amount && (
                <span className="block text-small" style={{ color: 'var(--color-danger)' }}>
                  {total < amount
                    ? `${formatMoney(amount - total)} ریال هنوز تقسیم نشده است.`
                    : `${formatMoney(total - amount)} ریال بیشتر از مبلغ کل است.`}
                </span>
              )}
            </p>
          </div>
        </Card>
      )}

      <Card>
        <TextAreaField
          label="توضیحات (اختیاری)"
          rows={3}
          error={errors.description?.message}
          {...register('description')}
        />
      </Card>

      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3.5 text-body font-bold text-white disabled:opacity-70"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={17} className="animate-spin" /> : <Save size={17} />}
        {entry ? 'ذخیره‌ی تغییرات' : `ثبت ${text.one}`}
      </button>
    </form>
  )
}
