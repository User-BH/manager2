import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { BadgeCheck, Eye, EyeOff, Loader2, Mail, Pencil, X } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { Modal } from '@/shared/ui/Modal'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { filterEmail } from '@/shared/lib/inputFilters'
import { filterVisibleAscii } from '@/shared/lib/formFilters'
import { emailPassword, loginEmail, PASSWORD_MIN } from './emailLoginSchema'
import { InlineCode } from './InlineCode'
import { PasswordStrength } from './PasswordStrength'
import { useTypingHints } from './useTypingHints'
import { toPersianDigits } from '@/shared/lib/format'

const schema = z
  .object({ email: loginEmail, password: emailPassword, repeat: z.string() })
  .refine((values) => values.password === values.repeat, {
    path: ['repeat'],
    message: 'تکرار رمز عبور با رمز عبور یکی نیست.',
  })
type Values = z.infer<typeof schema>

const MASK = '••••••••'

/**
 * فرمِ «ایمیل و رمز عبور» («جزئیات ۱»، بندِ ۲۳): ایمیل، رمز و تکرارِ رمز ← «ثبت» ← پنجره‌ی کدِ ایمیلی ← تأیید. تا تأییدِ کد هیچ‌کدام
 * عوض نمی‌شود. پس از ثبت، ورودی‌ها قفل‌اند تا «ویرایش» زده شود؛ تغییرِ بعدی هم همین راه است.
 */
export function EmailLoginCard({
  email,
  active,
  onChanged,
}: {
  email: string | null
  active: boolean
  onChanged: () => void
}) {
  const [editing, setEditing] = useState(false)
  const [pending, setPending] = useState<(Values & { devCode: string | null }) | null>(null)
  const [visible, setVisible] = useState(false)
  const { limit, hintFor } = useTypingHints()
  const {
    register,
    handleSubmit,
    reset,
    setError,
    getValues,
    trigger,
    control,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    mode: 'onTouched',
    defaultValues: { email: email ?? '', password: '', repeat: '' },
  })
  const password = useWatch({ control, name: 'password' })
  const locked = active && !editing

  async function request(values: Values) {
    const result = await api<{ message: string; devCode: string | null }>('/profile/email-login', {
      method: 'POST',
      body: { email: values.email, password: values.password },
    })
    setPending({ ...values, devCode: result.devCode })
  }

  const start = handleSubmit(async (values) => {
    try {
      await request(values)
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        Object.entries(error.errors).forEach(([field, messages]) => {
          setError(field as keyof Values, { message: messages[0] })
        })
        return
      }
      alertError(error, 'ثبت ایمیل ممکن نشد.')
    }
  })

  function toggle() {
    reset({ email: email ?? '', password: '', repeat: '' })
    setEditing(!editing)
  }

  return (
    <Card title="ایمیل و رمز عبور" delay={0.1}>
      <p className="mb-4 text-[13px] leading-7" style={{ color: 'var(--text-secondary)' }}>
        اگر موبایلتان همراهتان نیست یا شماره‌تان عوض شده است، می‌توانید با ایمیل و رمز عبور وارد
        حساب خود شوید. برای فعال شدن این روش، ایمیل و یک رمز عبور ثبت کنید.
      </p>
      {active && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <span
            className="flex items-center gap-1.5 text-[12.5px] font-semibold"
            style={{ color: 'var(--state-success)' }}
          >
            <BadgeCheck size={16} />
            ورود با ایمیل فعال است.
          </span>
          <button
            type="button"
            onClick={toggle}
            aria-label={editing ? 'انصراف از ویرایش ایمیل و رمز' : 'ویرایش ایمیل و رمز'}
            className="flex min-h-10 items-center gap-1.5 rounded-xl border px-4 text-[13px] font-bold"
            style={{
              borderColor: 'var(--border-default)',
              color: editing ? 'var(--text-secondary)' : 'var(--color-brand-600)',
            }}
          >
            {editing ? <X size={15} /> : <Pencil size={15} />}
            {editing ? 'انصراف' : 'ویرایش'}
          </button>
        </div>
      )}

      <form onSubmit={(event) => void start(event)} className="flex flex-col gap-4" noValidate>
        <TextField
          label="ایمیل"
          // `email` جای نشانگر را به پالایه نمی‌دهد
          type="text"
          inputMode="email"
          autoComplete="email"
          autoCapitalize="none"
          spellCheck={false}
          placeholder="name@example.com"
          dir="ltr"
          disabled={locked}
          error={errors.email?.message ?? hintFor('email')}
          {...limit('email', filterEmail, register('email'))}
        />

        {!locked && (
          <p className="text-[12.5px] leading-6" style={{ color: 'var(--text-tertiary)' }}>
            رمز عبور حداقل {toPersianDigits(PASSWORD_MIN)} کاراکتر باشد. می‌توانید از حروف کوچک و
            بزرگ انگلیسی، عدد و نماد استفاده کنید.
          </p>
        )}
        <div className="grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
          <TextField
            label="رمز عبور"
            type={visible ? 'text' : 'password'}
            autoComplete="new-password"
            dir="ltr"
            disabled={locked}
            placeholder={locked ? MASK : undefined}
            error={errors.password?.message ?? hintFor('password')}
            {...limit(
              'password',
              filterVisibleAscii,
              register('password', {
                // تکرار فقط وقتی دوباره سنجیده می‌شود که نوشته شده باشد؛ وگرنه پیش از لمس شدن قرمز می‌شد و با پاک شدنِ
                // خطا فرم می‌پرید و کلیکِ «ثبت» گم می‌شد
                onChange: () => {
                  if (getValues('repeat') !== '') void trigger('repeat')
                },
              }),
            )}
          />
          <TextField
            label="تکرار رمز عبور"
            type={visible ? 'text' : 'password'}
            autoComplete="new-password"
            dir="ltr"
            disabled={locked}
            placeholder={locked ? MASK : undefined}
            error={errors.repeat?.message ?? hintFor('repeat')}
            {...limit('repeat', filterVisibleAscii, register('repeat'))}
          />
        </div>
        {!locked && (
          <>
            <button
              type="button"
              onClick={() => setVisible((v) => !v)}
              className="flex w-fit items-center gap-1.5 text-xs font-semibold"
              style={{ color: 'var(--text-secondary)' }}
            >
              {visible ? <EyeOff size={14} /> : <Eye size={14} />}
              {visible ? 'پنهان کردن رمز' : 'دیدن رمز'}
            </button>
            <PasswordStrength value={password} />
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex w-fit items-center gap-1.5 rounded-xl px-5 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Mail size={15} />}
              ثبت ایمیل و رمز عبور
            </button>
          </>
        )}
      </form>

      <Modal open={pending !== null} title="تأیید ایمیل" onClose={() => setPending(null)}>
        {pending && (
          <>
            <p className="mb-4 text-[13px] leading-7" style={{ color: 'var(--text-secondary)' }}>
              کد ۶ رقمی به <bdi className="break-all font-bold">{pending.email}</bdi> فرستاده شد.
              اگر ایمیل را نمی‌بینید، پوشه‌ی هرزنامه را هم نگاه کنید.
            </p>
            <InlineCode
              label="کد ایمیلی"
              devCode={pending.devCode}
              onConfirm={async (code) => {
                const result = await api<{ message: string }>('/profile/email-login/verify', {
                  method: 'POST',
                  body: { code },
                })
                toastSuccess(result.message)
                reset({ email: pending.email, password: '', repeat: '' })
                setPending(null)
                setEditing(false)
                onChanged()
              }}
              onResend={() => request(pending)}
              onCancel={() => setPending(null)}
            />
          </>
        )}
      </Modal>
    </Card>
  )
}
