import { Suspense, lazy } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarCheck } from 'lucide-react'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { useDocumentTitle } from '@/shared/hooks'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { BRAND_NAME } from '@/shared/config/brand'
import { useAuth } from '@/shared/stores/authStore'
import { CredentialsCard } from './CredentialsCard'
import { PersonalInfoForm } from './PersonalInfoForm'
import { ProfilePhotoControl } from './ProfilePhotoControl'
import type { ProfileResponse } from './types'

/** رمز و Authenticator فقط برای مدیرِ سامانه — تنبل، تا صفحه‌ی کاربرانِ عادی سنگین نشود */
const AdminAccountCards = lazy(() => import('./AdminAccountCards'))

/**
 * «اطلاعات کاربری» — آیکونِ آدمک در همه‌ی داشبوردها: تصویر و تاریخِ عضویت، «اطلاعات شخصی»، «نام کاربری و رمز عبور» و هیچ آیتمِ دیگری
 * («جزئیات ۱»، بندِ ۲۳: بخشِ نشست‌ها و دستگاه‌ها کامل برداشته شد). حسابِ نمونه‌ی Preview همان را می‌بیند که حسابِ واقعی.
 *
 * دو مدیرِ سامانه نام کاربری‌شان را از این‌جا عوض نمی‌کنند؛ به‌جای بخشِ سوم رمز و Authenticator دارند.
 */
export function ProfilePage() {
  const { user, refresh } = useAuth()
  const queryClient = useQueryClient()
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
    void refresh()
    // نام و شماره در هر فهرست و کارتی که این حساب در آن است همان لحظه تازه شود
    void queryClient.invalidateQueries()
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

      {user?.isSuperAdmin ? (
        <Suspense fallback={null}>
          <AdminAccountCards />
        </Suspense>
      ) : (
        <CredentialsCard
          username={profile.username}
          active={profile.passwordLogin}
          onChanged={changed}
        />
      )}
    </div>
  )
}
