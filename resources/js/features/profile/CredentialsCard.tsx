import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { BadgeCheck, Eye, EyeOff, KeyRound, Loader2, Pencil, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { filterUsername, filterVisibleAscii } from '@/shared/lib/formFilters'
import { credentialsSchema, type CredentialsValues, PASSWORD_MIN } from './credentialsSchema'
import { PasswordStrength } from './PasswordStrength'
import { useTypingHints } from './useTypingHints'
import { toPersianDigits } from '@/shared/lib/format'

const MASK = '••••••••'

/**
 * فرمِ «نام کاربری و رمز عبور» («جزئیات ۸»، بندِ ۶): راهِ دومِ ورود، کنارِ موبایل و کدِ پیامکی. پس از ثبت، ورودی‌ها قفل‌اند تا
 * «ویرایش» زده شود؛ تغییرِ بعدی هم همین راه است.
 */
export function CredentialsCard({
  username,
  active,
  onChanged,
}: {
  username: string | null
  active: boolean
  onChanged: () => void
}) {
  const [editing, setEditing] = useState(false)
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
  } = useForm<CredentialsValues>({
    resolver: zodResolver(credentialsSchema),
    mode: 'onTouched',
    defaultValues: { username: username ?? '', password: '', repeat: '' },
  })
  const password = useWatch({ control, name: 'password' })
  const locked = active && !editing

  const save = handleSubmit(async ({ username: name, password: secret }) => {
    try {
      // نشستِ قدیمی اول «تأیید دوباره» می‌خواهد؛ `api` پنجره‌اش را خودش باز می‌کند و همین درخواست را دوباره می‌فرستد
      const result = await api<{ message: string; username: string }>('/profile/credentials', {
        method: 'PUT',
        body: { username: name, password: secret },
      })
      toastSuccess(result.message)
      reset({ username: result.username, password: '', repeat: '' })
      setEditing(false)
      onChanged()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        Object.entries(error.errors).forEach(([field, messages]) => {
          setError(field as keyof CredentialsValues, { message: messages[0] })
        })
        return
      }
      alertError(error, 'ثبت نام کاربری و رمز ممکن نشد.')
    }
  })

  function toggle() {
    reset({ username: username ?? '', password: '', repeat: '' })
    setEditing(!editing)
  }

  return (
    <Card title="نام کاربری و رمز عبور" delay={0.1}>
      <p className="mb-4 text-[13px] leading-7" style={{ color: 'var(--text-secondary)' }}>
        با نام کاربری و رمز عبور، بدون کد پیامکی هم وارد حساب خود می‌شوید؛ مثلاً وقتی موبایلتان
        همراهتان نیست یا شماره‌تان عوض شده است.
      </p>
      {active && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <span
            className="flex items-center gap-1.5 text-[12.5px] font-semibold"
            style={{ color: 'var(--state-success)' }}
          >
            <BadgeCheck size={16} />
            ورود با رمز عبور فعال است.
          </span>
          <button
            type="button"
            onClick={toggle}
            aria-label={editing ? 'انصراف از ویرایش نام کاربری و رمز' : 'ویرایش نام کاربری و رمز'}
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

      <form onSubmit={(event) => void save(event)} className="flex flex-col gap-4" noValidate>
        <TextField
          label="نام کاربری"
          type="text"
          autoComplete="username"
          autoCapitalize="none"
          spellCheck={false}
          placeholder="alirezaei"
          dir="ltr"
          disabled={locked}
          error={errors.username?.message ?? hintFor('username')}
          {...limit('username', filterUsername, register('username'))}
        />

        {!locked && (
          <p className="text-[12.5px] leading-6" style={{ color: 'var(--text-tertiary)' }}>
            نام کاربری باید فقط با حروف انگلیسی نوشته شود (۴ تا ۳۲ حرف)؛ عدد، نماد، فاصله و حروف
            فارسی مجاز نیست.
            <br />
            رمز عبور حداقل {toPersianDigits(PASSWORD_MIN)} کاراکتر انگلیسی باشد. می‌توانید از حروف
            کوچک و بزرگ، عدد و نماد استفاده کنید.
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
              {isSubmitting ? (
                <Loader2 size={15} className="animate-spin" />
              ) : (
                <KeyRound size={15} />
              )}
              ثبت نام کاربری و رمز عبور
            </button>
          </>
        )}
      </form>
    </Card>
  )
}
