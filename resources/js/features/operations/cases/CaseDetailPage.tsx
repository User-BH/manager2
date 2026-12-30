import { useState } from 'react'
import { useLocation, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { EyeOff, FileText, Loader2, UploadCloud } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { HistoryCard } from '@/shared/ui/DocumentUi'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate } from '../communityParts'
import { Badge } from '../operationsParts'
import { CASE_TEXT, uploadCaseFiles, type CaseBox, type CaseDetail } from './caseData'
import { CaseManagement } from './CaseManagement'
import { CaseSender } from './CaseSender'
import { CaseThread } from './CaseThread'

export const IncidentDetailPage = () => <Gate box="incidents" />
export const ComplaintDetailPage = () => <Gate box="complaints" />

const Gate = ({ box }: { box: CaseBox }) => (
  <FeatureGate feature={CASE_TEXT[box].feature} label={CASE_TEXT[box].list}>
    <Detail box={box} />
  </FeatureGate>
)

/**
 * یک خسارت یا شکایت: شرح و پیوست، گفت‌وگو، رسیدگیِ مدیر و تاریخچه‌ی کامل (۱۴/۶، ۱۶/۱۰). آنچه ثبت شده ویرایش نمی‌شود؛ از کادرِ
 * شرح فقط فایلِ تازه اضافه می‌شود («جزئیات ۵»، بندِ ۱۰).
 */
function Detail({ box }: { box: CaseBox }) {
  const { id = '' } = useParams()
  const from = (useLocation().state as { from?: string } | null)?.from
  const client = useQueryClient()
  const [files, setFiles] = useState<File[]>([])
  const { call, run, isBusy } = useApiAction()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.case(box, id),
    queryFn: ({ signal }) => api<CaseDetail>(`/${box}/${encodeURIComponent(id)}`, { signal }),
  })
  useDocumentTitle(data ? `${data.incident.number} · ${CASE_TEXT[box].noun}` : CASE_TEXT[box].list)

  if (isLoading) return <TableSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null
  const { incident } = data
  const manage = incident.visibility !== undefined
  const invalidate = [queryKeys.operations.all()]

  const upload = () =>
    run(() => uploadCaseFiles(box, id, files), {
      success: 'فایل اضافه شد.',
      errorFallback: 'افزودن فایل ممکن نشد.',
      onDone: () => {
        setFiles([])
        void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
      },
    })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={incident.title}
        back={from ?? `/${box}/${manage ? (incident.fromManager ? 'manage' : 'received') : 'list'}`}
        text={[
          incident.number,
          incident.categoryLabel,
          incident.unitLabel,
          incident.location,
          `تاریخ وقوع: ${incident.occurredOn}`,
          `شدت: ${incident.severityLabel}`,
          incident.fromManager && manage && `گیرنده: ${incident.visibilityLabel}`,
        ]
          .filter(Boolean)
          .join(' · ')}
      >
        <Badge label={incident.statusLabel} color={incident.statusColor} />
      </PageHeader>

      <Card title="شرح">
        <p className="mb-3">
          <CaseSender row={incident} />
        </p>
        <p
          className="whitespace-pre-wrap text-body leading-7"
          style={{ color: 'var(--text-primary)' }}
        >
          {incident.description}
        </p>
        {incident.attachments.length > 0 && (
          <ul
            aria-label="پیوست‌ها"
            className="mt-4 grid gap-2.5 text-small sm:grid-cols-2 lg:grid-cols-3"
          >
            {incident.attachments.map((a) => (
              <li
                key={a.id}
                className="flex min-w-0 items-center gap-2 rounded-xl border p-2.5"
                style={{
                  borderColor: 'var(--border-subtle)',
                  backgroundColor: 'var(--surface-sunken)',
                }}
              >
                <a
                  href={a.url}
                  target="_blank"
                  rel="noopener"
                  className="flex min-w-0 flex-1 items-center gap-3 font-semibold"
                  style={{ color: 'var(--text-primary)' }}
                >
                  <span
                    className="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg"
                    style={{
                      backgroundColor: 'var(--surface-base)',
                      color: 'var(--color-brand-600)',
                    }}
                  >
                    {a.isImage ? (
                      <img
                        src={a.url}
                        alt=""
                        loading="lazy"
                        width={48}
                        height={48}
                        className="h-full w-full object-cover"
                      />
                    ) : (
                      <FileText size={20} aria-hidden />
                    )}
                  </span>
                  <bdi className="truncate">{a.name}</bdi>
                </a>
                {a.hidden && <Badge label="پنهان از اعضا" />}
                {manage && !a.hidden && (
                  <button
                    type="button"
                    aria-label={`پنهان‌کردن ${a.name}`}
                    onClick={() =>
                      void call(
                        `/${box}/${encodeURIComponent(id)}/attachments/${a.id}/hide`,
                        { method: 'POST' },
                        { success: 'پیوست از نمایش برداشته شد.', invalidate },
                      )
                    }
                    style={{ color: 'var(--text-tertiary)' }}
                  >
                    <EyeOff size={13} />
                  </button>
                )}
              </li>
            ))}
          </ul>
        )}
        {incident.canAttach && (
          <div className="mt-4 flex flex-col gap-3">
            <DocumentPicker
              label="افزودن فایل جدید"
              title="افزودن فایل جدید"
              files={files}
              onChange={setFiles}
            />
            {files.length > 0 && (
              <button
                type="button"
                disabled={isBusy}
                onClick={() => void upload()}
                className="flex items-center justify-center gap-2 self-start rounded-xl px-6 py-2.5 text-body font-bold text-white disabled:opacity-60 max-sm:w-full"
                style={{ backgroundColor: 'var(--color-brand-500)' }}
              >
                {isBusy ? (
                  <Loader2 size={15} className="animate-spin" />
                ) : (
                  <UploadCloud size={16} />
                )}
                بارگذاری
              </button>
            )}
          </div>
        )}
      </Card>

      {incident.canWrite && <CaseThread box={box} data={data} />}
      {manage && <CaseManagement key={incident.id} box={box} data={data} />}
      <HistoryCard rows={data.history} />
    </div>
  )
}
