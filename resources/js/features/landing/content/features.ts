import {
  BarChart3,
  Bot,
  CalendarClock,
  ClipboardList,
  FileSignature,
  History,
  Megaphone,
  MessageSquare,
  Receipt,
  ShieldCheck,
  Trees,
  Wallet,
  Wrench,
  type LucideIcon,
} from 'lucide-react'
import content from '@/../content/pages/features.json'

export interface Feature {
  icon: LucideIcon
  title: string
  description: string
  image?: string
  /** شرحِ تصویر برای صفحه‌خوان و جستجوی تصویر */
  alt?: string
}

/**
 * تصویرِ کارت‌های ویژگی («جزئیات ۷»، بندِ ۹): بریده‌ای از صفحه‌ی واقعیِ همان قابلیت در داشبورد، روی زمینه‌ی رنگی. کلید همان `image` در
 * `resources/content/pages/features.json` است.
 */
const featureFiles = import.meta.glob<string>('@/../images/features/*.webp', {
  eager: true,
  query: '?url',
  import: 'default',
})
const featureImages: Record<string, string> = Object.fromEntries(
  Object.entries(featureFiles).map(([path, url]) => [
    path.split('/').pop()?.replace('.webp', '') ?? path,
    url,
  ]),
)

/**
 * دوازده قابلیتِ صفحه‌ی اصلی («جزئیات ۷»، بندِ ۹). متن در `resources/content/pages/features.json` است تا Blade هم همان را در HTML ِ
 * سرور بنویسد (سئو، بندِ ۱۰)؛ آیکون و تصویر این‌جاست.
 *
 * قاعده‌ی متن همان است که بود (R32): هر جمله به چیزی اشاره کند که **واقعاً ساخته شده**.
 */
const ICONS: Record<string, LucideIcon> = {
  bills: Receipt,
  'online-payment': Wallet,
  'services-guard': Wrench,
  incidents: ClipboardList,
  messenger: MessageSquare,
  amenities: Trees,
  calendar: CalendarClock,
  assistant: Bot,
  'ad-spaces': Megaphone,
  finance: BarChart3,
  contracts: FileSignature,
  'unit-history': History,
}

export const features: Feature[] = content.features.map((feature) => ({
  icon: ICONS[feature.id] ?? ShieldCheck,
  title: feature.title,
  description: feature.description,
  image: featureImages[feature.image],
  alt: feature.alt,
}))
