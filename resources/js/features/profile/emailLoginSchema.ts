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

/**
 * رمزِ «ورود با ایمیل» (سندِ «اطلاعات کاربری»؛ مرحلهٔ ۱۶ · فاز ۴) — همان `App\Support\StrongPassword` ِ سرور. فهرست، نه یک
 * regex: همین قاعده‌ها نشانگرِ قدرت را هم می‌سازند (`PasswordStrength`)، پس آن‌چه کاربر سبز می‌بیند همان است که پذیرفته
 * می‌شود.
 */
export const PASSWORD_RULES = [
  { label: 'حداقل ۸ کاراکتر', test: (value: string) => value.length >= 8 },
  { label: 'حرف کوچک انگلیسی', test: (value: string) => /[a-z]/.test(value) },
  { label: 'حرف بزرگ انگلیسی', test: (value: string) => /[A-Z]/.test(value) },
  { label: 'عدد', test: (value: string) => /\d/.test(value) },
  { label: 'نماد (مثل ! @ #)', test: (value: string) => /[!-/:-@[-`{-~]/.test(value) },
] as const

export const emailPassword = z
  .string()
  .min(1, 'رمز عبور را وارد کنید.')
  .max(72, 'رمز عبور بیش از ۷۲ کاراکتر است.')
  .regex(/^[!-~]*$/, 'رمز عبور فقط با حروف انگلیسی، رقم و نماد نوشته شود.')
  .superRefine((value, ctx) => {
    const missing = PASSWORD_RULES.filter((rule) => !rule.test(value)).map((rule) => rule.label)
    if (missing.length > 0) {
      ctx.addIssue({
        code: 'custom',
        message: `رمز باید این‌ها را هم داشته باشد: ${missing.join('، ')}.`,
      })
    }
  })
