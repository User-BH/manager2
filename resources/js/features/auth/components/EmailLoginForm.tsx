import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { motion } from 'framer-motion'
import { Loader2, Lock, Mail, MailCheck } from 'lucide-react'
import { z } from 'zod/mini'
import { CodeEntry } from './CodeEntry'
import { RestrictedField } from './RestrictedField'
import { SlidePuzzle } from './SlidePuzzle'
import { filterAsciiPassword, filterHints } from '@/shared/lib/inputFilters'
import { toastTopError } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import type { CurrentUser } from '@/shared/types'
import { afterSignIn } from '../joinCode'

/** قاعده‌ی قدرتِ رمز عمداً این‌جا نیست: این فرم رمزِ موجود را می‌گیرد، نه رمزِ تازه را */
const schema = z.object({
  email: z
    .string()
    .check(
      z.minLength(1, 'ایمیل را وارد کنید'),
      z.regex(/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/, 'ایمیل معتبر نیست'),
    ),
  password: z.string().check(z.minLength(1, 'رمز عبور را وارد کنید')),
})

type Values = z.infer<typeof schema>

function filterEmail(value: string) {
  const cleaned = value.toLowerCase().replace(/[^a-z0-9._%+@-]/g, '')
  return { value: cleaned, changed: cleaned !== value.toLowerCase() }
}

interface EmailLoginResponse {
  email: string
  dev_code?: string | null
}

/**
 * «ورود با ایمیل» (سندِ «فرم های ورود و ثبت نام»؛ مرحلهٔ ۱۶ · فاز ۴): ایمیل و رمزی که کاربر در «اطلاعات کاربری» ثبت
 * کرده ← بررسی در سرور ← کدِ ایمیلی با تایمر و ارسالِ دوباره ← ورود. هر دو گام در همین فرم‌اند و به صفحه‌ی دیگری نمی‌رود.
 *
 * گامِ دوم همان `login/verify` ِ کدِ پیامکی است؛ سرور از نشست می‌داند کد ایمیلی است یا پیامکی. تنبل‌بار (`rarePages`):
 * بیشترِ ورودها با شماره است.
 */
export function EmailLoginForm() {
  const [pending, setPending] = useState<{ email: string; devCode: string | null } | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [human, setHuman] = useState(false)
  const [credError, setCredError] = useState(false)
  const [puzzleReset, setPuzzleReset] = useState(0)

  const {
    control,
    handleSubmit,
    formState: { errors },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { email: '', password: '' },
  })

  async function onSubmit(values: Values) {
    if (!human) {
      toastTopError('لطفاً ابتدا پازل امنیتی را کامل کنید.')
      return
    }
    setSubmitting(true)
    setCredError(false)
    try {
      const data = await api<EmailLoginResponse>('/login/email', { method: 'POST', body: values })
      setPending({ email: data.email, devCode: data.dev_code ?? null })
    } catch (error) {
      setHuman(false)
      setPuzzleReset((n) => n + 1)
      if (error instanceof ApiError) {
        const wrong = error.fieldError('email')
        if (wrong) setCredError(true)
        toastTopError(wrong ?? error.message)
      } else {
        toastTopError('ارتباط با سرور برقرار نشد.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (pending) {
    return (
      <div className="flex flex-col gap-5" data-testid="email-code-step">
        <div className="flex flex-col items-center gap-2 text-center">
          <span
            className="flex h-12 w-12 items-center justify-center rounded-2xl"
            style={{
              backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 14%, transparent)',
            }}
          >
            <MailCheck size={24} style={{ color: 'var(--color-brand-600)' }} />
          </span>
          <p className="text-[13px] leading-6" style={{ color: 'var(--text-secondary)' }}>
            کد شش‌رقمی به <bdi dir="ltr">{pending.email}</bdi> فرستاده شد و پنج دقیقه معتبر است.
            پوشه‌ی هرزنامه را هم ببینید.
          </p>
        </div>
        <CodeEntry
          initialDevCode={pending.devCode}
          onSubmit={async (code) => {
            await api<{ user: CurrentUser }>('/login/verify', { method: 'POST', body: { code } })
            window.location.replace(afterSignIn())
          }}
          onResend={async () => {
            const data = await api<{ dev_code?: string | null }>('/login/resend', {
              method: 'POST',
            })
            return data.dev_code ?? null
          }}
        />
        <button
          type="button"
          onClick={() => setPending(null)}
          className="text-center text-xs font-semibold"
          style={{ color: 'var(--text-secondary)' }}
        >
          اصلاحِ ایمیل یا رمز
        </button>
      </div>
    )
  }

  return (
    <motion.form
      onSubmit={handleSubmit(onSubmit)}
      initial={{ opacity: 0 }}
      animate={{ opacity: 1 }}
      transition={{ duration: 0.25 }}
      className="flex flex-col gap-3"
      noValidate
    >
      <RestrictedField
        control={control}
        name="email"
        label="ایمیل"
        icon={Mail}
        type="email"
        placeholder="name@example.com"
        dir="ltr"
        autoComplete="email"
        error={errors.email?.message}
        invalid={credError}
        onUserInput={() => setCredError(false)}
        filter={filterEmail}
        hint="ایمیل فقط با حروف انگلیسی، عدد و نشانه‌های مجاز نوشته می‌شود."
      />
      <RestrictedField
        control={control}
        name="password"
        label="رمز عبور"
        icon={Lock}
        type="password"
        placeholder="رمزی که در «اطلاعات کاربری» گذاشته‌اید"
        dir="ltr"
        autoComplete="current-password"
        error={errors.password?.message}
        invalid={credError}
        onUserInput={() => setCredError(false)}
        filter={filterAsciiPassword}
        hint={filterHints.asciiPassword}
      />

      <div
        className="rounded-2xl border p-2.5"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <SlidePuzzle onSolved={setHuman} resetSignal={puzzleReset} />
      </div>

      <button
        type="submit"
        disabled={submitting}
        className="mt-2 flex items-center justify-center gap-2 rounded-xl py-3.5 text-sm font-bold text-white shadow-sm transition-transform duration-200 hover:scale-[1.02] disabled:opacity-70 disabled:hover:scale-100"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {submitting ? <Loader2 size={17} className="animate-spin" /> : <Mail size={17} />}
        {submitting ? 'در حال بررسی...' : 'دریافت کد ایمیلی'}
      </button>
    </motion.form>
  )
}
