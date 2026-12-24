import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { CheckCircle2, Info, Loader2, Send, TriangleAlert } from 'lucide-react'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Card } from '@/shared/ui/Card'
import { CheckList } from '@/shared/ui/DocumentUi'
import { SelectField, TextField } from '@/shared/ui/Field'
import { ErrorState, InlineSpinner } from '@/shared/ui/PageState'
import { formatNumber } from '@/shared/lib/format'

interface Option {
  value: number
  label: string
}

interface TemplateRow {
  key: string
  title: string
  body: string
  billing: boolean
  variables: { name: string; label: string }[]
}

interface CampaignHistoryRow {
  id: number
  periodLabel: string
  recipients: number
  delivered: number
  failed: number
  sentBy: string | null
  sentAt: string
  template: string
  templateTitle: string | null
  audienceLabel: string | null
}

interface CampaignStatus {
  periodLabel: string
  quotaUsed: boolean
  /** سهمیه‌ی ماهانه‌ی پلن (۱۴/۱، د-۲)؛ null یعنی بی‌سقفِ ماهانه */
  quota?: number | null
  quotaRemaining?: number | null
  quotaLabel?: string
  usedAt: string | null
  usedBy: string | null
  blockReason: string | null
  templates: TemplateRow[]
  units: Option[]
  residents: Option[]
  history: CampaignHistoryRow[]
}

interface Preview {
  recipientCount: number
  preview: string | null
  quotaCost: number
  quotaRemaining: number | null
  blockReason: string | null
  canSend: boolean
}

const schema = z.object({
  template: z.string().min(1, 'الگو را انتخاب کنید'),
  audience: z.string(),
  values: z.record(z.string(), z.string().max(30, 'حداکثر ۳۰ کاراکتر')),
})

type Values = z.infer<typeof schema>

/**
 * پیامکِ مدیر به ساکنان (۱۴/۸؛ سندِ مدیر ۲۶، د-۲، د-۸): فقط الگوی ثابت، به همه، مالکان، مستأجران، واحدها یا افرادِ مشخص. هر ارسال یک واحد از
 * سهمیه است و برگشت‌پذیر نیست؛ پس پیش از کلیک، مدیر تعداد، متن و سهمیه را می‌بیند. هر تغییرِ انتخاب پیش‌نمایش را باطل می‌کند.
 */
export function SmsCampaignPage() {
  const queryClient = useQueryClient()
  useDocumentTitle('پیامک به ساکنان')
  const [units, setUnits] = useState<number[]>([])
  const [people, setPeople] = useState<number[]>([])
  const [preview, setPreview] = useState<Preview | null>(null)
  // یک کلید برای هر ارسال؛ کلیکِ دوباره یا تکرارِ شبکه سهمیه را دو بار نمی‌سوزاند
  const [clientKey, setClientKey] = useState(() => crypto.randomUUID())

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.smsCampaign.all(),
    queryFn: ({ signal }) => api<CampaignStatus>('/sms-campaign', { signal }),
  })

  const {
    register,
    control,
    setError,
    getValues,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { template: 'charge_reminder', audience: 'all', values: {} },
  })
  const templateKey = useWatch({ control, name: 'template' })
  const audience = useWatch({ control, name: 'audience' })
  const template = data?.templates.find((row) => row.key === templateKey)

  function body(values: Values) {
    const filled = Object.fromEntries(
      (template?.variables ?? []).map((v) => [v.name, values.values[v.name] ?? '']),
    )
    return {
      template: values.template,
      audience: values.audience,
      unit_ids: values.audience === 'units' ? units : [],
      user_ids: values.audience === 'users' ? people : [],
      values: filled,
    }
  }

  async function showPreview(values: Values) {
    try {
      setPreview(
        await api<Preview>('/sms-campaign/preview', { method: 'POST', body: body(values) }),
      )
    } catch (err) {
      alertError(err, 'پیش‌نمایش ممکن نشد.')
    }
  }

  async function send() {
    if (!preview) return
    const ok = await confirmAction({
      title: 'ارسال پیامک',
      text: `برای ${formatNumber(preview.recipientCount)} نفر فرستاده می‌شود و یک واحد از سهمیه می‌رود. قابل بازگشت نیست.`,
      confirmLabel: 'ارسال',
    })
    if (!ok) return
    try {
      const res = await api<{ message: string }>('/sms-campaign', {
        method: 'POST',
        body: { ...body(getValues()), client_key: clientKey },
      })
      toastSuccess(res.message)
      setClientKey(crypto.randomUUID())
      setPreview(null)
      void queryClient.invalidateQueries({ queryKey: queryKeys.smsCampaign.all() })
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(err, 'ارسال پیامک ممکن نشد.')
    }
  }

  if (isLoading) return <InlineSpinner />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <div className="flex flex-col gap-5">
      <header>
        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          پیامک به ساکنان
        </h1>
        <p className="mt-1 text-small" style={{ color: 'var(--text-tertiary)' }}>
          {data.quotaLabel ?? 'ماهی یک بار'}؛ فقط با الگوهای ثابت، هر ارسال یک واحد از سهمیه.
        </p>
      </header>

      <Card title={`سهمیه‌ی ${data.periodLabel}`}>
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
          <Fact label="سهمیه‌ی پلن" value={data.quotaLabel ?? '—'} />
          <Fact
            label="باقی‌مانده"
            value={
              data.quotaRemaining != null
                ? `${formatNumber(data.quotaRemaining)} بار`
                : data.quotaUsed
                  ? 'سقف امروز پر شد'
                  : 'بی‌سقف ماهانه'
            }
          />
          <Fact label="آخرین ارسال" value={data.usedAt ?? '—'} />
        </div>
      </Card>

      <Card title="ارسال جدید">
        <form
          onChange={() => setPreview(null)}
          onSubmit={handleSubmit(showPreview)}
          className="flex flex-col gap-3"
        >
          <SelectField
            label="الگو"
            options={data.templates.map((row) => ({ value: row.key, label: row.title }))}
            error={errors.template?.message}
            {...register('template')}
          />
          {template && (
            <p
              className="whitespace-pre-wrap rounded-xl px-3 py-2 text-small leading-6"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
            >
              {template.body}
            </p>
          )}
          {template?.billing && (
            <p
              className="flex items-start gap-1.5 text-tiny"
              style={{ color: 'var(--text-tertiary)' }}
            >
              <Info size={13} className="mt-0.5 shrink-0" />
              مبلغ و واحد از روی قبض همین دوره پر می‌شود و پیامک فقط برای واحدهای بدهکار می‌رود.
            </p>
          )}
          {template?.variables.map((variable) => (
            <TextField
              key={variable.name}
              label={variable.label}
              maxLength={30}
              error={errors.values?.[variable.name]?.message}
              {...register(`values.${variable.name}`)}
            />
          ))}
          <SelectField
            label="گیرندگان"
            options={[
              { value: 'all', label: 'همه‌ی ساکنان' },
              { value: 'owners', label: 'همه‌ی مالکان' },
              { value: 'tenants', label: 'همه‌ی مستأجران' },
              { value: 'units', label: 'واحدهای مشخص' },
              { value: 'users', label: 'یک یا چند نفر خاص' },
            ]}
            {...register('audience')}
          />
          {audience === 'units' && (
            <CheckList
              label="واحدها"
              options={data.units}
              value={units}
              onChange={(next) => {
                setUnits(next)
                setPreview(null)
              }}
            />
          )}
          {audience === 'users' && (
            <CheckList
              label="افراد"
              options={data.residents}
              value={people}
              onChange={(next) => {
                setPeople(next)
                setPreview(null)
              }}
            />
          )}
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex items-center justify-center gap-2 rounded-xl border py-2.5 text-body font-semibold disabled:opacity-60"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            {isSubmitting && <Loader2 size={15} className="animate-spin" />}
            پیش‌نمایش
          </button>
        </form>

        {preview && (
          <div className="mt-4 flex flex-col gap-3">
            <div className="grid grid-cols-2 gap-2">
              <Fact label="گیرندگان" value={formatNumber(preview.recipientCount)} />
              <Fact label="مصرف سهمیه" value={`${formatNumber(preview.quotaCost)} واحد`} />
            </div>
            {preview.preview && (
              <p
                className="whitespace-pre-wrap rounded-xl px-3 py-2 text-small leading-6"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
              >
                {preview.preview}
              </p>
            )}
            {preview.blockReason && (
              <p
                className="flex items-center gap-1.5 rounded-xl px-3 py-2 text-small"
                style={{
                  backgroundColor: 'var(--tone-warning-bg)',
                  color: 'var(--tone-warning-fg)',
                }}
              >
                <TriangleAlert size={14} />
                {preview.blockReason}
              </p>
            )}
            <button
              type="button"
              onClick={() => void send()}
              disabled={!preview.canSend}
              className="flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              <Send size={15} />
              ارسال به {formatNumber(preview.recipientCount)} نفر
            </button>
          </div>
        )}
      </Card>

      {data.history.length > 0 && (
        <Card title="ارسال‌های قبلی">
          <ul className="flex flex-col gap-2">
            {data.history.map((row) => (
              <li
                key={row.id}
                className="rounded-xl px-3 py-2.5 text-small"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <div
                  className="flex flex-wrap items-center gap-x-2"
                  style={{ color: 'var(--text-primary)' }}
                >
                  <span className="font-bold">{row.templateTitle ?? row.periodLabel}</span>
                  <span
                    className="flex items-center gap-1"
                    style={{ color: 'var(--text-tertiary)' }}
                  >
                    <CheckCircle2 size={12} />
                    {formatNumber(row.delivered)} از {formatNumber(row.recipients)}
                  </span>
                  {row.failed > 0 && (
                    <span style={{ color: 'var(--color-danger)' }}>
                      {formatNumber(row.failed)} ناموفق
                    </span>
                  )}
                  <span style={{ color: 'var(--text-tertiary)' }}>
                    {[row.audienceLabel, row.sentBy, row.sentAt].filter(Boolean).join(' · ')}
                  </span>
                </div>

                {/* متنِ واقعیِ ارسال‌شده نگه داشته می‌شود، نه قالب */}
                <p className="mt-1 leading-6" style={{ color: 'var(--text-secondary)' }}>
                  {row.template}
                </p>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </div>
  )
}

function Fact({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-xl px-3 py-2" style={{ backgroundColor: 'var(--surface-sunken)' }}>
      <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
        {label}
      </p>
      <p className="mt-0.5 font-bold" style={{ color: 'var(--text-primary)' }}>
        {value}
      </p>
    </div>
  )
}
