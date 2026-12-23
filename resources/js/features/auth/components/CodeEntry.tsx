import { useEffect, useState } from 'react'
import { Loader2 } from 'lucide-react'
import { ApiError } from '@/shared/lib/api'
import { OtpBoxes } from './OtpBoxes'

const RESEND_SECONDS = 60

/**
 * گامِ کدِ یک‌بارمصرف — یکی برای کدِ پیامکی و کدِ ایمیلی (مرحلهٔ ۱۶ · فاز ۴؛ سند: «همان صفحه‌ی کد، با تایمر و ارسالِ
 * دوباره»). شش خانه، ارسالِ خودکار با رقمِ آخر، و شمارشِ معکوس تا ارسالِ دوباره.
 *
 * `onSubmit` و `onResend` خطا را پرتاب می‌کنند و همین‌جا زیرِ خانه‌ها نشان داده می‌شود؛ `onResend` کدِ محیطِ آزمایشی را
 * برمی‌گرداند (در محصول همیشه null).
 */
export function CodeEntry({
  onSubmit,
  onResend,
  initialDevCode = null,
}: {
  onSubmit: (code: string) => Promise<void>
  onResend: () => Promise<string | null>
  initialDevCode?: string | null
}) {
  const [code, setCode] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [resending, setResending] = useState(false)
  const [cooldown, setCooldown] = useState(RESEND_SECONDS)
  const [devCode, setDevCode] = useState<string | null>(initialDevCode)

  useEffect(() => {
    if (cooldown <= 0) return
    const t = setTimeout(() => setCooldown((c) => c - 1), 1000)
    return () => clearTimeout(t)
  }, [cooldown])

  async function submit(value: string) {
    if (submitting) return
    setSubmitting(true)
    setError(null)
    try {
      await onSubmit(value)
    } catch (err) {
      setError(
        err instanceof ApiError
          ? (err.fieldError('code') ?? err.message)
          : 'ارتباط با سرور برقرار نشد.',
      )
      setCode('')
    } finally {
      setSubmitting(false)
    }
  }

  async function resend() {
    setError(null)
    setResending(true)
    try {
      setDevCode(await onResend())
      setCooldown(RESEND_SECONDS)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'ارسال مجدد کد ممکن نشد.')
    } finally {
      setResending(false)
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <OtpBoxes
        value={code}
        onChange={setCode}
        onComplete={(value) => void submit(value)}
        disabled={submitting}
        hasError={Boolean(error)}
        // autoFocus آگاهانه است: کاربر همین لحظه درخواستِ کد کرده و تنها کارِ این گام
        // واردکردنِ همان کد است؛ فوکوس را از جای دیگری نمی‌دزدد.
        // eslint-disable-next-line jsx-a11y/no-autofocus
        autoFocus
      />

      {submitting && (
        <div
          className="flex items-center justify-center gap-2 text-[13px]"
          style={{ color: 'var(--text-secondary)' }}
        >
          <Loader2 size={15} className="animate-spin" />
          در حال تایید…
        </div>
      )}

      {error && (
        <p
          role="alert"
          className="text-center text-[12.5px]"
          style={{ color: 'var(--color-danger)' }}
        >
          {error}
        </p>
      )}

      {/* در حالت تست، کد روی صفحه نشان داده می‌شود */}
      {devCode && (
        <p className="text-center text-[11.5px]" style={{ color: 'var(--text-tertiary)' }}>
          کد تست: <span className="font-mono font-bold">{devCode}</span>
        </p>
      )}

      <div className="text-center text-[12.5px]" style={{ color: 'var(--text-tertiary)' }}>
        {cooldown > 0 ? (
          <span>ارسال مجدد کد تا {cooldown} ثانیه دیگر</span>
        ) : (
          <button
            type="button"
            onClick={() => void resend()}
            disabled={resending}
            className="font-semibold disabled:opacity-60"
            style={{ color: 'var(--color-brand-600)' }}
          >
            ارسال مجدد کد
          </button>
        )}
      </div>
    </div>
  )
}
