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
 * عکسِ کارت‌های ویژگی («جزئیات ۸»، بندِ ۳): عکسِ واقعیِ مرتبط با موضوعِ هر کارت، نه تصویرِ داشبورد — تصویرِ داشبورد فقط مالِ «تور پنل»
 * است. همه از Unsplash زیرِ Unsplash License (استفاده‌ی تجاری آزاد) با `images.unsplash.com/photo-<شناسه>`، بریده و روی سرورِ خودمان.
 * کلید همان `image` در `resources/content/pages/features.json` است:
 *
 *   bills 1554224155-8d04cb21cd6c · online-payment 1563013544-824ae1b704d3 · services-guard 1621905251189-08b45d6a269e
 *   incidents 1607472586893-edb57bdc0e39 · messenger 1520333789090-1afc82db536a · amenities 1575429198097-0414ec08e8cd
 *   calendar 1633526543814-9718c8922b7a · assistant 1485827404703-89b55fcc595e · ad-spaces 1557858310-9052820906f7
 *   finance 1460925895917-afdab827c52f · contracts 1450101499163-c8848c66ca85 · unit-history 1560518883-ce09059eeffa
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
