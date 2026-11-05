import { useQuery } from '@tanstack/react-query'
import { Phone, ShieldCheck } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { useDocumentTitle } from '@/shared/hooks'

interface Manager {
  id: number
  name: string
  phone: string | null
  avatarUrl: string | null
  isPrimary: boolean
  roleLabel: string
  isActive: boolean
  permissions: string[]
}

/**
 * مدیرانِ مجتمع برای ساکن (۱۴/۵؛ سندِ واحد ۲۵–۲۸) — فقط‌خواندنی؛ مجوزها همان که سرور اعمال می‌کند، به زبانِ ساده.
 */
export function CommunityManagersPage() {
  useDocumentTitle('مدیران مجتمع')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.phoneBook.managers(),
    queryFn: ({ signal }) => api<{ data: Manager[] }>('/community-managers', { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
        مدیران مجتمع
      </h1>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.data.length === 0 && <EmptyState message="مدیری برای این مجتمع ثبت نشده است." />}

      {data?.data.map((manager) => (
        <Card key={manager.id} title={manager.roleLabel}>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex min-w-0 items-center gap-3">
              <UserAvatar name={manager.name} url={manager.avatarUrl} size={44} />
              <div className="min-w-0">
                <p
                  className="truncate text-body font-bold"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {manager.name}
                </p>
                <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {manager.isActive ? 'فعال' : 'غیرفعال'}
                </p>
              </div>
            </div>
            {manager.phone && (
              <a
                href={`tel:${manager.phone}`}
                dir="ltr"
                className="flex items-center gap-1.5 text-small font-bold tabular-nums"
                style={{ color: 'var(--color-brand-600)' }}
              >
                <Phone size={13} />
                {manager.phone}
              </a>
            )}
          </div>
          <p
            className="mt-3 flex items-center gap-1.5 text-small font-semibold"
            style={{ color: 'var(--text-secondary)' }}
          >
            <ShieldCheck size={14} />
            {manager.isPrimary ? 'همه‌ی امکاناتِ مدیریت' : 'آنچه این مدیر می‌تواند انجام دهد'}
          </p>
          {manager.permissions.length === 0 ? (
            <p className="mt-1 text-small" style={{ color: 'var(--text-tertiary)' }}>
              هنوز مجوزی به این مدیر داده نشده است.
            </p>
          ) : (
            <ul className="mt-2 flex flex-wrap gap-1.5">
              {manager.permissions.map((label) => (
                <li
                  key={label}
                  className="rounded-full px-2.5 py-1 text-tiny"
                  style={{
                    backgroundColor: 'var(--surface-sunken)',
                    color: 'var(--text-secondary)',
                  }}
                >
                  {label}
                </li>
              ))}
            </ul>
          )}
        </Card>
      ))}
    </div>
  )
}
