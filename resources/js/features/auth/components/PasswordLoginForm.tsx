import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Lock, LogIn, UserRound } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { z } from 'zod/mini'
import { RestrictedField } from './RestrictedField'
import { SlidePuzzle } from './SlidePuzzle'
import { filterAsciiPassword, filterHints, toAsciiDigits } from '@/shared/lib/inputFilters'
import { toastTopError } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import type { CurrentUser } from '@/shared/types'
import { afterSignIn } from '../joinCode'

/**
 * دو شکلِ نام کاربری: `member` همان که کاربر در «اطلاعات کاربری» می‌سازد (فقط حرفِ انگلیسی — `USERNAME_PATTERN` در
 * `credentialsSchema.ts`)، و `system` ِ حساب‌های نمونه‌ی Preview و مدیرانِ سامانه که رقم، نقطه و زیرخط هم دارد. حرفِ بزرگ
 * همان حرفِ کوچک است و هشدار ندارد.
 */
const SHAPES = {
  member: {
    extra: /[^a-z]/g,
    pattern: /^[a-z]{4,32}$/,
    message: 'نام کاربری ۴ تا ۳۲ حرف انگلیسی است',
    hint: 'نام کاربری فقط با حروف انگلیسی نوشته می‌شود.',
  },
  system: {
    extra: /[^a-z0-9._]/g,
    pattern: /^[a-z][a-z0-9._]{2,31}$/,
    message: 'نام کاربری با حرف انگلیسی شروع می‌شود و ۳ تا ۳۲ کاراکتر است',
    hint: 'فقط حروف کوچک انگلیسی، عدد، نقطه و زیرخط.',
  },
} as const

const WRONG = 'نام کاربری یا رمز عبور نادرست است.'

interface LoginResponse {
  user?: CurrentUser
  twoFactorRequired?: boolean
}

/**
 * ورود با نام کاربری و رمز («جزئیات ۸»، بندِ ۶) — یک فرم برای سه در: «ورود با رمز عبور» زیرِ فرمِ شماره، `/auth` ِ Preview و
 * `/auth/admin` (`UsernameLoginPage`).
 *
 * نوعِ شناسه صریح به سرور می‌رود (`identifier_type`)؛ سرور از شکلِ ورودی حدس نمی‌زند. قاعده‌ی قدرتِ رمز عمداً این‌جا نیست:
 * این فرم رمزِ موجود را می‌گیرد، نه رمزِ تازه را.
 */
export function PasswordLoginForm({
  shape = 'member',
  endpoint = '/login',
}: {
  shape?: keyof typeof SHAPES
  endpoint?: '/login' | '/admin/login'
}) {
  const rule = SHAPES[shape]
  const navigate = useNavigate()
  const [schema] = useState(() =>
    z.object({
      username: z
        .string()
        .check(z.minLength(1, 'نام کاربری را وارد کنید'), z.regex(rule.pattern, rule.message)),
      password: z.string().check(z.minLength(1, 'رمز عبور را وارد کنید')),
    }),
  )
  const [submitting, setSubmitting] = useState(false)
  const [human, setHuman] = useState(false)
  const [credError, setCredError] = useState(false)
  const [puzzleReset, setPuzzleReset] = useState(0)

  const {
    control,
    handleSubmit,
    formState: { errors },
  } = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { username: '', password: '' },
  })

  function filterUsername(value: string) {
    const lower = toAsciiDigits(value).toLowerCase()
    const cleaned = lower.replace(rule.extra, '').slice(0, 32)
    return { value: cleaned, changed: cleaned !== lower }
  }

  async function onSubmit(values: z.infer<typeof schema>) {
    if (!human) {
      toastTopError('لطفاً ابتدا پازل امنیتی را کامل کنید.')
      return
    }
    setSubmitting(true)
    setCredError(false)
    try {
      const data = await api<LoginResponse>(endpoint, {
        method: 'POST',
        body: endpoint === '/login' ? { identifier_type: 'username', ...values } : values,
      })
      // مدیرِ سامانه: گامِ دوم کدِ برنامه‌ی Authenticator — نه پیامک
      if (data.twoFactorRequired) {
        void navigate('/auth/two-factor', { replace: true, state: { fromPassword: true } })
        return
      }
      if (data.user) window.location.replace(afterSignIn())
    } catch (error) {
      setHuman(false)
      setPuzzleReset((n) => n + 1)
      if (error instanceof ApiError) {
        const message =
          error.fieldError('username') ?? error.fieldError('password') ?? error.message
        if (message === WRONG) setCredError(true)
        toastTopError(message)
      } else {
        toastTopError('ارتباط با سرور برقرار نشد.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3" noValidate>
      <RestrictedField
        control={control}
        name="username"
        label="نام کاربری"
        icon={UserRound}
        placeholder="نام کاربری"
        dir="ltr"
        autoComplete="username"
        error={errors.username?.message}
        invalid={credError}
        onUserInput={() => setCredError(false)}
        filter={filterUsername}
        hint={rule.hint}
      />
      <RestrictedField
        control={control}
        name="password"
        label="رمز عبور"
        icon={Lock}
        type="password"
        placeholder="رمز عبور خود را وارد کنید"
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
        {submitting ? <Loader2 size={17} className="animate-spin" /> : <LogIn size={17} />}
        {submitting ? 'در حال ورود...' : 'ورود به پنل'}
      </button>
    </form>
  )
}
