import {
  CalendarPlus,
  CalendarRange,
  Gavel,
  Inbox,
  Megaphone,
  MessageSquareWarning,
  PenLine,
  Plus,
  ScrollText,
  Send,
  ShieldCheck,
  Wrench,
} from 'lucide-react'
import { PageHeader, SectionCards, type SectionCard } from '@/shared/ui/Card'
import { useDocumentTitle } from '@/shared/hooks'
import { FeatureGate, useManages } from './communityParts'

/** «کارتِ دوم برای واحد غیرفعال است، مگر اینکه مدیر آن را سپرده باشد» (سندِ واحد، امورِ عمومی) */
const CLOSED = 'این کار با مدیر مجتمع است؛ اگر آن را به شما بسپارد همین‌جا باز می‌شود.'

function Home({
  title,
  text,
  permission,
  cards,
}: {
  title: string
  text: string
  permission: string
  /** آخرین کارت همان «ایجاد…» است */
  cards: (manages: boolean) => SectionCard[]
}) {
  useDocumentTitle(title)
  const manages = useManages(permission)
  const list = cards(manages).map((card) =>
    card.to.endsWith('/manage') && !manages ? { ...card, disabled: CLOSED } : card,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} text={text} />
      <SectionCards cards={list} />
    </div>
  )
}

export const ServicesHome = () => (
  <Home
    title="سرویس‌های دوره‌ای"
    text="نظافت، آسانسور، موتورخانه و هر کارِ تکرارشونده؛ هر برنامه خودکار روی تقویم می‌نشیند."
    permission="periodic_services"
    cards={() => [
      {
        to: '/services/list',
        icon: Wrench,
        title: 'سرویس‌های دوره‌ای',
        text: 'برنامه‌ی سرویس‌ها با مجری، شماره‌ی تماس، ساعت و امتیازِ ساکنان.',
      },
      {
        to: '/services/manage',
        icon: CalendarPlus,
        title: 'ایجاد سرویس دوره‌ای',
        text: 'ثبت، ویرایش، توقف و حذفِ سرویس‌ها و رسیدگی به گزارش‌های مشکل.',
      },
    ]}
  />
)

export const GuardsHome = () => (
  <Home
    title="نگهبانی"
    text="نگهبانان مجتمع، شیفت‌های امروز و روزهای بعد."
    permission="guards"
    cards={() => [
      {
        to: '/guards/list',
        icon: ShieldCheck,
        title: 'نگهبانی',
        text: 'نگهبانان با تصویر، شماره‌ی کاری، ساعتِ شیفت و امتیازِ ساکنان.',
      },
      {
        to: '/guards/manage',
        icon: CalendarPlus,
        title: 'ایجاد نگهبانی',
        text: 'ثبتِ نگهبان و چیدنِ شیفت‌ها؛ تداخلِ شیفت پذیرفته نمی‌شود.',
      },
    ]}
  />
)

export const AnnouncementsHome = () => (
  <Home
    title="اطلاعیه‌ها"
    text="خبرهای مجتمع با تاریخ، ساعت و گیرنده‌ها."
    permission="announcements"
    cards={() => [
      {
        to: '/announcements/list',
        icon: Megaphone,
        title: 'اطلاعیه‌ها',
        text: 'همه‌ی اطلاعیه‌هایی که برای شما فرستاده شده است.',
      },
      {
        to: '/announcements/manage',
        icon: PenLine,
        title: 'ایجاد اطلاعیه',
        text: 'برای یک نفر، چند نفر، چند واحد یا همه؛ با ویرایش و حذف.',
      },
    ]}
  />
)

export const IncidentsHome = () => (
  <FeatureGate feature="incidents" label="ثبت خسارات و حوادث">
    <Home
      title="خسارات و حوادث"
      text="خسارت یا حادثه‌ی واحد و فضای مشترک، با پیگیری تا حل شدن."
      permission="incidents"
      cards={(manages) => [
        {
          to: '/incidents/list',
          icon: Inbox,
          title: 'ثبت خسارات و حوادث',
          text: manages
            ? 'آنچه واحدها ثبت کرده‌اند؛ با نام و واحد، پاسخ و تاریخچه‌ی کامل.'
            : 'ثبتِ خسارت، گفت‌وگو با مدیر و دیدنِ تاریخچه.',
        },
        {
          to: '/incidents/manage',
          icon: Send,
          title: 'ایجاد خسارات و حوادث',
          text: 'ثبت و فرستادن برای همه، چند واحد یا چند نفر، همراه با فایل.',
        },
      ]}
    />
  </FeatureGate>
)

export const ComplaintsHome = () => (
  <FeatureGate feature="complaints" label="ثبت شکایات">
    <Home
      title="شکایات"
      text="نارضایتی را بی‌واسطه به مدیر برسانید و پاسخش را همین‌جا بگیرید."
      permission="complaints"
      cards={(manages) => [
        {
          to: '/complaints/list',
          icon: MessageSquareWarning,
          title: 'ثبت شکایات',
          text: manages
            ? 'شکایت‌های واحدها؛ با نام و واحد، پاسخِ آماده و تاریخچه‌ی کامل.'
            : 'نوشتنِ شکایت، گفت‌وگو با مدیر و دیدنِ تاریخچه.',
        },
        {
          to: '/complaints/manage',
          icon: Gavel,
          title: 'ایجاد شکایات',
          text: 'تذکر یا شکایت از سوی مدیریت، برای همه یا گیرنده‌های مشخص.',
        },
      ]}
    />
  </FeatureGate>
)

export const AmenitiesHome = () => (
  <FeatureGate feature="amenities" label="رزرو مشاعات">
    <Home
      title="رزرو مشاعات"
      text="روز و ساعتِ خالی را ببینید و همان‌جا رزرو کنید."
      permission="amenities"
      cards={() => [
        {
          to: '/amenities/list',
          icon: CalendarRange,
          title: 'رزرو مشاعات',
          text: 'استخر، سالن، روف‌گاردن و هر مشاعِ دیگر، با نوبت‌های پر و خالی.',
        },
        {
          to: '/amenities/manage',
          icon: Plus,
          title: 'ایجاد مشاعات',
          text: 'تعریفِ مشاع با روز، ساعت، ظرفیت و سقفِ رزرو؛ و دیدنِ رزروکننده‌ها.',
        },
      ]}
    />
  </FeatureGate>
)

/** فقط داشبوردِ مدیر: برای واحد، همین آیتم خودِ تابلوست */
export const RulesHome = () => (
  <Home
    title="آیین‌نامه و مقررات"
    text="قوانین مجتمع، ساعات کاری و پست‌هایی که همه‌ی واحدها می‌بینند."
    permission="rules"
    cards={() => [
      {
        to: '/rules/board',
        icon: ScrollText,
        title: 'آیین‌نامه و مقررات',
        text: 'همان تابلویی که در داشبوردِ واحدها دیده می‌شود.',
      },
      {
        to: '/rules/manage',
        icon: PenLine,
        title: 'ایجاد آیین‌نامه و مقررات',
        text: 'نوشتنِ قوانین مهم، ساعات کاری و پست با تصویر، ویدیو و PDF.',
      },
    ]}
  />
)
