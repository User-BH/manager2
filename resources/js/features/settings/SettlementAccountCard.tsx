import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { z } from 'zod'
import { AlertTriangle, CheckCircle2, Clock, Landmark, Loader2, Save } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api, ApiError } from '@/shared/lib/api'
import { toAsciiDigits } from '@/shared/lib/inputFilters'

/** رقمِ کنترلِ شبا را سرور می‌سنجد؛ این‌جا فقط شکل، تا خطای آشکار پیش از رفتن به سرور دیده شود */
const accountSchema = z.object({
  iban: z
    .string()
    .transform((value) => toAsciiDigits(value).replace(/[\s-]/g, '').toUpperCase())
    .refine((value) => /^(IR)?\d{24}$/.test(value), '«IR» و ۲۴ رقمِ شبا را دقیق وارد کنید'),
  holder_name: z
    .string()
    .trim()
    .min(3, 'نامِ صاحبِ حساب را کامل وارد کنید')
    .max(150, 'نام طولانی است'),
})

type AccountInput = z.input<typeof accountSchema>
type AccountValues = z.output<typeof accountSchema>

interface SettlementAccount {
  iban: string
  holderName: string
  status: 'pending' | 'active' | 'rejected' | 'suspended'
  statusLabel: string
  submittedAt: string | null
  reviewedAt: string | null
  reviewNote: string | null
}

interface SettlementResponse {
  account: SettlementAccount | null
  onlineBills: { enabled: boolean; blocker: string | null; sandbox: boolean }
}

const TONE: Record<SettlementAccount['status'], string> = {
  active: 'var(--state-success)',
  pending: 'var(--color-warning)',
  rejected: 'var(--color-danger)',
  suspended: 'var(--color-danger)',
}

/**
 * حسابِ بانکیِ مجتمع برای پرداختِ اینترنتیِ قبض با تسهیم (۲۰۲۶-۱۰-۳۱).
 *
 * پرداختِ ساکنان از درگاهِ سامان ِ ساکنا مستقیم به همین شبا می‌رود. تا بررسی و تأییدِ ساکنا، درگاهِ قبض بسته است و
 * ساکنان کارت‌به‌کارت و «بارگذاریِ رسید» دارند. هر تغییرِ شبا یا صاحبِ حساب دوباره بررسی می‌شود. فرمِ جدا از
 * تنظیمات (و نه داخلِ همان `form`) چون مسیر و تأییدِ دوباره‌ی خودش را دارد.
 */
export function SettlementAccountCard() {
  const { data, refetch } = useQuery({
    queryKey: queryKeys.settings.settlement(),
    queryFn: ({ signal }) => api<SettlementResponse>('/settlement-account', { signal }),
  })
  // پیامِ ذخیره بیرونِ فرم: فرم پس از ذخیره با وضعیتِ تازه از نو ساخته می‌شود و پیامش را با خود می‌برد
  const [message, setMessage] = useState<string | null>(null)

  return (
    <Card
      title="حسابِ بانکی برای پرداختِ اینترنتی (تسهیم)"
      subtitle="پرداختِ اینترنتیِ ساکنان مستقیم به همین شبا واریز می‌شود"
      delay={0.08}
    >
      {/* فرم با هر وضعیتِ تازه از نو ساخته می‌شود تا مقدارِ اولیه همان پاسخِ سرور باشد */}
      <AccountForm
        key={`${data?.account?.iban ?? ''}|${data?.account?.status ?? 'none'}`}
        data={data}
        message={message}
        onSaved={(text) => {
          setMessage(text)
          void refetch()
        }}
        onEdit={() => setMessage(null)}
      />
    </Card>
  )
}

function AccountForm({
  data,
  message,
  onSaved,
  onEdit,
}: {
  data: SettlementResponse | undefined
  message: string | null
  onSaved: (message: string) => void
  onEdit: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<AccountInput, unknown, AccountValues>({
    resolver: zodResolver(accountSchema),
    defaultValues: {
      iban: data?.account?.iban ?? '',
      holder_name: data?.account?.holderName ?? '',
    },
  })

  async function submit(values: AccountValues) {
    setFormError(null)
    onEdit()
    try {
      // رقمِ فارسی، فاصله و خط تیره در طرحِ بالا یکدست شده‌اند؛ سرور هم دوباره یکدست می‌کند
      const result = await api<{ message: string }>('/settlement-account', {
        method: 'PUT',
        body: values,
      })
      onSaved(result.message)
    } catch (caught) {
      if (caught instanceof ApiError && Object.keys(caught.errors).length > 0) {
        for (const [field, messages] of Object.entries(caught.errors)) {
          setError(field as keyof AccountInput, { message: messages[0] })
        }
      } else {
        setFormError(caught instanceof ApiError ? caught.message : 'ارتباط با سرور برقرار نشد.')
      }
    }
  }

  const account = data?.account ?? null

  return (
    <form onSubmit={handleSubmit(submit)} className="flex flex-col gap-4">
      {data && <OnlineStatus {...data.onlineBills} />}

      {account && (
        <div
          className="flex flex-wrap items-center gap-2 text-[12.5px]"
          style={{ color: 'var(--text-secondary)' }}
        >
          <span
            className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold"
            style={{
              color: TONE[account.status],
              backgroundColor: `color-mix(in srgb, ${TONE[account.status]} 12%, transparent)`,
            }}
          >
            {account.status === 'active' ? <CheckCircle2 size={14} /> : <Clock size={14} />}
            {account.statusLabel}
          </span>
          {account.submittedAt && <span>ثبت: {account.submittedAt}</span>}
          {account.reviewNote && <span>— {account.reviewNote}</span>}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <TextField
          label="شماره‌ی شبا"
          dir="ltr"
          inputMode="text"
          autoComplete="off"
          placeholder="IR00 0000 0000 0000 0000 0000 00"
          error={errors.iban?.message}
          {...register('iban')}
        />
        <TextField
          label="نامِ صاحبِ حساب"
          error={errors.holder_name?.message}
          {...register('holder_name')}
        />
      </div>

      <p className="text-[12px] leading-6" style={{ color: 'var(--text-tertiary)' }}>
        پس از ثبت، ساکنا حساب را بررسی و تأیید می‌کند. تا آن زمان و پس از هر تغییرِ شبا، پرداختِ
        اینترنتیِ قبض بسته است و ساکنان کارت‌به‌کارت می‌کنند و رسید را بارگذاری می‌کنند.
      </p>

      {formError && (
        <p role="alert" className="text-sm" style={{ color: 'var(--color-danger)' }}>
          {formError}
        </p>
      )}
      {message && (
        <p role="status" className="text-sm" style={{ color: 'var(--state-success)' }}>
          {message}
        </p>
      )}

      <div>
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          ثبت برای بررسی
        </button>
      </div>
    </form>
  )
}

/** پرداختِ اینترنتیِ قبض باز است یا چرا بسته است (همان پیامِ سرور) */
function OnlineStatus({
  enabled,
  blocker,
  sandbox,
}: {
  enabled: boolean
  blocker: string | null
  sandbox: boolean
}) {
  const tone = enabled ? 'var(--state-success)' : 'var(--color-warning)'

  return (
    <div
      className="flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-[12.5px] leading-6"
      style={{
        borderColor: tone,
        backgroundColor: `color-mix(in srgb, ${tone} 10%, transparent)`,
        color: 'var(--text-primary)',
      }}
    >
      {enabled ? (
        <Landmark size={16} className="mt-0.5 shrink-0" style={{ color: tone }} />
      ) : (
        <AlertTriangle size={16} className="mt-0.5 shrink-0" style={{ color: tone }} />
      )}
      <span>
        {enabled && sandbox
          ? 'پرداختِ اینترنتیِ قبض با درگاهِ آزمایشی است و پولِ واقعی جابه‌جا نمی‌کند. روی سرورِ اصلی پس از تأییدِ همین حساب از تسهیمِ ساکنا می‌رود.'
          : enabled
            ? 'پرداختِ اینترنتیِ قبض فعال است و مبلغ مستقیم به شبای تأییدشده‌ی مجتمع واریز می‌شود.'
            : (blocker ?? 'پرداختِ اینترنتیِ قبض فعلاً بسته است.')}
      </span>
    </div>
  )
}
