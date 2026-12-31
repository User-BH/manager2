import {
  ArrowLeftRight,
  BarChart3,
  Bot,
  Building2,
  CalendarClock,
  ClipboardList,
  FileSignature,
  FileSpreadsheet,
  Home,
  KeyRound,
  LayoutDashboard,
  ListChecks,
  Megaphone,
  MessageSquare,
  MonitorPlay,
  QrCode,
  Receipt,
  ShieldCheck,
  Trees,
  Users2,
  Wallet,
  Wrench,
  type LucideIcon,
} from 'lucide-react'
import content from '@/../content/pages/demo.json'

/** متنِ کارت‌ها در `resources/content/pages/demo.json` است تا Blade هم همان را در HTML ِ سرور بنویسد («جزئیات ۷»، بندهای ۹ و ۱۰) */
const ICONS: Record<string, LucideIcon> = {
  dashboard: LayoutDashboard,
  'unit-dashboard': Home,
  'invite-qr': QrCode,
  residents: Building2,
  bills: Receipt,
  'my-bills': Wallet,
  payments: ListChecks,
  expenses: BarChart3,
  rent: KeyRound,
  'reports-bills': FileSpreadsheet,
  contracts: FileSignature,
  services: Wrench,
  guards: ShieldCheck,
  amenities: Trees,
  'ad-spaces': MonitorPlay,
  messenger: MessageSquare,
  announcements: Megaphone,
  incidents: ClipboardList,
  calendar: CalendarClock,
  assistant: Bot,
  managers: Users2,
  switcher: ArrowLeftRight,
}

/** کارت‌های امکانات زیرِ تا هستند؛ متن و آیکونشان جدا بار می‌شود تا بارگذاریِ اولِ دمو سبک بماند */
export default function DemoCards() {
  return (
    <>
      {/* این کارت‌ها عمداً بی‌انیمیشن‌اند: نه ورودِ پلکانی، نه بالاآمدن با
              هاور — کاملاً ثابت می‌مانند. */}
      <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {content.cards.map((feature) => {
          const Icon = ICONS[feature.id] ?? LayoutDashboard
          return (
            <article
              key={feature.title}
              className="rounded-2xl border p-5"
              style={{
                borderColor: 'var(--border-subtle)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <span
                className="flex h-10 w-10 items-center justify-center rounded-xl"
                style={{
                  backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 13%, transparent)',
                  color: 'var(--color-brand-600)',
                }}
              >
                <Icon size={19} />
              </span>

              <h3 className="mt-3.5 text-[15px] font-bold" style={{ color: 'var(--text-primary)' }}>
                {feature.title}
              </h3>
              <p className="mt-2 text-[13px] leading-7" style={{ color: 'var(--text-secondary)' }}>
                {feature.description}
              </p>
            </article>
          )
        })}
      </div>
    </>
  )
}
