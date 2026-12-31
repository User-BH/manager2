import { BarChart3, Bell, type LucideIcon, ShieldCheck } from 'lucide-react'

export interface Stat {
  value: string
  label: string
}

export const stats: Stat[] = [
  { value: '+۲۵۰', label: 'مجتمع فعال' },
  { value: '+۳۰هزار', label: 'واحد فعال' },
  { value: '۹۸٪', label: 'رضایت مدیران' },
  { value: '۲۴/۷', label: 'دسترسی به پنل' },
]

export interface Testimonial {
  name: string
  role: string
  quote: string
  /*
   * ─── چرا `avatar` حذف شد (R33) ─────────────────────────────────────────
   * آواتار حالا از روی **نام** ساخته می‌شود (`ContactAvatar`)، پس نگه‌داشتنِ
   * مسیرِ فایل در داده فقط یک نقطه‌ی دیگر برای ناهماهنگی بود.
   */
}

export const testimonials: Testimonial[] = [
  {
    name: 'مهندس رضایی',
    role: 'مدیر مجتمع آرمان',
    quote: 'پیگیری شارژها و هزینه‌ها از وقتی این پنل رو گرفتیم چند برابر شفاف‌تر شده.',
  },
  {
    name: 'خانم احمدی',
    role: 'مدیر مجتمع نگین',
    quote: 'ساکنین خودشون وضعیت پرداختی‌هاشون رو می‌بینن و دیگه تماس‌های تکراری نداریم.',
  },
  {
    name: 'آقای کریمی',
    role: 'مدیر مجتمع پردیس',
    quote: 'بخش پیام‌رسان داخلی ارتباط با ساکنین رو خیلی ساده‌تر کرده.',
  },
]

export const heroHighlights: { icon: LucideIcon; label: string }[] = [
  { icon: Bell, label: 'اطلاع‌رسانی آنی' },
  { icon: BarChart3, label: 'گزارش‌های دقیق' },
  { icon: ShieldCheck, label: 'امنیت بالا' },
]
