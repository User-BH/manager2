import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { motion } from 'framer-motion'
import {
  Banknote,
  CalendarDays,
  Info,
  Link2,
  MapPin,
  MessageSquareWarning,
  Pencil,
  Plus,
  Trash2,
  Wrench,
} from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatMoney, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, ManageGate, RatingRow } from './communityParts'
import { Badge, PhoneLink, ReportModal, ReportsCard } from './operationsParts'
import { RatingDetailsModal } from './RatingDetailsModal'
import { ServiceForm, type Service, type ServicesResponse } from './ServiceForm'

export const ServicesPage = () => <Services manage={false} />

export const ServicesManagePage = () => (
  <ManageGate permission="periodic_services">
    <Services manage />
  </ManageGate>
)

/**
 * سرویس‌های دوره‌ای (۱۴/۶، ۱۶/۱۰): کارتِ «سرویس‌ها» برای همه — مجری، تماس، ساعت، درصدِ رضایت و گزارشِ مشکل — و کارتِ «ایجاد» با
 * ثبت، ویرایش، توقف و حذف. ثبتِ برنامه هزینه نمی‌سازد.
 */
function Services({ manage }: { manage: boolean }) {
  const title = manage ? 'ایجاد سرویس دوره‌ای' : 'سرویس‌های دوره‌ای'
  useDocumentTitle(title)
  const client = useQueryClient()
  const [form, setForm] = useState<{ service: Service | null } | null>(null)
  const [reporting, setReporting] = useState<Service | null>(null)
  const [details, setDetails] = useState<Service | null>(null)
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.operations.all()]

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.services(),
    queryFn: ({ signal }) => api<ServicesResponse>('/services', { signal }),
  })
  // کسی که مدیریت می‌کند پایان‌یافته‌ها را در «ایجاد» می‌بیند، نه در تابلوی همه
  const rows = (data?.data ?? []).filter((s) => manage || s.status !== 'ended')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={title} back="/services">
        {manage && data?.can.manage && (
          <button
            type="button"
            onClick={() => setForm({ service: null })}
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
      {data && rows.length === 0 && (
        <Card>
          <EmptyState
            message="سرویسی ثبت نشده است."
            hint={manage ? 'با دکمه‌ی «ایجاد» اولین سرویس را ثبت کنید.' : undefined}
          />
        </Card>
      )}

      <ul className="grid gap-4 md:grid-cols-2">
        {rows.map((service, index) => (
          <motion.li
            key={service.id}
            aria-label={service.title}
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
            <ServiceFace service={service} currency={data?.currency ?? ''} />
            <RatingRow
              value={service}
              name={service.title}
              canRate={!manage && data?.can.rate === true && service.status !== 'ended'}
              onRate={(score, comment) =>
                void call(
                  `/services/${service.id}/rate`,
                  { method: 'POST', body: { score, comment } },
                  {
                    key: service.id,
                    success: 'امتیاز شما ثبت شد.',
                    errorFallback: 'ثبت امتیاز ممکن نشد.',
                    invalidate,
                  },
                )
              }
            />
            {!manage && data?.can.rate && (
              <ActionButton
                label="گزارش مشکل"
                ariaLabel={`گزارش مشکل ${service.title}`}
                icon={<MessageSquareWarning size={13} />}
                onClick={() => setReporting(service)}
              />
            )}
            {manage && data && (
              <div
                className="mt-auto flex flex-wrap items-center gap-2 border-t pt-3"
                style={{ borderColor: 'var(--border-subtle)' }}
              >
                <InternalNotes service={service} />
                <ActionButton
                  label="ویرایش"
                  ariaLabel={`ویرایش ${service.title}`}
                  icon={<Pencil size={13} />}
                  onClick={() => setForm({ service })}
                />
                <ActionButton
                  label="جزئیات"
                  ariaLabel={`جزئیات ${service.title}`}
                  icon={<Info size={13} />}
                  onClick={() => setDetails(service)}
                />
                {(['active', 'paused', 'ended'] as const)
                  .filter((status) => status !== service.status)
                  .map((status) => (
                    <ActionButton
                      key={status}
                      label={{ active: 'ادامه', paused: 'توقف', ended: 'پایان' }[status]}
                      busy={isPending(`${service.id}-${status}`)}
                      onClick={() =>
                        void call(
                          `/services/${service.id}/status`,
                          { method: 'POST', body: { status } },
                          {
                            key: `${service.id}-${status}`,
                            success: 'وضعیت سرویس عوض شد.',
                            invalidate,
                          },
                        )
                      }
                    />
                  ))}
                <ActionButton
                  label="حذف"
                  ariaLabel={`حذف ${service.title}`}
                  danger
                  icon={<Trash2 size={13} />}
                  busy={isPending(service.id)}
                  onClick={() =>
                    void call(
                      `/services/${service.id}`,
                      { method: 'DELETE' },
                      {
                        key: service.id,
                        confirm: {
                          title: `سرویس «${service.title}» حذف شود؟`,
                          text: 'از فهرست، تقویم و دفترچه‌ی تلفن حذف می‌شود.',
                          confirmLabel: 'حذف کن',
                          danger: true,
                        },
                        success: 'سرویس حذف شد.',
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

      {/* گزارش‌های خودِ عضو در تابلو؛ رسیدگیِ مدیر در «ایجاد» */}
      {data && (manage || !data.can.manage) && <ReportsCard type="service" />}

      {form && data && (
        <ServiceForm
          service={form.service}
          categories={data.categories}
          currency={data.currency}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
          }}
        />
      )}
      {details && (
        <RatingDetailsModal
          kind="services"
          id={details.id}
          title={details.title}
          rating={details}
          onClose={() => setDetails(null)}
        />
      )}
      {reporting && (
        <ReportModal
          type="service"
          subjectId={reporting.id}
          title={`گزارش مشکل: ${reporting.title}`}
          onClose={() => setReporting(null)}
        />
      )}
    </div>
  )
}

function ServiceFace({ service, currency }: { service: Service; currency: string }) {
  const image = `/api/v1/services/${service.id}/attachment`
  const people = [service.providerCompany, service.contactName].filter(Boolean).join(' · ')
  return (
    <>
      <div className="flex items-start gap-3.5">
        {service.hasImage ? (
          <img
            src={image}
            alt={service.title}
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
            <Wrench size={28} />
          </span>
        )}
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
              {service.title}
            </h2>
            <Badge
              label={service.statusLabel}
              color={service.status === 'active' ? 'emerald' : 'slate'}
            />
          </div>
          <p className="mt-0.5">{service.categoryLabel}</p>
          {people && <p className="mt-0.5">{people}</p>}
          {service.contactPhone && <PhoneLink phone={service.contactPhone} />}
        </div>
      </div>
      <p className="flex flex-wrap items-center gap-x-3 gap-y-1">
        <span className="flex items-center gap-1.5">
          <CalendarDays size={13} />
          {service.repeatLabel} · ساعت {toPersianDigits(service.startTime)}
        </span>
        {service.next && (
          <strong style={{ color: 'var(--color-brand-600)' }}>نوبت بعد: {service.next}</strong>
        )}
        {service.link && (
          <a
            href={service.link}
            target="_blank"
            rel="noopener noreferrer"
            className="flex max-w-full items-center gap-1.5 font-bold"
            style={{ color: 'var(--color-brand-600)' }}
          >
            <Link2 size={13} className="shrink-0" />
            <span dir="ltr" className="truncate">
              {service.link.replace(/^https?:\/\//, '')}
            </span>
          </a>
        )}
        {service.estimatedCost !== null && (
          <span className="flex items-center gap-1.5">
            <Banknote size={13} />
            هزینه‌ی برآوردی: {formatMoney(service.estimatedCost)} {currency}
          </span>
        )}
        {service.location && (
          <span className="flex items-center gap-1.5">
            <MapPin size={13} />
            {service.location}
          </span>
        )}
      </p>
      {service.description && <p className="leading-6">{service.description}</p>}
      {service.hasAttachment && !service.hasImage && (
        <a
          href={image}
          target="_blank"
          rel="noopener"
          className="font-semibold"
          style={{ color: 'var(--color-brand-600)' }}
        >
          پیوست
        </a>
      )}
    </>
  )
}

/** فقط در «ایجاد»: یادداشتِ مدیر و آنچه واحدها نمی‌بینند */
function InternalNotes({ service }: { service: Service }) {
  const hidden = [
    service.showPhone === false && 'شماره‌ی تماس',
    service.showLink === false && service.link && 'لینک',
    service.showCompany === false && service.providerCompany && 'نام شرکت',
    service.showCost === false && service.estimatedCost !== null && 'هزینه‌ی برآوردی',
  ].filter(Boolean)
  const notes = [
    service.adminNote && `یادداشت: ${service.adminNote}`,
    service.visibleToUnits === false
      ? 'به واحدها نشان داده نمی‌شود.'
      : hidden.length > 0 && `واحدها نمی‌بینند: ${hidden.join('، ')}`,
  ].filter(Boolean)
  return notes.length > 0 ? <p className="w-full leading-6">{notes.join(' · ')}</p> : null
}
