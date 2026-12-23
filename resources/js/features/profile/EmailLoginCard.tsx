import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { BadgeCheck, Eye, EyeOff, Loader2, Mail } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { emailPassword, loginEmail } from './emailLoginSchema'
import { InlineCode } from './InlineCode'
import { PasswordStrength } from './PasswordStrength'

const schema = z.object({ email: loginEmail, password: emailPassword })
type Values = z.infer<typeof schema>

/**
 * فرمِ «ورود با ایمیل» (سندِ «اطلاعات کاربری»، بندِ ۳؛ مرحلهٔ ۱۶ · فاز ۴): ایمیل و رمز ← کد به همان ایمیل ← ورودیِ کد
 * **زیرِ همین فرم**. تا تأییدِ کد نه ایمیل عوض می‌شود نه رمز؛ تغییرِ بعدی هم همین راه است.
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
  const [pending, setPending] = useState<(Values & { devCode: string | null }) | null>(null)
  const [visible, setVisible] = useState(false)
  const {
    register,
    handleSubmit,
    reset,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { email: email ?? '', password: '' },
  })
  const password = useWatch({ control, name: 'password' })

  async function request(values: Values) {
    const result = await api<{ message: string; devCode: string | null }>('/profile/email-login', {
      method: 'POST',
      body: values,
    })
    setPending({ ...values, devCode: result.devCode })
    toastSuccess(result.message)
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
      alertError(error, 'ثبتِ ایمیل ممکن نشد.')
    }
  })

  return (
    <Card title="ورود با ایمیل" delay={0.1}>
      <p className="mb-4 text-[13px] leading-7" style={{ color: 'var(--text-secondary)' }}>
        با ثبت ایمیل و رمز عبور می‌توانید علاوه بر ورود با شماره موبایل، از طریق ایمیل نیز وارد حساب
        کاربری خود شوید. این روش کمک می‌کند در صورت تغییر شماره موبایل همچنان به حساب خود دسترسی
        داشته باشید و پس از ورود، شماره‌ی تازه‌تان را ثبت کنید.
      </p>
      {active && email && (
        <p
          className="mb-4 flex flex-wrap items-center gap-1.5 text-[12.5px] font-semibold"
          style={{ color: 'var(--state-success)' }}
        >
          <BadgeCheck size={16} />
          ورود با <bdi dir="ltr">{email}</bdi> فعال است. برای تغییرِ ایمیل یا رمز، هر دو را دوباره
          بنویسید.
        </p>
      )}

      <form onSubmit={(event) => void start(event)} className="flex flex-col gap-4" noValidate>
        <div className="grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
          <TextField
            label="ایمیل"
            type="email"
            autoComplete="email"
            placeholder="name@example.com"
            dir="ltr"
            readOnly={pending !== null}
            error={errors.email?.message}
            {...register('email')}
          />
          <div className="flex flex-col gap-2">
            <TextField
              label="رمز عبور"
              type={visible ? 'text' : 'password'}
              autoComplete="new-password"
              dir="ltr"
              readOnly={pending !== null}
              error={errors.password?.message}
              {...register('password')}
            />
            <button
              type="button"
              onClick={() => setVisible((v) => !v)}
              className="flex w-fit items-center gap-1.5 text-xs font-semibold"
              style={{ color: 'var(--text-secondary)' }}
            >
              {visible ? <EyeOff size={14} /> : <Eye size={14} />}
              {visible ? 'پنهان‌کردنِ رمز' : 'دیدنِ رمز'}
            </button>
          </div>
        </div>
        <PasswordStrength value={password} />

        {pending === null && (
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex w-fit items-center gap-1.5 rounded-xl px-5 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Mail size={15} />}
            دریافتِ کدِ ایمیلی
          </button>
        )}
      </form>

      {pending && (
        <div className="mt-4 max-w-md">
          <InlineCode
            label={`کدِ فرستاده‌شده به ${pending.email}`}
            devCode={pending.devCode}
            onConfirm={async (code) => {
              const result = await api<{ message: string }>('/profile/email-login/verify', {
                method: 'POST',
                body: { code },
              })
              toastSuccess(result.message)
              reset({ email: pending.email, password: '' })
              setPending(null)
              onChanged()
            }}
            onResend={() => request({ email: pending.email, password: pending.password })}
            onCancel={() => setPending(null)}
          />
        </div>
      )}
    </Card>
  )
}
