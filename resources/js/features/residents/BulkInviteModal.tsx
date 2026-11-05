import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useQuery } from '@tanstack/react-query'
import { Check, Copy, Loader2, Plus, Send, X } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { api } from '@/shared/lib/api'
import { copyText } from '@/shared/lib/clipboard'
import { alertError, toastError } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { ResidentFilters } from './types'

interface Row {
  /** کلیدِ پایدارِ ردیف؛ با حذفِ ردیفِ میانی، ورودیِ ردیف‌های دیگر جابه‌جا نمی‌شود */
  key: number
  phone: string
  role: 'owner' | 'tenant'
  unit_id: string
}

/*
 * ردیف‌ها با `useWatch` و `setValue`، نه `useFieldArray`: آن یکی چانکِ مشترکِ فرم‌ها را ۱٫۳KB بزرگ می‌کند
 * (`bundleBudget.test.ts`). اعتبارِ هر شماره را به‌هرحال سرور ردیف‌به‌ردیف گزارش می‌کند؛ این‌جا فقط جای خالی.
 */
const schema = z
  .object({
    rows: z.custom<Row[]>((value) => Array.isArray(value) && value.length > 0, {
      message: 'دستِ کم یک شماره اضافه کنید',
    }),
    send_sms: z.boolean(),
  })
  .refine((values) => values.rows.every((row) => row.phone.trim() !== '' && row.unit_id !== ''), {
    path: ['rows'],
    message: 'برای هر ردیف شماره و واحد را مشخص کنید.',
  })

type Values = z.infer<typeof schema>

interface RowResult {
  phone: string
  status: 'invited' | 'duplicate' | 'invalid' | 'failed'
  message: string | null
  link: string | null
  sms: 'not_requested' | 'sent' | 'failed' | 'skipped'
}

interface BulkResult {
  message: string
  results: RowResult[]
  smsNote: string | null
}

let nextRowKey = 1

const SMS_LABEL: Record<RowResult['sms'], string | null> = {
  not_requested: null,
  sent: 'پیامک فرستاده شد',
  failed: 'پیامک نرفت',
  skipped: 'پیامک فرستاده نشد',
}

/**
 * دعوت به چند شماره (۱۴/۵؛ سندِ مدیر ۸.۴): چند شماره را می‌چسبانید، هر کدام نقش و واحدِ خودش را می‌گیرد (ساکن بی‌واحد
 * نیست). نتیجه‌ی هر شماره جدا می‌آید و پیوندِ شخصی فقط همین یک بار نشان داده می‌شود. «دعوت ساخته شد» یا «پیامک رفت» یعنی
 * همان؛ عضویت فقط پس از پذیرشِ صاحبِ شماره با کدِ پیامکی است.
 */
export function BulkInviteModal({
  filters,
  onClose,
  onDone,
}: {
  filters: ResidentFilters
  onClose: () => void
  onDone: () => void
}) {
  const [paste, setPaste] = useState('')
  const [outcome, setOutcome] = useState<BulkResult | null>(null)
  const [copied, setCopied] = useState<string | null>(null)

  const options = useQuery({
    queryKey: queryKeys.sentInvitations.bulkOptions(),
    queryFn: ({ signal }) =>
      api<{ maxRows: number; canSendSms: boolean; smsBlockReason: string | null }>(
        '/sent-invitations/bulk',
        { signal },
      ),
  })
  const maxRows = options.data?.maxRows ?? 20

  const {
    register,
    control,
    setValue,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { rows: [], send_sms: false },
  })
  const rows = useWatch({ control, name: 'rows' })
  const setRows = (next: Row[]) => setValue('rows', next, { shouldValidate: false })
  const change = (index: number, patch: Partial<Row>) =>
    setRows(rows.map((row, i) => (i === index ? { ...row, ...patch } : row)))

  function addPasted() {
    const numbers = paste.split(/[\s,،;؛]+/).filter(Boolean)
    const room = maxRows - rows.length
    if (numbers.length > room) toastError(`در هر بار حداکثر ${maxRows} شماره.`)
    setRows([
      ...rows,
      ...numbers
        .slice(0, room)
        .map((phone): Row => ({ key: nextRowKey++, phone, role: 'tenant', unit_id: '' })),
    ])
    setPaste('')
  }

  async function onSubmit(values: Values) {
    try {
      const body = {
        send_sms: values.send_sms,
        rows: values.rows.map(({ phone, role, unit_id }) => ({
          phone,
          role,
          unit_id: Number(unit_id),
        })),
      }
      setOutcome(await api<BulkResult>('/sent-invitations/bulk', { method: 'POST', body }))
      onDone()
    } catch (error) {
      alertError(error, 'ساختِ دعوت‌ها ممکن نشد.')
    }
  }

  async function copy(link: string) {
    if (await copyText(link)) setCopied(link)
    else toastError('کپی ممکن نشد؛ پیوند را دستی بردارید.')
  }

  return (
    <Modal open title="دعوت به چند شماره" onClose={onClose}>
      {outcome ? (
        <div className="flex flex-col gap-3">
          <p className="text-body font-semibold" style={{ color: 'var(--text-primary)' }}>
            {outcome.message}
          </p>
          {outcome.smsNote && (
            <p className="text-small" style={{ color: 'var(--color-danger)' }}>
              {outcome.smsNote}
            </p>
          )}
          <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
            عضویت پس از پذیرشِ صاحبِ هر شماره است. پیوندها دیگر نشان داده نمی‌شوند.
          </p>
          <ul className="flex flex-col gap-2">
            {outcome.results.map((row, index) => (
              <li
                key={row.phone + row.status + String(index)}
                className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-small"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <span className="min-w-0">
                  <span
                    dir="ltr"
                    className="font-bold tabular-nums"
                    style={{ color: 'var(--text-primary)' }}
                  >
                    {row.phone}
                  </span>
                  <span
                    className="ms-2"
                    style={{
                      color:
                        row.status === 'invited' ? 'var(--state-success)' : 'var(--color-danger)',
                    }}
                  >
                    {row.message}
                  </span>
                  {SMS_LABEL[row.sms] && (
                    <span className="ms-2" style={{ color: 'var(--text-tertiary)' }}>
                      · {SMS_LABEL[row.sms]}
                    </span>
                  )}
                </span>
                {row.link && (
                  <button
                    type="button"
                    onClick={() => void copy(row.link as string)}
                    className="flex items-center gap-1 rounded-lg border px-2.5 py-1 font-semibold"
                    style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                  >
                    {copied === row.link ? <Check size={12} /> : <Copy size={12} />}
                    {copied === row.link ? 'کپی شد' : 'کپیِ پیوند'}
                  </button>
                )}
              </li>
            ))}
          </ul>
          <button
            type="button"
            onClick={onClose}
            className="rounded-xl border py-2.5 text-body font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            بستن
          </button>
        </div>
      ) : (
        <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
          <label
            className="flex flex-col gap-1.5 text-body"
            style={{ color: 'var(--text-secondary)' }}
          >
            شماره‌های موبایل (هر خط یکی، یا جدا با فاصله)
            <textarea
              value={paste}
              onChange={(e) => setPaste(e.target.value)}
              rows={3}
              dir="ltr"
              className="field resize-y rounded-xl px-3 py-2 text-body"
            />
          </label>
          <button
            type="button"
            onClick={addPasted}
            className="flex items-center justify-center gap-1.5 self-start rounded-lg border px-3 py-1.5 text-small font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            <Plus size={13} />
            افزودن به فهرست
          </button>

          {rows.map((row, index) => (
            <div key={row.key} className="flex flex-wrap items-center gap-2">
              <input
                value={row.phone}
                onChange={(e) => change(index, { phone: e.target.value })}
                aria-label={`شماره‌ی ردیف ${index + 1}`}
                dir="ltr"
                inputMode="tel"
                className="field min-w-32 flex-1 rounded-lg px-2.5 py-1.5 text-small"
              />
              <select
                value={row.role}
                onChange={(e) => change(index, { role: e.target.value as Row['role'] })}
                aria-label={`نقشِ ردیف ${index + 1}`}
                className="field rounded-lg px-2 py-1.5 text-small"
              >
                <option value="tenant">مستأجر</option>
                <option value="owner">مالک</option>
              </select>
              <select
                value={row.unit_id}
                onChange={(e) => change(index, { unit_id: e.target.value })}
                aria-label={`واحدِ ردیف ${index + 1}`}
                className="field rounded-lg px-2 py-1.5 text-small"
              >
                <option value="">واحد…</option>
                {filters.units.map((unit) => (
                  <option key={unit.id} value={unit.id}>
                    واحد {unit.unit_number}
                  </option>
                ))}
              </select>
              <button
                type="button"
                onClick={() => setRows(rows.filter((_, i) => i !== index))}
                aria-label={`حذفِ ردیف ${index + 1}`}
              >
                <X size={15} style={{ color: 'var(--text-tertiary)' }} />
              </button>
            </div>
          ))}
          {errors.rows?.message && (
            <span className="text-small" style={{ color: 'var(--color-danger)' }}>
              {errors.rows.message}
            </span>
          )}

          {options.data?.canSendSms ? (
            <label
              className="flex items-start gap-2 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <input type="checkbox" {...register('send_sms')} className="mt-0.5" />
              پیامکِ خبر هم برود (یک بار از سهمیه‌ی پیامکِ این ماه). پیوندِ شخصی در پیامک نیست؛
              گیرنده با همان شماره وارد می‌شود و دعوت را در داشبوردش می‌بیند.
            </label>
          ) : (
            options.data?.smsBlockReason && (
              <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                پیامک در دسترس نیست: {options.data.smsBlockReason} پیوندها را خودتان بفرستید.
              </p>
            )
          )}

          <div className="mt-1 flex items-center gap-2">
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex flex-1 items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}
              ساختِ دعوت‌ها
            </button>
            <button
              type="button"
              onClick={onClose}
              className="rounded-xl border px-5 py-2.5 text-body font-semibold"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              انصراف
            </button>
          </div>
        </form>
      )}
    </Modal>
  )
}
