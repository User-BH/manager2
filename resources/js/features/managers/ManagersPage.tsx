import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { motion } from 'framer-motion'
import {
  Plus,
  Trash2,
  UserCog,
  Loader2,
  Save,
  AlertCircle,
  ShieldCheck,
  Crown,
  KeyRound,
} from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { TextField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { confirmAction, toastSuccess } from '@/shared/lib/alert'
import { InviteLinkPanel } from '@/shared/ui/InviteLinkPanel'
import { PendingInvitations } from '@/shared/ui/PendingInvitations'
import { ManagerPermissionsForm, type PermissionOption } from './ManagerPermissionsForm'
import { ManagerTransferCard } from './ManagerTransferCard'
import { useEntitlement, UpgradeNotice } from '@/shared/layout/DashboardGuards'

/**
 * «مدیر جدید» = دعوتِ امن با نقشِ مدیر (مرحلهٔ ۹ · فاز ۶، F5).
 *
 * نه نام و نه رمز: پیش از این مدیر رمزِ مدیرِ دوم را خودش می‌گذاشت (و می‌دانست).
 */
const managerSchema = z.object({
  phone: z
    .string()
    .min(1, 'شماره موبایل را وارد کنید')
    .regex(/^09\d{9}$/, 'شماره موبایل باید به‌فرمت ۰۹xxxxxxxxx باشد'),
})

type ManagerFormValues = z.infer<typeof managerSchema>

interface Manager {
  id: number
  name: string
  phone: string
  isActive: boolean
  isSelf: boolean
  createdAt: string
  /** مدیرِ اصلی (۱۴/۱، پ۴) */
  isPrimary?: boolean
  /** مجوزها — فقط برای مدیرِ اصلی یا خودِ همین مدیر */
  permissions?: string[] | null
}

interface ManagersResponse {
  data: Manager[]
  complexName: string
  viewerIsPrimary?: boolean
  permissionOptions?: PermissionOption[]
  transferCandidates?: { id: number; name: string; roleLabel: string }[]
}

export function ManagersPage() {
  const [creating, setCreating] = useState(false)
  // پیوندِ دعوتِ تازه — فقط همین یک بار (مرحلهٔ ۹ · فاز ۶)
  const [invited, setInvited] = useState<InviteResult | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)
  const [editing, setEditing] = useState<Manager | null>(null)

  useDocumentTitle('مدیران مجتمع')
  // ۱۴/۱: افزودنِ مدیر قابلیتِ پلنِ حرفه‌ای؛ فهرست و پایانِ مدیریت برای همه می‌ماند
  const canAdd = useEntitlement('manager_accounts')

  const queryClient = useQueryClient()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.managers.all(),
    queryFn: ({ signal }) => api<ManagersResponse>('/managers', { signal }),
  })

  async function handleDelete(manager: Manager) {
    // «حذف» = پایانِ مدیریت در این مجتمع؛ حسابِ او و سابقه‌ی کارهایش می‌ماند (F4)
    const ok = await confirmAction({
      title: `${manager.name} از مدیران مجتمع حذف شود؟`,
      text: 'دسترسی مدیریتی این کاربر بلافاصله قطع می‌شود. حسابش در ساکنا و سابقه‌ی کارهایش حفظ می‌شود.',
      confirmLabel: 'حذف کن',
      danger: true,
    })
    if (!ok) return

    setActionError(null)
    // خوش‌بینانه: مدیر بلافاصله از لیست می‌رود
    queryClient.setQueryData<ManagersResponse>(queryKeys.managers.all(), (current) =>
      current ? { ...current, data: current.data.filter((m) => m.id !== manager.id) } : current,
    )
    try {
      await api(`/managers/${manager.id}`, { method: 'DELETE' })
      toastSuccess('مدیر حذف شد.')
    } catch (err) {
      // «آخرین مدیر» و «حذف خود» با ۴۲۲ برمی‌گردند و باید دیده شوند
      setActionError(err instanceof ApiError ? err.message : 'حذف ناموفق بود.')
      void refetch() // اگر حذف نشد، مدیر برمی‌گردد
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
            مدیران مجتمع
          </h1>
          <p className="mt-1 text-[13px]" style={{ color: 'var(--text-tertiary)' }}>
            {data
              ? `${data.complexName} — مدیرِ اصلی همه‌ی دسترسی‌ها را دارد و به مدیرانِ فرعی مجوز می‌دهد`
              : 'در حال بارگذاری…'}
          </p>
        </div>

        {canAdd && (data?.viewerIsPrimary ?? true) && (
          <button
            onClick={() => setCreating(true)}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white transition-transform hover:scale-[1.03]"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            مدیر جدید
          </button>
        )}
      </header>

      {!canAdd && (
        <UpgradeNotice feature="manager_accounts" label="مدیرانِ فرعیِ مجتمع" canUpgrade />
      )}

      {actionError && (
        <div
          className="flex items-center gap-2 rounded-xl px-4 py-3 text-sm"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <AlertCircle size={16} />
          {actionError}
        </div>
      )}

      {isLoading && <TableSkeleton rows={4} columns={3} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && !isLoading && (
        <Card>
          {data.data.length === 0 ? (
            <EmptyState message="مدیری ثبت نشده است." />
          ) : (
            <ul className="flex flex-col gap-2">
              {data.data.map((manager, index) => (
                <motion.li
                  key={manager.id}
                  initial={{ opacity: 0, y: 8 }}
                  animate={{ opacity: 1, y: 0 }}
                  transition={{ duration: 0.25, delay: Math.min(index * 0.04, 0.3) }}
                  className="flex items-center justify-between rounded-xl px-4 py-3"
                  style={{ backgroundColor: 'var(--surface-sunken)' }}
                >
                  <div className="flex items-center gap-3">
                    <span
                      className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-white"
                      style={{ backgroundColor: 'var(--color-brand-500)' }}
                    >
                      <UserCog size={16} />
                    </span>

                    <div>
                      <p
                        className="flex items-center gap-2 text-sm font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {manager.name}
                        {manager.isPrimary && (
                          <span
                            className="flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold"
                            style={{
                              backgroundColor:
                                'color-mix(in srgb, var(--color-accent-500) 18%, transparent)',
                              color: 'var(--color-accent-700)',
                            }}
                          >
                            <Crown size={10} />
                            مدیرِ اصلی
                          </span>
                        )}
                        {manager.isSelf && (
                          <span
                            className="flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium"
                            style={{
                              backgroundColor:
                                'color-mix(in srgb, var(--color-brand-500) 15%, transparent)',
                              color: 'var(--color-brand-600)',
                            }}
                          >
                            <ShieldCheck size={10} />
                            شما
                          </span>
                        )}
                      </p>
                      <p
                        className="mt-0.5 text-[11px] tabular-nums"
                        dir="ltr"
                        style={{ color: 'var(--text-tertiary)' }}
                      >
                        {manager.phone}
                      </p>
                    </div>
                  </div>

                  {!manager.isSelf && !manager.isPrimary && data.viewerIsPrimary && (
                    <div className="flex items-center gap-1">
                      <button
                        onClick={() => setEditing(manager)}
                        aria-label={`مجوزهای ${manager.name}`}
                        className="flex h-8 items-center gap-1 rounded-lg px-2 text-[12px] transition-colors hover:bg-(--surface-base)"
                        style={{ color: 'var(--color-brand-600)' }}
                      >
                        <KeyRound size={14} />
                        مجوزها
                      </button>
                      <button
                        onClick={() => handleDelete(manager)}
                        aria-label={`حذف ${manager.name}`}
                        className="flex h-8 w-8 items-center justify-center rounded-lg transition-colors hover:bg-(--surface-base)"
                        style={{ color: 'var(--color-danger)' }}
                      >
                        <Trash2 size={15} />
                      </button>
                    </div>
                  )}
                </motion.li>
              ))}
            </ul>
          )}
        </Card>
      )}

      <PendingInvitations kind="managers" />

      {data && (
        <ManagerTransferCard
          viewerIsPrimary={data.viewerIsPrimary ?? false}
          candidates={data.transferCandidates ?? []}
        />
      )}

      <Modal
        open={editing !== null}
        title={editing ? `مجوزهای ${editing.name}` : ''}
        onClose={() => setEditing(null)}
      >
        {editing && (
          <ManagerPermissionsForm
            managerId={editing.id}
            managerName={editing.name}
            current={editing.permissions ?? []}
            options={data?.permissionOptions ?? []}
            onSaved={() => {
              setEditing(null)
              void refetch()
            }}
            onCancel={() => setEditing(null)}
          />
        )}
      </Modal>

      <Modal
        open={creating || invited !== null}
        title={invited ? 'پیوندِ دعوتِ مدیر' : 'مدیر جدید'}
        onClose={() => {
          setCreating(false)
          setInvited(null)
        }}
      >
        {invited ? (
          <InviteLinkPanel {...invited} onDone={() => setInvited(null)} />
        ) : (
          <ManagerForm
            onSaved={(result) => {
              setCreating(false)
              setInvited(result)
              void queryClient.invalidateQueries({ queryKey: queryKeys.sentInvitations.all() })
            }}
            onCancel={() => setCreating(false)}
          />
        )}
      </Modal>
    </div>
  )
}

interface InviteResult {
  link: string
  phone: string | null
  expiresAt: string | null
}

function ManagerForm({
  onSaved,
  onCancel,
}: {
  onSaved: (result: InviteResult) => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ManagerFormValues>({
    resolver: zodResolver(managerSchema),
    defaultValues: { phone: '' },
  })

  async function onSubmit(values: ManagerFormValues) {
    setFormError(null)

    try {
      const result = await api<{
        link: string
        invitation: { phone: string | null; expiresAt: string | null }
      }>('/managers', { method: 'POST', body: values })
      onSaved({
        link: result.link,
        phone: result.invitation.phone,
        expiresAt: result.invitation.expiresAt,
      })
    } catch (err) {
      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof ManagerFormValues, { message: messages[0] })
          handled = true
        }
        if (!handled) setFormError(err.message)
      } else {
        setFormError('ارتباط با سرور برقرار نشد.')
      }
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4">
      {formError && (
        <div
          className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-xs"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <AlertCircle size={15} className="shrink-0" />
          {formError}
        </div>
      )}

      <p className="text-xs leading-6" style={{ color: 'var(--text-tertiary)' }}>
        برای این شماره دعوت با نقشِ مدیر ساخته می‌شود. صاحبِ شماره خودش با پیوندِ دعوت ثبت‌نام
        می‌کند، نام و رمزش را خودش می‌گذارد و با کدِ پیامکیِ ثبت‌نام مستقیم مدیر می‌شود.
      </p>
      <TextField
        label="شماره موبایل"
        dir="ltr"
        inputMode="numeric"
        error={errors.phone?.message}
        {...register('phone')}
      />

      <div className="mt-2 flex items-center gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          ساختِ دعوت
        </button>
        <button
          type="button"
          onClick={onCancel}
          className="rounded-xl border px-5 py-3 text-sm font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          انصراف
        </button>
      </div>
    </form>
  )
}
