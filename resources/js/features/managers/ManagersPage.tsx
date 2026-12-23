import { Crown, KeyRound, UserCog, Users } from 'lucide-react'
import { PageHeader, SectionCards } from '@/shared/ui/Card'
import { useDocumentTitle } from '@/shared/hooks'

/** «مدیران مجتمع» ِ داشبوردِ مدیر (۱۶/۷): دو کارت — دیدنِ مدیران و تعیینِ مدیران. */
export function ManagersPage() {
  useDocumentTitle('مدیران مجتمع')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="مدیران مجتمع" />
      <SectionCards
        cards={[
          {
            to: '/community-managers',
            icon: Users,
            title: 'مدیران مجتمع',
            text: 'همان فهرستی که واحدها می‌بینند: مدیران اصلی و فرعی با توانایی‌ها و شرح وظایف.',
          },
          {
            to: '/managers/assign',
            icon: UserCog,
            title: 'تعیین مدیران مجتمع',
            text: 'افزودن یا برداشتن مدیر اصلی، و سپردن بخشی از کارها به مدیر فرعی.',
          },
        ]}
      />
    </div>
  )
}

export function AssignManagersPage() {
  useDocumentTitle('تعیین مدیران مجتمع')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="تعیین مدیران مجتمع" back="/managers" />
      <SectionCards
        cards={[
          {
            to: '/managers/assign/primary',
            icon: Crown,
            title: 'ایجاد مدیر اصلی',
            text: 'یک عضو را هم‌رده‌ی خود کنید، یا مدیر اصلی دیگری را به داشبورد واحد برگردانید.',
          },
          {
            to: '/managers/assign/sub',
            icon: KeyRound,
            title: 'ایجاد مدیر فرعی',
            text: 'چند کار مشخص را به یک مالک یا مستأجر بسپارید؛ داشبوردش همان داشبورد واحد می‌ماند.',
          },
        ]}
      />
    </div>
  )
}
