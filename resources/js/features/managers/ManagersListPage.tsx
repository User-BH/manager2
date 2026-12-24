import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Crown, PenLine, Phone, UserCog } from 'lucide-react'
import { z } from 'zod'
import { PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { TextAreaField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api, ApiError } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { toPersianDigits } from '@/shared/lib/format'
import { useDocumentTitle } from '@/shared/hooks'

interface Manager {
  id: number
  name: string
  phone: string | null
  avatarUrl: string | null
  isPrimary: boolean
  roleLabel: string
  isActive: boolean
  permissions: { label: string; description: string }[]
  duties: string | null
}

/**
 * «مدیران مجتمع» — برای مدیر و همه‌ی واحدها یکی (۱۶/۷): نام، برچسبِ اصلی یا فرعی، توانایی‌ها از همان مجوزی که سرور اعمال
 * می‌کند، و شرحِ وظایفی که فقط مدیرِ اصلی می‌نویسد.
 */
export function ManagersListPage() {
  useDocumentTitle('مدیران مجتمع')
  const queryClient = useQueryClient()
  const [writing, setWriting] = useState<Manager | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.managers.list(),
    queryFn: ({ signal }) => api<{ data: Manager[]; canManage: boolean }>('/managers', { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="مدیران مجتمع"
        back={data?.canManage ? '/managers' : undefined}
        text="کسانی که این مجتمع را اداره می‌کنند و کارهایی که هر کدام انجام می‌دهد."
      />

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.data.length === 0 && <EmptyState message="مدیری برای این مجتمع ثبت نشده است." />}

      <ul className="grid gap-4 lg:grid-cols-2">
        {data?.data.map((manager) => (
          <li
            key={manager.id}
            className="flex flex-col gap-4 rounded-3xl border p-5"
            style={{
              borderColor: manager.isPrimary ? 'var(--color-brand-500)' : 'var(--border-subtle)',
              backgroundColor: 'var(--surface-base)',
            }}
          >
            <div className="flex items-center gap-3">
              <UserAvatar name={manager.name} url={manager.avatarUrl} size={52} />
              <div className="min-w-0 flex-1">
                <h2
                  className="truncate text-body font-extrabold"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {manager.name}
                </h2>
                {manager.phone && (
                  <a
                    href={`tel:${manager.phone}`}
                    className="mt-1 inline-flex items-center gap-1.5 text-small font-bold tabular-nums"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    <Phone size={13} />
                    <bdi>{toPersianDigits(manager.phone)}</bdi>
                  </a>
                )}
              </div>
              <span
                className="flex shrink-0 items-center gap-1 rounded-full px-3 py-1 text-tiny font-bold"
                style={
                  manager.isPrimary
                    ? { backgroundColor: 'var(--color-brand-500)', color: 'white' }
                    : { backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }
                }
              >
                {manager.isPrimary ? <Crown size={12} /> : <UserCog size={12} />}
                {manager.roleLabel}
              </span>
            </div>

            {manager.isPrimary ? (
              <p className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
                همه‌ی کارهای مدیریت مجتمع با اوست.
              </p>
            ) : (
              <ul className="flex flex-col gap-2">
                {manager.permissions.map((permission) => (
                  <li key={permission.label} className="flex gap-2 text-small leading-6">
                    <Check
                      size={15}
                      className="mt-1 shrink-0"
                      style={{ color: 'var(--color-brand-500)' }}
                    />
                    <span style={{ color: 'var(--text-secondary)' }}>
                      <b style={{ color: 'var(--text-primary)' }}>{permission.label}:</b>{' '}
                      {permission.description}
                    </span>
                  </li>
                ))}
              </ul>
            )}

            {manager.duties && (
              <p
                className="rounded-2xl px-4 py-3 text-small leading-7 whitespace-pre-line"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
              >
                {manager.duties}
              </p>
            )}

            {data.canManage && (
              <button
                type="button"
                onClick={() => setWriting(manager)}
                className="mt-auto flex items-center gap-1.5 self-start rounded-lg border px-3 py-2 text-small font-semibold"
                style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
              >
                <PenLine size={14} />
                {manager.duties ? 'ویرایش شرح وظایف' : 'نوشتن شرح وظایف'}
              </button>
            )}
          </li>
        ))}
      </ul>

      <Modal
        open={writing !== null}
        title={writing ? `شرح وظایف ${writing.name}` : ''}
        onClose={() => setWriting(null)}
      >
        {writing && (
          <DutiesForm
            manager={writing}
            onSaved={() => {
              setWriting(null)
              void queryClient.invalidateQueries({ queryKey: queryKeys.managers.all() })
            }}
          />
        )}
      </Modal>
    </div>
  )
}

const dutiesSchema = z.object({
  duties: z.string().trim().max(1000, 'حداکثر هزار کاراکتر'),
})

function DutiesForm({ manager, onSaved }: { manager: Manager; onSaved: () => void }) {
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(dutiesSchema),
    defaultValues: { duties: manager.duties ?? '' },
  })

  return (
    <form
      onSubmit={handleSubmit(async ({ duties }) => {
        try {
          const { message } = await api<{ message: string }>(`/managers/${manager.id}/duties`, {
            method: 'PUT',
            body: { duties: duties === '' ? null : duties },
          })
          toastSuccess(message)
          onSaved()
        } catch (err) {
          setError('duties', { message: err instanceof ApiError ? err.message : 'ثبت نشد.' })
        }
      })}
      className="flex flex-col gap-4"
    >
      <TextAreaField
        label="توضیحی که همه‌ی واحدها زیر نام این مدیر می‌بینند"
        rows={5}
        placeholder="مثلاً: پیگیری آسانسور و تأسیسات، روزهای فرد ساعت ۱۸ تا ۲۰"
        error={errors.duties?.message}
        {...register('duties')}
      />
      <button
        type="submit"
        disabled={isSubmitting}
        className="rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        ثبت
      </button>
    </form>
  )
}
