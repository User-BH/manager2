import { Suspense, lazy } from 'react'
import { useQuery } from '@tanstack/react-query'
import { CalendarCheck } from 'lucide-react'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { BRAND_NAME } from '@/shared/config/brand'
import { useAuth } from '@/shared/stores/authStore'
import { EmailLoginCard } from './EmailLoginCard'
import { PersonalInfoForm } from './PersonalInfoForm'
import { ProfilePhotoControl } from './ProfilePhotoControl'
import type { ProfileResponse } from './types'

/** رمز، Authenticator و نشست‌ها فقط برای حسابِ رمزدار — تنبل، تا صفحه‌ی کاربرانِ عادی سنگین نشود */
const AdminAccountCards = lazy(() => import('./AdminAccountCards'))

/**
 * «اطلاعات کاربری» — آیکونِ آدمک در همه‌ی داشبوردها (سندِ «اطلاعات کاربری»؛ مرحلهٔ ۱۶ · فاز ۴).
 *
 * سند صریح است: **فقط سه بخش** — تصویر و تاریخِ عضویت، «اطلاعات شخصی»، «ورود با ایمیل» — «و هیچ آیتمِ دیگری». آمار،
 * واحدها، افرادِ مرتبط، مجتمع‌ها، دعوت‌ها و نشانی که تا ۱۶/۳ این‌جا بودند جای خودشان را در منوها دارند. فهرستِ نشست‌ها در
 * `/profile/security` است که هشدارِ «ورود از دستگاهِ تازه» به آن می‌رود.
 *
 * دو مدیرِ سامانه و حساب‌های نمونه‌ی Preview با ایمیل وارد نمی‌شوند (ع-۱۳)؛ به‌جای بخشِ سوم رمز و Authenticator دارند.
 */
export function ProfilePage() {
  const { user, refresh } = useAuth()
  useDocumentTitle('اطلاعات کاربری')

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.profile.all(),
    queryFn: ({ signal }) => api<ProfileResponse>('/profile', { signal }),
  })

  if (isLoading) return <FormSkeleton fields={5} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const { profile } = data
  // `/me` هم: قفلِ داشبورد و نامِ نوارِ بالا از آن می‌آیند
  const changed = () => {
    void refetch()
    void refresh()
  }

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-5">
      <h1 className="text-lg font-extrabold" style={{ color: 'var(--text-primary)' }}>
        اطلاعات کاربری
      </h1>

      <section
        aria-label="تصویر پروفایل"
        className="flex flex-wrap items-center gap-4 rounded-2xl border p-5"
        style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
      >
        <UserAvatar name={profile.name} url={profile.avatarUrl ?? null} size={80} />
        <div className="min-w-0 flex-1">
          <p className="truncate text-base font-bold" style={{ color: 'var(--text-primary)' }}>
            {profile.name}
          </p>
          <p
            className="mt-1 flex items-center gap-1.5 text-[12.5px]"
            style={{ color: 'var(--text-tertiary)' }}
          >
            <CalendarCheck size={14} className="shrink-0" />
            عضو {BRAND_NAME} از {profile.joinedAt}
          </p>
        </div>
        <ProfilePhotoControl
          hasPhoto={Boolean(profile.avatarUrl)}
          onChanged={() => void refetch()}
        />
      </section>

      <PersonalInfoForm profile={profile} onSaved={changed} />

      {user?.usesPassword ? (
        <Suspense fallback={null}>
          <AdminAccountCards isSuperAdmin={user.isSuperAdmin} />
        </Suspense>
      ) : (
        <EmailLoginCard email={profile.email} active={profile.emailLogin} onChanged={changed} />
      )}
    </div>
  )
}
