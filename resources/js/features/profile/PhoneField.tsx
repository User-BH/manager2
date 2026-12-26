import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Pencil, Smartphone, X } from 'lucide-react'
import { z } from 'zod'
import { TextField } from '@/shared/ui/Field'
import { Modal } from '@/shared/ui/Modal'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { toEnglishDigits, toPersianDigits } from '@/shared/lib/format'
import { filterIranMobile } from '@/shared/lib/formFilters'
import { MOBILE_PATTERN } from '@/shared/lib/validation'
import { InlineCode } from './InlineCode'
import { useTypingHints } from './useTypingHints'

const schema = z.object({
  phone: z
    .string()
    .trim()
    .transform((value) => toEnglishDigits(value))
    .refine((value) => MOBILE_PATTERN.test(value), 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.'),
})

/**
 * موبایل در فرمِ «اطلاعات شخصی» («جزئیات ۱»، بندِ ۲۳): در حالتِ عادی قفل است. «ویرایش» ← شماره‌ی تازه ← «دریافت کد» ← پنجره‌ی کدِ
 * پیامکی ← تأیید. هیچ رمزی خواسته نمی‌شود؛ شماره فقط با کدی که به **خودِ شماره‌ی تازه** رفته عوض می‌شود و «ذخیره» ِ فرم هرگز شماره
 * نمی‌فرستد.
 */
export function PhoneField({
  currentPhone,
  onChanged,
}: {
  currentPhone: string | null
  onChanged: () => void
}) {
  const [editing, setEditing] = useState(false)
  const [pending, setPending] = useState<{ phone: string; devCode: string | null } | null>(null)
  const { limit, hintFor } = useTypingHints()
  const {
    register,
    handleSubmit,
    setError,
    setFocus,
    reset,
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
  }

  const start = handleSubmit(async ({ phone }) => {
    try {
      await request(phone)
    } catch (error) {
      if (error instanceof ApiError && error.fieldError('phone')) {
        setError('phone', { message: error.fieldError('phone') })
        return
      }
      alertError(error, 'ارسال کد ممکن نشد.')
    }
  })

  function toggle() {
    if (editing) reset({ phone: currentPhone ?? '' })
    setEditing(!editing)
    // ورودیِ `disabled` فوکوس نمی‌گیرد؛ پس از رندرِ بازشده
    if (!editing) setTimeout(() => setFocus('phone'), 0)
  }

  return (
    <div className="flex flex-col gap-2">
      <div className="flex items-start gap-2">
        <div className="min-w-0 flex-1">
          <TextField
            label="شماره موبایل"
            inputMode="tel"
            autoComplete="tel"
            dir="ltr"
            // حسابِ بی شماره (نمونه‌ی Preview) خالیِ بی‌توضیح دیده نمی‌شود
            placeholder={editing ? '۰۹۱۲۳۴۵۶۷۸۹' : 'شماره‌ای ثبت نشده است'}
            disabled={!editing}
            error={errors.phone?.message ?? hintFor('phone')}
            onKeyDown={(event) => {
              if (event.key !== 'Enter') return
              // Enter در این فیلد «ذخیره» ِ فرم نیست: شماره راهِ خودش را دارد
              event.preventDefault()
              if (editing && changed) void start()
            }}
            {...limit('phone', filterIranMobile, register('phone'))}
          />
        </div>
        <button
          type="button"
          onClick={toggle}
          aria-label={editing ? 'انصراف از ویرایش شماره موبایل' : 'ویرایش شماره موبایل'}
          className="mt-[27px] flex min-h-[42px] shrink-0 items-center gap-1.5 rounded-xl border px-3.5 text-[13px] font-bold"
          style={{
            borderColor: 'var(--border-default)',
            color: editing ? 'var(--text-secondary)' : 'var(--color-brand-600)',
          }}
        >
          {editing ? <X size={15} /> : <Pencil size={15} />}
          {editing ? 'انصراف' : 'ویرایش'}
        </button>
      </div>
      {editing && (
        <button
          type="button"
          disabled={isSubmitting || !changed}
          onClick={() => void start()}
          className="flex w-fit items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white disabled:opacity-50"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Smartphone size={15} />}
          دریافت کد برای شماره جدید
        </button>
      )}

      <Modal
        open={pending !== null}
        title="تأیید شماره موبایل جدید"
        onClose={() => setPending(null)}
      >
        {pending && (
          <>
            <p className="mb-4 text-[13px] leading-7" style={{ color: 'var(--text-secondary)' }}>
              کد ۶ رقمی به شماره <bdi className="font-bold">{toPersianDigits(pending.phone)}</bdi>{' '}
              پیامک شد. بعد از تأیید، ورود به حساب با همین شماره انجام می‌شود و دستگاه‌های دیگر از
              حساب خارج می‌شوند.
            </p>
            <InlineCode
              label="کد پیامکی"
              devCode={pending.devCode}
              onConfirm={async (code) => {
                const result = await api<{ message: string }>('/profile/phone/verify', {
                  method: 'POST',
                  body: { code },
                })
                toastSuccess(result.message)
                setPending(null)
                setEditing(false)
                onChanged()
              }}
              onResend={() => request(pending.phone)}
              onCancel={() => setPending(null)}
            />
          </>
        )}
      </Modal>
    </div>
  )
}
