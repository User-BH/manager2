import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Send, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ErrorState, EmptyState } from '@/shared/ui/PageState'
import { DateTimeField } from '@/shared/ui/JalaliDatePicker'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { SelectField, TextAreaField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, promptText, toastError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ComplexPicker } from './panel/ComplexPicker'
import { AUDIENCES, STATUS_COLOR, askReason, needsComplex } from './platformParts'

interface CampaignRow {
  id: number
  message: string
  audienceLabel: string
  status: string
  statusLabel: string
  scheduledAt: string
  startedAt: string | null
  finishedAt: string | null
  recipients: number
  attempts: number
  delivered: number
  failed: number
  errorSummary: string | null
  cancelReason: string | null
  sender: string | null
}

interface SmsResponse {
  data: CampaignRow[]
  meta: PageMeta
  texts: { id: number; title: string; body: string }[]
  lineReady: boolean
  maxRecipients: number
}

const smsSchema = z.object({
  message: z.string().trim().min(5, 'متن را بنویسید').max(700),
  audience: z.string(),
  complex_id: z.string().optional(),
  scheduled_at: z.string().optional(),
  not_promotional: z.boolean().refine(Boolean, 'این تأیید لازم است'),
})

type SmsValues = z.infer<typeof smsSchema>

/**
 * پیامکِ عمومی (سندِ سوپر ادمین ۳۴–۳۷، د-۸): متنِ دلخواه از خطِ جدا. پیش از ارسال تعداد و متن دیده می‌شود و سرور تعدادِ تأییدشده را با شمارشِ همان
 * لحظه می‌سنجد. موفق و ناموفق فقط از پاسخِ واقعیِ سرویس است.
 */
export function SmsPanel() {
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const [count, setCount] = useState<number | null>(null)
  const [clientKey, setClientKey] = useState(() => crypto.randomUUID())
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list('sms', page),
    queryFn: ({ signal }) => api<SmsResponse>(`/system/platform-sms?page=${page}`, { signal }),
  })
  const {
    register,
    control,
    setValue,
    setError,
    getValues,
    reset,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<SmsValues>({
    resolver: zodResolver(smsSchema),
    defaultValues: {
      message: '',
      audience: 'all',
      complex_id: '',
      scheduled_at: '',
      not_promotional: false,
    },
  })
  const [audience, scheduledAt, complexId] = useWatch({
    control,
    name: ['audience', 'scheduled_at', 'complex_id'],
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.platform.all() })

  async function preview() {
    const values = getValues()
    try {
      const res = await api<{ count: number }>('/system/platform-sms/preview', {
        method: 'POST',
        body: { audience: values.audience, complex_id: values.complex_id || null },
      })
      setCount(res.count)
    } catch (err) {
      alertError(err, 'شمارش گیرندگان ممکن نشد.')
    }
  }

  async function onSubmit(values: SmsValues) {
    if (count === null) {
      await preview()
      return
    }
    const ok = await confirmAction({
      title: 'ارسال انبوه',
      text: `این متن برای ${formatNumber(count)} نفر از خط جدا فرستاده می‌شود.`,
      confirmLabel: 'ارسال',
      danger: true,
    })
    if (!ok) return
    try {
      const res = await api<{ message: string }>('/system/platform-sms', {
        method: 'POST',
        body: {
          ...values,
          complex_id: values.complex_id || null,
          scheduled_at: values.scheduled_at || null,
          confirm_count: count,
          client_key: clientKey,
        },
      })
      toastSuccess(res.message)
      setClientKey(crypto.randomUUID())
      setCount(null)
      reset()
      refresh()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        for (const [field, messages] of Object.entries(err.errors)) {
          if (field === 'confirm_count') {
            setCount(null)
            toastError(messages[0])
          } else {
            setError(field as keyof SmsValues, { message: messages[0] })
          }
        }
        return
      }
      alertError(err, 'ثبت کمپین ممکن نشد.')
    }
  }

  async function saveText() {
    const body = getValues('message').trim()
    if (body.length < 5) {
      toastError('اول متن را بنویسید.')
      return
    }
    const title = await promptText({
      title: 'نام متن آماده',
      placeholder: 'نام',
      confirmLabel: 'ذخیره',
      required: true,
    })
    if (!title) return
    try {
      const res = await api<{ message: string }>('/system/platform-sms-texts', {
        method: 'POST',
        body: { title, body },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'ذخیره‌ی متن ممکن نشد.')
    }
  }

  async function removeText(id: number) {
    try {
      const res = await api<{ message: string }>(`/system/platform-sms-texts/${id}`, {
        method: 'DELETE',
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'حذف متن ممکن نشد.')
    }
  }

  async function cancel(row: CampaignRow) {
    const reason = await askReason('لغو کمپین')
    if (!reason) return
    try {
      const res = await api<{ message: string }>(`/system/platform-sms/${row.id}/cancel`, {
        method: 'POST',
        body: { reason },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'لغو ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-4">
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <Card title="پیامک عمومی" subtitle="متن دلخواه برای گروهی از کاربران، از خط جدا">
          <form
            onChange={() => setCount(null)}
            onSubmit={handleSubmit(onSubmit)}
            className="flex flex-col gap-3 text-small"
          >
            {!data.lineReady && (
              <p
                role="alert"
                className="rounded-xl px-3 py-2"
                style={{
                  backgroundColor: 'var(--tone-warning-bg)',
                  color: 'var(--tone-warning-fg)',
                }}
              >
                خط جدای پیامک عمومی تنظیم نشده است. آن را در فرم بالای همین صفحه وارد کنید؛ خط
                خدماتی برای این کار نیست.
              </p>
            )}
            {data.texts.length > 0 && (
              <div className="flex flex-wrap gap-1.5">
                {data.texts.map((text) => (
                  <span
                    key={text.id}
                    className="flex items-center gap-1 rounded-lg border px-2 py-1"
                    style={{ borderColor: 'var(--border-default)' }}
                  >
                    <button
                      type="button"
                      onClick={() => setValue('message', text.body, { shouldValidate: true })}
                    >
                      {text.title}
                    </button>
                    <button
                      type="button"
                      aria-label={`حذف متن ${text.title}`}
                      onClick={() => void removeText(text.id)}
                    >
                      <X size={12} />
                    </button>
                  </span>
                ))}
              </div>
            )}
            <TextAreaField
              label="متن"
              rows={4}
              error={errors.message?.message}
              {...register('message')}
            />
            <button
              type="button"
              onClick={() => void saveText()}
              className="self-start font-semibold"
              style={{ color: 'var(--color-brand-600)' }}
            >
              ذخیره به‌عنوان متن آماده
            </button>
            <SelectField label="گیرندگان" options={AUDIENCES} {...register('audience')} />
            {needsComplex(audience) && (
              <ComplexPicker
                value={complexId ?? ''}
                error={errors.complex_id?.message}
                onChange={(id) => {
                  setCount(null)
                  setValue('complex_id', id)
                }}
              />
            )}
            <DateTimeField
              label="تاریخ ارسال (اختیاری)"
              value={scheduledAt ?? ''}
              onChange={(value) => setValue('scheduled_at', value)}
              error={errors.scheduled_at?.message}
            />
            <label className="flex items-center gap-2" style={{ color: 'var(--text-secondary)' }}>
              <input type="checkbox" {...register('not_promotional')} />
              این پیام اطلاع‌رسانی خدمت است، نه تبلیغات
            </label>
            {errors.not_promotional && (
              <span style={{ color: 'var(--color-danger)' }}>{errors.not_promotional.message}</span>
            )}
            <button
              type="submit"
              disabled={isSubmitting || !data.lineReady}
              className="flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}
              {count === null ? 'شمارش گیرندگان' : `ارسال به ${formatNumber(count)} نفر`}
            </button>
          </form>
        </Card>
      )}
      {data && (
        <Card title="سابقه‌ی پیامک‌های عمومی">
          {data.data.length === 0 ? (
            <EmptyState message="کمپینی ثبت نشده است." />
          ) : (
            <ul className="flex flex-col gap-2 text-small">
              {data.data.map((row) => (
                <li
                  key={row.id}
                  className="flex flex-col gap-1 rounded-xl px-3 py-2.5"
                  style={{
                    backgroundColor: 'var(--surface-sunken)',
                    color: 'var(--text-secondary)',
                  }}
                >
                  <div className="flex flex-wrap items-center gap-2">
                    <ToneBadge label={row.statusLabel} color={STATUS_COLOR[row.status]} />
                    <span>
                      {[row.audienceLabel, row.scheduledAt, row.sender].filter(Boolean).join(' · ')}
                    </span>
                  </div>
                  <p className="whitespace-pre-wrap leading-6">{row.message}</p>
                  <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {formatNumber(row.recipients)} گیرنده · {formatNumber(row.attempts)} تلاش ·{' '}
                    {formatNumber(row.delivered)} موفق · {formatNumber(row.failed)} ناموفق
                    {row.finishedAt && ` · پایان: ${row.finishedAt}`}
                  </p>
                  {(row.errorSummary || row.cancelReason) && (
                    <p style={{ color: 'var(--color-danger)' }}>
                      {row.errorSummary ?? row.cancelReason}
                    </p>
                  )}
                  {row.status === 'scheduled' && (
                    <button
                      type="button"
                      onClick={() => void cancel(row)}
                      className="self-start font-semibold"
                      style={{ color: 'var(--color-danger)' }}
                    >
                      لغو کمپین
                    </button>
                  )}
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="کمپین" />
        </Card>
      )}
    </div>
  )
}
