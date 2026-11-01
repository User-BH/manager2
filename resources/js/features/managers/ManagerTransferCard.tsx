import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeftRight, Loader2, Send } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { api, ApiError } from '@/shared/lib/api'
import { confirmAction, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuthStore } from '@/shared/stores/authStore'

/**
 * واگذاریِ مدیریتِ اصلی (مرحلهٔ ۱۴/۱، پ۵): مدیرِ اصلی گیرنده را برمی‌گزیند؛ هر دو نفر با کدِ پیامکیِ **شماره‌ی
 * خودشان** تأیید می‌کنند و گیرنده می‌گوید مدیرِ اصلیِ قبلی مدیرِ فرعی شود یا ساکنِ عادی. جابه‌جایی پس از تأییدِ دوم و
 * یک‌جا در سرور انجام می‌شود.
 */
export interface TransferView {
  id: number
  status: string
  from: string | null
  to: string | null
  role: 'sender' | 'recipient'
  fromConfirmed: boolean
  toConfirmed: boolean
  expiresAt: string
}

const startSchema = z.object({
  user_id: z.coerce.number().min(1, 'گیرنده را برگزینید'),
})
type StartInput = z.input<typeof startSchema>
type StartValues = z.output<typeof startSchema>

const confirmSchema = z.object({
  code: z.string().regex(/^\d{6}$/, 'کدِ شش‌رقمی را وارد کنید'),
  previous_role: z.string().optional(),
})
type ConfirmValues = z.infer<typeof confirmSchema>

export function ManagerTransferCard({
  viewerIsPrimary,
  candidates,
}: {
  viewerIsPrimary: boolean
  candidates: { id: number; name: string; roleLabel: string }[]
}) {
  const queryClient = useQueryClient()
  const { data, refetch } = useQuery({
    queryKey: queryKeys.managers.transfer(),
    queryFn: ({ signal }) =>
      api<{ transfer: TransferView | null }>('/manager-transfer', { signal }),
  })
  const transfer = data?.transfer ?? null

  if (!transfer && !viewerIsPrimary) return null

  async function refresh() {
    await refetch()
    void queryClient.invalidateQueries({ queryKey: queryKeys.managers.all() })
    // نقشِ همین حساب ممکن است عوض شده باشد
    void useAuthStore.getState().refresh()
  }

  return (
    <Card title="واگذاریِ مدیریتِ اصلی">
      {transfer ? (
        <OpenTransfer transfer={transfer} onChanged={() => void refresh()} />
      ) : (
        <StartTransfer candidates={candidates} onStarted={() => void refresh()} />
      )}
    </Card>
  )
}

function StartTransfer({
  candidates,
  onStarted,
}: {
  candidates: { id: number; name: string; roleLabel: string }[]
  onStarted: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<StartInput, unknown, StartValues>({
    resolver: zodResolver(startSchema),
    defaultValues: { user_id: 0 },
  })

  async function onSubmit(values: StartValues) {
    const ok = await confirmAction({
      title: 'مدیریتِ اصلی واگذار شود؟',
      text: 'پس از تأییدِ هر دو نفر با کدِ پیامکی، تنظیمات، مدیران، حسابِ تسویه و اشتراک با گیرنده خواهد بود.',
      confirmLabel: 'ثبتِ درخواست',
    })
    if (!ok) return

    setFormError(null)
    try {
      await api('/managers/transfer', { method: 'POST', body: values })
      toastSuccess('درخواستِ واگذاری ثبت شد.')
      onStarted()
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'ثبتِ درخواست ناموفق بود.')
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-wrap items-end gap-3" noValidate>
      <label className="flex min-w-56 flex-1 flex-col gap-1 text-[13px]">
        <span style={{ color: 'var(--text-secondary)' }}>گیرنده (عضوِ فعالِ همین مجتمع)</span>
        <select {...register('user_id')} className="field">
          <option value={0}>برگزینید…</option>
          {candidates.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name} — {c.roleLabel}
            </option>
          ))}
        </select>
        {errors.user_id && (
          <span role="alert" style={{ color: 'var(--color-danger)' }}>
            {errors.user_id.message}
          </span>
        )}
      </label>
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? (
          <Loader2 size={15} className="animate-spin" />
        ) : (
          <ArrowLeftRight size={15} />
        )}
        واگذاری
      </button>
      {formError && (
        <p role="alert" className="w-full text-sm" style={{ color: 'var(--color-danger)' }}>
          {formError}
        </p>
      )}
    </form>
  )
}

function OpenTransfer({ transfer, onChanged }: { transfer: TransferView; onChanged: () => void }) {
  const [formError, setFormError] = useState<string | null>(null)
  const [codeSent, setCodeSent] = useState<string | null>(null)
  const recipient = transfer.role === 'recipient'
  const mine = recipient ? transfer.toConfirmed : transfer.fromConfirmed
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<ConfirmValues>({
    resolver: zodResolver(confirmSchema),
    defaultValues: { code: '', previous_role: 'sub_manager' },
  })

  async function sendCode() {
    setFormError(null)
    try {
      const result = await api<{ message: string }>(`/manager-transfer/${transfer.id}/code`, {
        method: 'POST',
      })
      setCodeSent(result.message)
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'ارسالِ کد ناموفق بود.')
    }
  }

  async function onSubmit(values: ConfirmValues) {
    setFormError(null)
    try {
      const result = await api<{ message: string }>(`/manager-transfer/${transfer.id}/confirm`, {
        method: 'POST',
        body: recipient ? values : { code: values.code },
      })
      toastSuccess(result.message)
      onChanged()
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'تأیید ناموفق بود.')
    }
  }

  async function cancel() {
    const ok = await confirmAction({
      title: 'درخواستِ واگذاری لغو شود؟',
      confirmLabel: 'لغو کن',
      danger: true,
    })
    if (!ok) return
    try {
      await api(`/manager-transfer/${transfer.id}`, { method: 'DELETE' })
      onChanged()
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'لغو ناموفق بود.')
    }
  }

  return (
    <div
      className="flex flex-col gap-3 text-[13px] leading-6"
      style={{ color: 'var(--text-primary)' }}
    >
      <p>
        {recipient
          ? `${transfer.from} می‌خواهد مدیریتِ اصلیِ مجتمع را به شما بسپارد.`
          : `درخواستِ واگذاریِ مدیریتِ اصلی به ${transfer.to}.`}{' '}
        <span style={{ color: 'var(--text-tertiary)' }}>مهلت تا {transfer.expiresAt}</span>
      </p>
      <p style={{ color: 'var(--text-secondary)' }}>
        تأییدِ فرستنده: {transfer.fromConfirmed ? 'انجام شد' : 'در انتظار'} · تأییدِ گیرنده:{' '}
        {transfer.toConfirmed ? 'انجام شد' : 'در انتظار'}
      </p>

      {!mine && (
        <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3" noValidate>
          {recipient && (
            <fieldset className="flex flex-col gap-1.5">
              <legend className="mb-1" style={{ color: 'var(--text-secondary)' }}>
                مدیرِ اصلیِ فعلی پس از واگذاری:
              </legend>
              <label className="flex items-center gap-2">
                <input type="radio" value="sub_manager" {...register('previous_role')} />
                مدیرِ فرعی (با همه‌ی مجوزها؛ بعداً قابلِ تغییر)
              </label>
              <label className="flex items-center gap-2">
                <input type="radio" value="resident" {...register('previous_role')} />
                ساکنِ عادی (اگر واحدی در این مجتمع دارد)
              </label>
            </fieldset>
          )}
          <div className="flex flex-wrap items-end gap-2">
            <button
              type="button"
              onClick={() => void sendCode()}
              className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
            >
              <Send size={15} />
              ارسالِ کد به شماره‌ی من
            </button>
            <input
              {...register('code')}
              inputMode="numeric"
              autoComplete="one-time-code"
              placeholder="کدِ شش‌رقمی"
              aria-label="کدِ تأیید"
              dir="ltr"
              className="field w-36 text-center tabular-nums"
            />
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isSubmitting && <Loader2 size={15} className="animate-spin" />}
              تأیید
            </button>
          </div>
          {codeSent && <p style={{ color: 'var(--text-tertiary)' }}>{codeSent}</p>}
          {errors.code && (
            <p role="alert" style={{ color: 'var(--color-danger)' }}>
              {errors.code.message}
            </p>
          )}
        </form>
      )}

      {formError && (
        <p role="alert" style={{ color: 'var(--color-danger)' }}>
          {formError}
        </p>
      )}

      <button
        type="button"
        onClick={() => void cancel()}
        className="self-start text-[12.5px] underline underline-offset-4"
        style={{ color: 'var(--color-danger)' }}
      >
        لغوِ درخواست
      </button>
    </div>
  )
}
