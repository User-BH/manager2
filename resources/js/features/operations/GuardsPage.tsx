import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import {
  Building2,
  CalendarClock,
  CalendarDays,
  Clock,
  Info,
  MessageSquareWarning,
  Pencil,
  Plus,
  ShieldCheck,
  Trash2,
  type LucideIcon,
} from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton, TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { toPersianDigits } from '@/shared/lib/format'
import {
  faDigits,
  isoOf,
  JALALI_MONTHS,
  jalaliMonthLength,
  todayInTehran,
} from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, ManageGate, RatingRow } from './communityParts'
import {
  GuardForm,
  type Guard,
  type GuardPerson,
  type GuardShift,
  type GuardsResponse,
} from './GuardForms'
import { Badge, PhoneLink, ReportModal, ReportsCard } from './operationsParts'
import { RatingDetailsModal } from './RatingDetailsModal'

export const GuardsPage = () => <Guards manage={false} />

export const GuardsManagePage = () => (
  <ManageGate permission="guards">
    <Guards manage />
  </ManageGate>
)

/**
 * نگهبانی (۱۴/۶، ۱۶/۱۰؛ «جزئیات ۳»، بندِ ۱۸): کارتِ «نگهبانی» برای همه — همه‌ی جزئیات، نوبتِ بعدی و اینکه الان شیفت است یا نه — و
 * کارتِ «ایجاد» با ثبت، ویرایش و حذف. شیفت فقط از همان کارت عوض می‌شود؛ «شیفت‌های امروز و آینده» فقط برای دیدن است.
 */
function Guards({ manage }: { manage: boolean }) {
  const title = manage ? 'ایجاد نگهبانی' : 'نگهبانی'
  useDocumentTitle(title)
  const client = useQueryClient()
  const [form, setForm] = useState<{ guard: Guard | null } | null>(null)
  const [details, setDetails] = useState<Guard | null>(null)
  const [reporting, setReporting] = useState(false)
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.operations.all()]

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.guards(),
    queryFn: ({ signal }) => api<GuardsResponse>('/guards', { signal }),
    // «الان شیفت است» با گذشتِ زمان هم درست بماند
    refetchInterval: 5 * 60_000,
  })
  const guards = (data?.guards ?? []).filter((g) => manage || g.isActive)

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} back="/guards">
        {!manage && data?.can.report && (
          <ActionButton
            label="گزارش مشکل"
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
            <GuardFace guard={guard} />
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
                    errorFallback: 'ثبت امتیاز ممکن نشد.',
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
                          text: 'کارت و همه‌ی شیفت‌هایش از این صفحه و تقویم می‌رود.',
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

      {data && <GuardDay />}

      {data && (manage || !data.can.manage) && <ReportsCard type="guard" />}

      {form && (
        <GuardForm
          guard={form.guard}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
          }}
        />
      )}
      {details && (
        <RatingDetailsModal
          kind="guards"
          id={details.id}
          title={details.name}
          rating={details}
          onClose={() => setDetails(null)}
        />
      )}
      {reporting && (
        <ReportModal
          type="guard"
          subjectId={null}
          title="گزارش مشکل نگهبانی"
          onClose={() => setReporting(false)}
        />
      )}
    </div>
  )
}

function GuardFace({ guard }: { guard: Guard }) {
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex flex-wrap items-center gap-2">
          {guard.onShiftUntil ? (
            <Badge
              label={`الان شیفت است، تا ${toPersianDigits(guard.onShiftUntil)}`}
              color="emerald"
            />
          ) : (
            guard.isActive && <Badge label="الان شیفت نیست" />
          )}
          {!guard.isActive && <Badge label="غیرفعال" color="rose" />}
        </span>
        {guard.title && <span className="font-semibold">{guard.title}</span>}
      </div>
      <GuardPeople people={guard.people} />
      <dl className="flex flex-col gap-1.5 leading-6">
        <Line icon={CalendarClock} label="شیفت" value={guard.shiftLabel} />
        <Line
          icon={Clock}
          label="شیفت بعدی"
          value={guard.next && `${guard.next.dateLabel}، ${hours(guard.next)}`}
          strong
        />
        <Line icon={CalendarDays} label="استخدام" value={guard.employment} />
        <Line icon={Building2} label="شرکت" value={guard.company} />
        <Line icon={Info} label="توضیح" value={guard.note} />
      </dl>
    </>
  )
}

const hours = (shift: GuardShift) =>
  toPersianDigits(`${shift.startTime} تا ${shift.endTime}${shift.endsNextDay ? ' روز بعد' : ''}`)

function GuardPeople({ people }: { people: GuardPerson[] }) {
  return (
    <ul className="flex flex-col gap-3">
      {people.map((person) => (
        <li key={person.id} className="flex items-center gap-3.5">
          {person.photoUrl ? (
            <img
              src={person.photoUrl}
              alt={person.name}
              width={64}
              height={64}
              loading="lazy"
              className="h-16 w-16 shrink-0 rounded-2xl object-cover"
            />
          ) : (
            <span
              className="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl text-white"
              style={{
                background:
                  'linear-gradient(145deg, var(--color-brand-500), var(--color-brand-800))',
              }}
            >
              <ShieldCheck size={26} />
            </span>
          )}
          <span className="flex min-w-0 flex-col gap-1">
            <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
              {person.name}
            </strong>
            {person.phone && <PhoneLink phone={person.phone} />}
            {person.showPhone === false && (
              <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                ساکنین این شماره را نمی‌بینند
              </span>
            )}
          </span>
        </li>
      ))}
    </ul>
  )
}

function Line({
  icon: Icon,
  label,
  value,
  strong = false,
}: {
  icon: LucideIcon
  label: string
  value: string | null
  strong?: boolean
}) {
  if (!value) return null
  return (
    <div className="flex items-start gap-2">
      <Icon size={14} aria-hidden className="mt-1.5 shrink-0" />
      <dt className="shrink-0">{label}:</dt>
      <dd
        className={strong ? 'font-bold' : undefined}
        style={{ color: strong ? 'var(--color-brand-600)' : 'var(--text-primary)' }}
      >
        {value}
      </dd>
    </div>
  )
}

interface GuardDayData {
  date: string
  dateLabel: string
  shifts: (GuardShift & {
    guardId: number
    people: GuardPerson[]
    title: string | null
    note: string | null
  })[]
}

/** نگهبان‌های یک روز با انتخابِ روز و ماه و سال؛ پیش‌فرض امروز، و فقط برای دیدن */
function GuardDay() {
  const now = todayInTehran()
  const [day, setDay] = useState(now)
  const date = isoOf(day.jy, day.jm, day.jd)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.guardDay(date),
    queryFn: ({ signal }) => api<GuardDayData>(`/guards/day?date=${date}`, { signal }),
  })
  // روزِ ۳۱ ِ یک ماه در ماهِ کوتاه‌تر آخرین روزِ همان ماه می‌شود
  const change = (next: Partial<typeof day>) =>
    setDay((current) => {
      const { jy, jm, jd } = { ...current, ...next }
      return { jy, jm, jd: Math.min(jd, jalaliMonthLength(jy, jm)) }
    })
  const range = (from: number, count: number) =>
    Array.from({ length: count }, (_, i) => ({ value: from + i, label: faDigits(from + i) }))
  const isToday = date === isoOf(now.jy, now.jm, now.jd)

  return (
    <Card
      title="شیفت‌های امروز و آینده"
      subtitle={data && (isToday ? `امروز، ${data.dateLabel}` : data.dateLabel)}
      actions={!isToday && <ActionButton label="امروز" onClick={() => setDay(todayInTehran())} />}
    >
      <div className="mb-4 grid grid-cols-3 gap-3 sm:max-w-md">
        <SelectField
          label="روز"
          options={range(1, jalaliMonthLength(day.jy, day.jm))}
          value={day.jd}
          onChange={(event) => change({ jd: Number(event.target.value) })}
        />
        <SelectField
          label="ماه"
          options={JALALI_MONTHS.map((label, index) => ({ value: index + 1, label }))}
          value={day.jm}
          onChange={(event) => change({ jm: Number(event.target.value) })}
        />
        <SelectField
          label="سال"
          options={range(now.jy - 1, 4)}
          value={day.jy}
          onChange={(event) => change({ jy: Number(event.target.value) })}
        />
      </div>
      {isLoading && <TableSkeleton rows={2} columns={3} />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.shifts.length === 0 && <EmptyState message="در این روز نگهبانی شیفت ندارد." />}
      <ul aria-label="نگهبان‌های این روز" className="grid gap-3 md:grid-cols-2">
        {data?.shifts.map((shift) => (
          <li
            key={`${shift.guardId}-${shift.startTime}`}
            className="flex flex-col gap-3 rounded-2xl p-4 text-small"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            <span className="flex flex-wrap items-center justify-between gap-2">
              <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                {hours(shift)}
              </strong>
              {shift.isNow && <Badge label="الان شیفت است" color="emerald" />}
            </span>
            <GuardPeople people={shift.people} />
            {(shift.title || shift.note) && (
              <p className="leading-6">{[shift.title, shift.note].filter(Boolean).join(' · ')}</p>
            )}
          </li>
        ))}
      </ul>
    </Card>
  )
}
