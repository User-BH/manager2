import { menuSections } from '@/shared/config/dashboardMenu'
import { useAuth } from '@/shared/stores/authStore'
import { SidebarBrand } from './SidebarBrand'
import { SidebarSection } from './SidebarSection'
import type { NavSection } from '@/shared/types'

interface SidebarContentProps {
  collapsed: boolean
  onNavigate?: () => void
  /** جمع و باز کردنِ نوارِ دسکتاپ */
  onToggle?: () => void
  /** منوی پوسته‌ای که منوی سرور ندارد (داشبوردِ اولیه) */
  sections?: NavSection[]
  /** نامِ دسترس‌پذیرِ منو */
  navLabel?: string
}

export function SidebarContent({
  collapsed,
  onNavigate,
  onToggle,
  sections: own,
  navLabel,
}: SidebarContentProps) {
  const { user } = useAuth()
  /*
   * منو فقط از سرور است (۱۶/۱، `DashboardMenu`)؛ منوی دومی در رابط نیست (۱۶/۵). سوپر ادمینی که مجتمعی را برگزیده بخشِ
   * «مجتمعِ برگزیده» را هم از همان‌جا می‌گیرد.
   */
  const sections = own ?? (user?.menu ? menuSections(user.menu) : [])

  return (
    <div className="flex h-full flex-col">
      <SidebarBrand collapsed={collapsed} onToggle={onToggle} />

      <nav
        aria-label={navLabel}
        className="side-nav scrollbar-thin flex-1 overflow-y-auto px-2.5 py-4"
      >
        {sections.map((section, index) => (
          <SidebarSection
            key={section.id}
            section={section}
            collapsed={collapsed}
            isFirst={index === 0}
            onNavigate={onNavigate}
          />
        ))}

        {/* «جست‌وجوهای اخیر» از ۱۲/۸ در نوارِ بالاست (بندِ ۵۰)، نه پایینِ سایدبار */}
      </nav>
    </div>
  )
}
