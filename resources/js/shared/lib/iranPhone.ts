import { z } from 'zod'
import { toAsciiDigits } from './inputFilters'

/** همان `Phone::CONTACT` ِ سرور: موبایلِ ایرانی، تلفنِ ثابت با کدِ شهر، یا ثابتِ هشت‌رقمیِ بی کد */
const CONTACT = /^(?:09\d{9}|0[1-8]\d{9}|[1-9]\d{7})$/

/** فقط رقم؛ پیش‌شماره‌ی کشور `0` می‌شود و بیش از یازده رقم پذیرفته نیست */
export function cleanPhone(input: string): string {
  return toAsciiDigits(input)
    .replace(/\D/g, '')
    .replace(/^(?:0098|98(?=\d{10}))/, '0')
    .replace(/^00+/, '0')
    .slice(0, 11)
}

/** فیلدِ «شماره موبایل یا شماره دفتر» («جزئیات ۵»، بندِ ۶) */
export const contactPhone = z
  .string()
  .transform(cleanPhone)
  .refine(
    (value) => CONTACT.test(value),
    'شماره موبایل (مثل 09123456789) یا شماره دفتر با کد شهر (مثل 02188776655) بنویسید',
  )
