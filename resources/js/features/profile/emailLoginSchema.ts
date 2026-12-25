import { z } from 'zod'

/*
 * کنارِ خودِ فرم، نه در `shared/lib/validation`: آن ماژول در بارگذاریِ اولِ داشبورد است و این قاعده‌ها فقط در «اطلاعات کاربری».
 */
/** ایمیلِ ورود — همان `App\Support\EmailAddress::PATTERN` ِ سرور؛ همیشه با حروفِ کوچک */
export const EMAIL_PATTERN = /^[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/

export const loginEmail = z
  .string()
  .trim()
  .toLowerCase()
  .min(1, 'ایمیل را وارد کنید.')
  .max(190, 'ایمیل بیش از حد طولانی است.')
  .regex(EMAIL_PATTERN, 'ایمیل معتبر نیست.')

/** حداقلِ طولِ رمز — همان `StrongPassword::MIN` ِ سرور */
export const PASSWORD_MIN = 8

/**
 * نشانه‌های رمزِ قوی، فقط برای نشانگر (`PasswordStrength`). از «جزئیات ۱» (بندِ ۲۳) تنها طولِ حداقلی و نویسه‌های انگلیسی شرط
 * است؛ حرفِ کوچک و بزرگ، عدد و نماد پیشنهادند، نه الزام — ورود با ایمیل به هر حال کدِ ایمیلی هم می‌خواهد.
 */
export const PASSWORD_RULES = [
  { label: 'حداقل ۸ کاراکتر', test: (value: string) => value.length >= PASSWORD_MIN },
  { label: 'حرف کوچک انگلیسی', test: (value: string) => /[a-z]/.test(value) },
  { label: 'حرف بزرگ انگلیسی', test: (value: string) => /[A-Z]/.test(value) },
  { label: 'عدد', test: (value: string) => /\d/.test(value) },
  { label: 'نماد (مثل ! @ #)', test: (value: string) => /[!-/:-@[-`{-~]/.test(value) },
] as const

export const emailPassword = z
  .string()
  .min(1, 'رمز عبور را وارد کنید.')
  .min(PASSWORD_MIN, 'رمز عبور باید حداقل ۸ کاراکتر باشد.')
  .max(72, 'رمز عبور بیش از ۷۲ کاراکتر است.')
  .regex(/^[!-~]*$/, 'رمز عبور فقط با حروف انگلیسی، عدد و نماد نوشته شود.')
