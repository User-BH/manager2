import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import {
  Clock,
  Info,
  MessageSquareWarning,
  Pencil,
  Plus,
  ShieldCheck,
  Trash2,
  X,
} from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { HistoryCard, type HistoryRow } from '@/shared/ui/DocumentUi'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton, TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { promptText, toastError } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, ManageGate, RatingRow } from './communityParts'
import {
  GuardForm,
  PlanForm,
  ShiftForm,
  type Guard,
  type GuardsResponse,
  type Shift,
} from './GuardForms'
import { Badge, PhoneLink, ReportModal, ReportsCard } from './operationsParts'

export const GuardsPage = () => <Guards manage={false} />

export const GuardsManagePage = () => (
  <ManageGate permission="guards">
    <Guards manage />
  </ManageGate>
)

/**
 * نگهبانی (۱۴/۶، ۱۶/۱۰): کارتِ «نگهبانی» برای همه — تصویر، شماره، ساعتِ شیفت و امتیاز — و کارتِ «ایجاد» با ثبت، ویرایش، حذف و
 * برنامه‌ی شیفت. شیفتِ لغوشده برای ساکن نمی‌آید؛ گزارش حقِ تغییرِ شیفت نمی‌دهد.
 */
function Guards({ manage }: { manage: boolean }) {
  const title = manage ? 'ایجاد نگهبانی' : 'نگهبانی'
  useDocumentTitle(title)
  const client = useQueryClient()
  const [form, setForm] = useState<{ guard: Guard | null } | null>(null)
  const [planning, setPlanning] = useState<Guard | null>(null)
  const [details, setDetails] = useState<Guard | null>(null)
  const [editingShift, setEditingShift] = useState<Shift | null>(null)
  const [reporting, setReporting] = useState(false)
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.operations.all()]
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.operations.all() })

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.guards(),
    queryFn: ({ signal }) => api<GuardsResponse>('/guards', { signal }),
  })
  const guards = (data?.guards ?? []).filter((g) => manage || g.isActive)
  const shifts = (data?.shifts ?? []).filter((s) => manage || s.status === 'scheduled')

  async function cancel(shift: Shift) {
    const reason = await promptText({
      title: 'لغوِ شیفت',
      text: 'شیفت از تقویم بیرون می‌رود و سابقه‌اش می‌ماند.',
      placeholder: 'دلیلِ لغو',
      confirmLabel: 'لغو کن',
      required: true,
    })
    if (reason === null) return
    if (reason.trim().length < 3) {
      toastError('دلیل را کامل‌تر بنویسید.')
      return
    }
    await call(
      `/guard-shifts/${shift.id}/cancel`,
      { method: 'POST', body: { reason } },
      {
        key: `shift-${shift.id}`,
        success: 'شیفت لغو شد.',
        errorFallback: 'لغوِ شیفت ممکن نشد.',
        invalidate,
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} back="/guards">
        {!manage && data?.can.report && (
          <ActionButton
            label="گزارشِ مشکل"
            icon={<MessageSquareWarning size={15} />}
            onClick={() => setReporting(true)}
          />
        )}
        {manage && data?.can.manage && (
          <button
            type="button"
            onClick={() => setForm({ guard: null })}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Plus size={16} />
            ایجاد
          </button>
        )}
      </PageHeader>

      {isLoading && <CardListSkeleton items={4} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && guards.length === 0 && (
        <Card>
          <EmptyState
            message="نگهبانی ثبت نشده است."
            hint={manage ? 'با دکمه‌ی «ایجاد» اولین نگهبان را ثبت کنید.' : undefined}
          />
        </Card>
      )}
      <ul className="grid gap-4 md:grid-cols-2">
        {guards.map((guard, index) => (
          <motion.li
            key={guard.id}
            aria-label={guard.name}
            initial={{ opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.35, delay: Math.min(index * 0.05, 0.4) }}
            className="flex flex-col gap-3 rounded-3xl border p-5 text-small"
            style={{
              borderColor: 'var(--border-subtle)',
              backgroundColor: 'var(--surface-base)',
              color: 'var(--text-secondary)',
            }}
          >
            <GuardFace
              guard={guard}
              next={shifts.find((s) => s.guardId === guard.id && s.status === 'scheduled')}
            />
            <RatingRow
              value={guard}
              name={guard.name}
              canRate={!manage && data?.can.rate === true}
              onRate={(score, comment) =>
                void call(
                  `/guards/${guard.id}/rate`,
                  { method: 'POST', body: { score, comment } },
                  {
                    key: guard.id,
                    success: 'امتیاز شما ثبت شد.',
                    errorFallback: 'ثبتِ امتیاز ممکن نشد.',
                    invalidate,
                  },
                )
              }
            />
            {manage && (
              <div
                className="mt-auto flex flex-wrap gap-2 border-t pt-3"
                style={{ borderColor: 'var(--border-subtle)' }}
              >
                {guard.isActive && (
                  <ActionButton
                    label="شیفت"
                    ariaLabel={`شیفت برای ${guard.name}`}
                    icon={<Plus size={13} />}
                    onClick={() => setPlanning(guard)}
                  />
                )}
                <ActionButton
                  label="ویرایش"
                  ariaLabel={`ویرایش ${guard.name}`}
                  icon={<Pencil size={13} />}
                  onClick={() => setForm({ guard })}
                />
                <ActionButton
                  label="جزئیات"
                  ariaLabel={`جزئیات ${guard.name}`}
                  icon={<Info size={13} />}
                  onClick={() => setDetails(guard)}
                />
                <ActionButton
                  label={guard.isActive ? 'غیرفعال کن' : 'فعال کن'}
                  busy={isPending(`active-${guard.id}`)}
                  onClick={() =>
                    void call(
                      `/guards/${guard.id}/active`,
                      { method: 'POST', body: { active: !guard.isActive } },
                      {
                        key: `active-${guard.id}`,
                        success: guard.isActive ? 'نگهبان غیرفعال شد.' : 'نگهبان فعال شد.',
                        invalidate,
                      },
                    )
                  }
                />
                <ActionButton
                  label="حذف"
                  ariaLabel={`حذف ${guard.name}`}
                  danger
                  icon={<Trash2 size={13} />}
                  busy={isPending(`remove-${guard.id}`)}
                  onClick={() =>
                    void call(
                      `/guards/${guard.id}`,
                      { method: 'DELETE' },
                      {
                        key: `remove-${guard.id}`,
                        confirm: {
                          title: `«${guard.name}» حذف شود؟`,
                          text: 'شیفت‌های پیشِ رویش هم لغو می‌شود.',
                          confirmLabel: 'حذف کن',
                          danger: true,
                        },
                        success: 'نگهبان حذف شد.',
                        invalidate,
                      },
                    )
                  }
                />
              </div>
            )}
          </motion.li>
        ))}
      </ul>

      {data && (
        <Card title="شیفت‌های امروز و آینده">
          {shifts.length === 0 && <EmptyState message="شیفتی برنامه‌ریزی نشده است." />}
          <ul aria-label="شیفت‌ها" className="flex flex-col gap-2">
            {shifts.map((shift) => (
              <li
                key={shift.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-3 text-small"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
              >
                <span>
                  <strong style={{ color: 'var(--text-primary)' }}>{shift.guardName}</strong>
                  {' · '}
                  {shift.dateLabel} از {shift.startTime} تا {shift.endTime}
                  {shift.post && ` · ${shift.post}`}
                  {shift.note && ` · ${shift.note}`}
                  {shift.cancelReason && ` · لغو: ${shift.cancelReason}`}
                </span>
                {shift.status === 'cancelled' && <Badge label="لغوشده" color="rose" />}
                {manage && shift.status === 'scheduled' && (
                  <span className="flex items-center gap-1.5">
                    <ActionButton
                      label="تغییر"
                      ariaLabel={`تغییر شیفت ${shift.guardName} ${shift.dateLabel}`}
                      icon={<Pencil size={13} />}
                      onClick={() => setEditingShift(shift)}
                    />
                    <ActionButton
                      label="لغو"
                      ariaLabel={`لغو شیفت ${shift.guardName} ${shift.dateLabel}`}
                      danger
                      icon={<X size={13} />}
                      busy={isPending(`shift-${shift.id}`)}
                      onClick={() => void cancel(shift)}
                    />
                  </span>
                )}
              </li>
            ))}
          </ul>
        </Card>
      )}

      {data && (manage || !data.can.manage) && <ReportsCard type="guard" />}

      {form && (
        <GuardForm
          guard={form.guard}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            refresh()
          }}
        />
      )}
      {planning && (
        <PlanForm guard={planning} onClose={() => setPlanning(null)} onSaved={refresh} />
      )}
      {details && <GuardDetails guard={details} onClose={() => setDetails(null)} />}
      {editingShift && (
        <ShiftForm
          key={editingShift.id}
          shift={editingShift}
          onClose={() => setEditingShift(null)}
          onSaved={() => {
            setEditingShift(null)
            refresh()
          }}
        />
      )}
      {reporting && (
        <ReportModal
          type="guard"
          subjectId={null}
          title="گزارشِ مشکلِ نگهبانی"
          onClose={() => setReporting(false)}
        />
      )}
    </div>
  )
}

function GuardFace({ guard, next }: { guard: Guard; next: Shift | undefined }) {
  return (
    <>
      <div className="flex items-start gap-3.5">
        {guard.photoUrl ? (
          <img
            src={guard.photoUrl}
            alt={guard.name}
            width={72}
            height={72}
            loading="lazy"
            className="h-18 w-18 shrink-0 rounded-2xl object-cover"
          />
        ) : (
          <span
            className="flex h-18 w-18 shrink-0 items-center justify-center rounded-2xl text-white"
            style={{
              background: 'linear-gradient(145deg, var(--color-brand-500), var(--color-brand-800))',
            }}
          >
            <ShieldCheck size={30} />
          </span>
        )}
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
              {guard.name}
            </h2>
            {!guard.isActive && <Badge label="غیرفعال" />}
          </div>
          <p className="mt-0.5 leading-6">
            {[guard.title, guard.company, guard.note].filter(Boolean).join(' · ')}
          </p>
          {guard.phone && <PhoneLink phone={guard.phone} />}
        </div>
      </div>
      {next && (
        <p className="flex items-center gap-1.5">
          <Clock size={13} />
          شیفتِ بعد: {next.dateLabel}، {next.startTime} تا {next.endTime}
        </p>
      )}
    </>
  )
}

interface GuardDetailsData {
  ratings: {
    id: number
    name: string | null
    score: number
    comment: string | null
    period: string
  }[]
  history: HistoryRow[]
}

/** امتیازها با نام و نظر، و تاریخچه — فقط مدیر */
function GuardDetails({ guard, onClose }: { guard: Guard; onClose: () => void }) {
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.guardDetails(guard.id),
    queryFn: ({ signal }) => api<GuardDetailsData>(`/guards/${guard.id}/details`, { signal }),
  })
  return (
    <Modal open title={`جزئیاتِ ${guard.name}`} onClose={onClose}>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && (
        <div className="flex flex-col gap-4 text-small" style={{ color: 'var(--text-secondary)' }}>
          {data.ratings.length === 0 && <EmptyState message="هنوز امتیازی ثبت نشده است." />}
          <ul aria-label="امتیازها" className="flex flex-col gap-1.5">
            {data.ratings.map((row) => (
              <li key={row.id}>
                <strong style={{ color: 'var(--text-primary)' }}>
                  {formatNumber(row.score)} از {formatNumber(5)}
                </strong>
                {' · '}
                {[row.name, row.period].filter(Boolean).join(' · ')}
                {row.comment && <p className="mt-0.5">{row.comment}</p>}
              </li>
            ))}
          </ul>
          <HistoryCard rows={data.history} />
        </div>
      )}
    </Modal>
  )
}
