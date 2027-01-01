import { z } from 'zod'

/*
 * کنارِ خودِ فرم، نه در `shared/lib/validation`: آن ماژول در بارگذاریِ اولِ داشبورد است و این قاعده‌ها فقط در «اطلاعات کاربری».
 */
/** نام کاربری — همان `App\Support\Username::MEMBER_PATTERN` ِ سرور: فقط حرفِ انگلیسی؛ بزرگ و کوچک یکی است */
export const USERNAME_PATTERN = /^[a-z]{4,32}$/

export const accountUsername = z
  .string()
  .trim()
  .toLowerCase()
  .min(1, 'نام کاربری را وارد کنید.')
  .regex(
    USERNAME_PATTERN,
    'نام کاربری باید ۴ تا ۳۲ حرف انگلیسی باشد، بدون عدد، نماد، فاصله یا حروف فارسی.',
  )

/** حداقلِ طولِ رمز — همان `StrongPassword::MIN` ِ سرور */
export const PASSWORD_MIN = 8

/**
 * نشانه‌های رمزِ قوی، فقط برای نشانگر (`PasswordStrength`). از «جزئیات ۱» (بندِ ۲۳) تنها طولِ حداقلی و نویسه‌های انگلیسی شرط است؛
 * بقیه پیشنهادند. رمزِ حدس‌زدنی (شمارش، تکراری، معروف) را سرور رد می‌کند و پیامش زیرِ همین ورودی می‌نشیند.
 */
export const PASSWORD_RULES = [
  { label: 'حداقل ۸ کاراکتر', test: (value: string) => value.length >= PASSWORD_MIN },
  { label: 'حرف کوچک انگلیسی', test: (value: string) => /[a-z]/.test(value) },
  { label: 'حرف بزرگ انگلیسی', test: (value: string) => /[A-Z]/.test(value) },
  { label: 'عدد', test: (value: string) => /\d/.test(value) },
  { label: 'نماد (مثل ! @ #)', test: (value: string) => /[!-/:-@[-`{-~]/.test(value) },
] as const

export const accountPassword = z
  .string()
  .min(1, 'رمز عبور را وارد کنید.')
  .min(PASSWORD_MIN, 'رمز عبور باید حداقل ۸ کاراکتر باشد.')
  .max(72, 'رمز عبور بیش از ۷۲ کاراکتر است.')
  .regex(/^[!-~]*$/, 'رمز عبور فقط با حروف انگلیسی، عدد و نماد نوشته شود.')

export const credentialsSchema = z
  .object({ username: accountUsername, password: accountPassword, repeat: z.string() })
  .refine((values) => values.password.toLowerCase() !== values.username, {
    path: ['password'],
    message: 'رمز عبور نباید همان نام کاربری باشد.',
  })
  .refine((values) => values.password === values.repeat, {
    path: ['repeat'],
    message: 'تکرار رمز عبور با رمز عبور یکی نیست.',
  })

export type CredentialsValues = z.infer<typeof credentialsSchema>
