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
            text: 'این همان فهرستی است که واحدها می‌بینند: مدیران اصلی و فرعی، دسترسی‌ها و وظایفشان.',
          },
          {
            to: '/managers/assign',
            icon: UserCog,
            title: 'تعیین مدیران مجتمع',
            text: 'مدیر اصلی اضافه یا حذف کنید و بخشی از کارها را به مدیر فرعی بسپارید.',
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
            text: 'چند کار مشخص را به یک مالک یا مستأجر بسپارید؛ داشبورد او تغییری نمی‌کند.',
          },
        ]}
      />
    </div>
  )
}
