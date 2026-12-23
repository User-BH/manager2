import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Check, Loader2 } from 'lucide-react'
import { z } from 'zod'
import { TextField } from '@/shared/ui/Field'
import { ApiError } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { formatNumber, toEnglishDigits } from '@/shared/lib/format'

const schema = z.object({
  code: z
    .string()
    .trim()
    .transform((value) => toEnglishDigits(value))
    .refine((value) => /^\d{6}$/.test(value), 'کدِ ۶ رقمی را وارد کنید.'),
})

const RESEND_SECONDS = 60

/**
 * ورودیِ کدی که **همان‌جا** باز می‌شود — کنارِ موبایل یا زیرِ فرمِ ایمیل، بی رفتن به صفحه‌ی دیگر (سندِ «اطلاعات کاربری»؛
 * مرحلهٔ ۱۶ · فاز ۴). تایمر و ارسالِ دوباره مثلِ صفحه‌ی ورود.
 *
 * `<form>` ندارد چون کنارِ فیلدِ موبایل درونِ فرمِ دیگری می‌نشیند و فرمِ تودرتو در HTML نیست؛ Enter همان دکمه است.
 */
export function InlineCode({
  label,
  devCode,
  onConfirm,
  onResend,
  onCancel,
}: {
  label: string
  devCode: string | null
  onConfirm: (code: string) => Promise<void>
  onResend: () => Promise<void>
  onCancel: () => void
}) {
  const [cooldown, setCooldown] = useState(RESEND_SECONDS)
  const [resending, setResending] = useState(false)
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<z.input<typeof schema>, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { code: '' },
  })

  useEffect(() => {
    if (cooldown <= 0) return
    const t = setTimeout(() => setCooldown((c) => c - 1), 1000)
    return () => clearTimeout(t)
  }, [cooldown])

  const confirm = handleSubmit(async ({ code }) => {
    try {
      await onConfirm(code)
    } catch (error) {
      if (error instanceof ApiError && error.fieldError('code')) {
        setError('code', { message: error.fieldError('code') })
        return
      }
      alertError(error, 'تأییدِ کد ممکن نشد.')
    }
  })

  async function resend() {
    setResending(true)
    try {
      await onResend()
      setCooldown(RESEND_SECONDS)
    } catch (error) {
      alertError(error, 'ارسالِ دوباره‌ی کد ممکن نشد.')
    } finally {
      setResending(false)
    }
  }

  return (
    <div className="flex flex-col gap-2">
      <TextField
        label={label}
        inputMode="numeric"
        autoComplete="one-time-code"
        maxLength={6}
        dir="ltr"
        error={errors.code?.message}
        onKeyDown={(event) => {
          if (event.key !== 'Enter') return
          event.preventDefault()
          void confirm()
        }}
        {...register('code')}
      />
      {devCode && (
        <p className="text-xs" style={{ color: 'var(--text-tertiary)' }}>
          کدِ محیطِ آزمایشی: {devCode}
        </p>
      )}
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
        <button
          type="button"
          disabled={isSubmitting}
          onClick={() => void confirm()}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Check size={15} />}
          تأییدِ کد
        </button>
        {cooldown > 0 ? (
          <span style={{ color: 'var(--text-tertiary)' }}>
            ارسالِ دوباره تا {formatNumber(cooldown)} ثانیه‌ی دیگر
          </span>
        ) : (
          <button
            type="button"
            disabled={resending}
            onClick={() => void resend()}
            className="py-2 font-semibold disabled:opacity-60"
            style={{ color: 'var(--color-brand-600)' }}
          >
            ارسالِ دوباره‌ی کد
          </button>
        )}
        <button
          type="button"
          onClick={onCancel}
          className="py-2 font-semibold"
          style={{ color: 'var(--text-secondary)' }}
        >
          انصراف
        </button>
      </div>
    </div>
  )
}
