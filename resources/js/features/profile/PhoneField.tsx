import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Smartphone } from 'lucide-react'
import { z } from 'zod'
import { TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { toEnglishDigits } from '@/shared/lib/format'
import { MOBILE_PATTERN } from '@/shared/lib/validation'
import { InlineCode } from './InlineCode'

const schema = z.object({
  phone: z
    .string()
    .trim()
    .transform((value) => toEnglishDigits(value))
    .refine((value) => MOBILE_PATTERN.test(value), 'شماره باید به شکل ۰۹xxxxxxxxx باشد.'),
})

/**
 * موبایل در فرمِ «اطلاعات شخصی» (مرحلهٔ ۹؛ از ۱۶/۴ همین‌جا و نه کارتِ جدا — سند: «اینپوتِ کد دقیقاً کنارِ اینپوتِ موبایل»).
 *
 * شماره‌ی تازه ← سرور تأییدِ دوباره می‌خواهد (پنجره‌اش را `api()` باز می‌کند) ← کد به شماره‌ی تازه ← ورودیِ کد کنارِ همین
 * فیلد. شماره فقط پس از تأییدِ کد عوض می‌شود و دستگاه‌های دیگر خارج می‌شوند؛ «ذخیره» ِ فرم هرگز شماره نمی‌فرستد.
 */
export function PhoneField({
  currentPhone,
  onChanged,
}: {
  currentPhone: string | null
  onChanged: () => void
}) {
  const [pending, setPending] = useState<{ phone: string; devCode: string | null } | null>(null)
  const {
    register,
    handleSubmit,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = useForm<z.input<typeof schema>, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { phone: currentPhone ?? '' },
  })
  const typed = useWatch({ control, name: 'phone' })
  const changed = toEnglishDigits(typed.trim()) !== (currentPhone ?? '')

  async function request(phone: string) {
    const result = await api<{ message: string; devCode: string | null }>('/profile/phone', {
      method: 'POST',
      body: { phone },
    })
    setPending({ phone, devCode: result.devCode })
    toastSuccess(result.message)
  }

  const start = handleSubmit(async ({ phone }) => {
    try {
      await request(phone)
    } catch (error) {
      if (error instanceof ApiError && error.fieldError('phone')) {
        setError('phone', { message: error.fieldError('phone') })
        return
      }
      alertError(error, 'شروعِ تغییرِ شماره ممکن نشد.')
    }
  })

  return (
    <div className="grid grid-cols-1 items-start gap-4 sm:col-span-2 sm:grid-cols-2">
      <div className="flex flex-col gap-2">
        <TextField
          label="شماره موبایل"
          inputMode="tel"
          autoComplete="tel"
          dir="ltr"
          readOnly={pending !== null}
          error={errors.phone?.message}
          onKeyDown={(event) => {
            if (event.key !== 'Enter') return
            // Enter در این فیلد «ذخیره» ِ فرم نیست: شماره راهِ خودش را دارد
            event.preventDefault()
            if (changed) void start()
          }}
          {...register('phone')}
        />
        {pending === null && changed && (
          <button
            type="button"
            disabled={isSubmitting}
            onClick={() => void start()}
            className="flex w-fit items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting ? (
              <Loader2 size={15} className="animate-spin" />
            ) : (
              <Smartphone size={15} />
            )}
            دریافتِ کد برای شماره‌ی تازه
          </button>
        )}
      </div>

      {pending ? (
        <InlineCode
          label={`کدِ پیامک‌شده به ${pending.phone}`}
          devCode={pending.devCode}
          onConfirm={async (code) => {
            const result = await api<{ message: string }>('/profile/phone/verify', {
              method: 'POST',
              body: { code },
            })
            toastSuccess(result.message)
            setPending(null)
            onChanged()
          }}
          onResend={() => request(pending.phone)}
          onCancel={() => setPending(null)}
        />
      ) : (
        <p className="text-xs leading-6 sm:pt-8" style={{ color: 'var(--text-tertiary)' }}>
          برای تغییر، شماره‌ی تازه را بنویسید؛ پس از تأییدِ کدِ پیامکی عوض می‌شود.
        </p>
      )}
    </div>
  )
}
