import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { EyeOff } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { HistoryCard } from '@/shared/ui/DocumentUi'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton, FeatureGate } from '../communityParts'
import { Badge, FilePicker } from '../operationsParts'
import { CASE_TEXT, type CaseBox, type CaseDetail } from './caseData'
import { CaseManagement } from './CaseManagement'
import { CaseThread } from './CaseThread'

export const IncidentDetailPage = () => <Gate box="incidents" />
export const ComplaintDetailPage = () => <Gate box="complaints" />

const Gate = ({ box }: { box: CaseBox }) => (
  <FeatureGate feature={CASE_TEXT[box].feature} label={CASE_TEXT[box].list}>
    <Detail box={box} />
  </FeatureGate>
)

/** یک خسارت یا شکایت: شرح و پیوست، گفت‌وگو، رسیدگیِ مدیر و تاریخچه‌ی کامل (۱۴/۶، ۱۶/۱۰) */
function Detail({ box }: { box: CaseBox }) {
  const { id = '' } = useParams()
  const client = useQueryClient()
  const [file, setFile] = useState<File | null>(null)
  const { call, isBusy } = useApiAction()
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

  async function upload() {
    if (!file) return
    const form = new FormData()
    form.append('attachment', file)
    await call(
      `/${box}/${encodeURIComponent(id)}/attachments`,
      { method: 'POST', body: form },
      {
        success: 'پیوست اضافه شد.',
        errorFallback: 'افزودنِ پیوست ممکن نشد.',
        onDone: () => {
          setFile(null)
          void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
        },
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={incident.title}
        back={manage && incident.fromManager ? `/${box}/manage` : `/${box}/list`}
        text={[
          incident.number,
          incident.categoryLabel,
          incident.unitLabel,
          incident.location,
          `تاریخ وقوع: ${incident.occurredOn}`,
          `شدت: ${incident.severityLabel}`,
          incident.reporter && `ثبت‌کننده: ${incident.reporter}`,
          incident.fromManager &&
            (manage ? `گیرنده: ${incident.visibilityLabel}` : 'فرستنده: مدیریت'),
        ]
          .filter(Boolean)
          .join(' · ')}
      >
        <Badge label={incident.statusLabel} color={incident.statusColor} />
      </PageHeader>

      <Card title="شرح">
        <p
          className="whitespace-pre-wrap text-body leading-7"
          style={{ color: 'var(--text-primary)' }}
        >
          {incident.description}
        </p>
        {incident.attachments.length > 0 && (
          <ul aria-label="پیوست‌ها" className="mt-3 flex flex-col gap-1 text-small">
            {incident.attachments.map((a) => (
              <li key={a.id} className="flex items-center gap-2">
                <a
                  href={a.url}
                  target="_blank"
                  rel="noopener"
                  style={{ color: 'var(--color-brand-600)' }}
                >
                  {a.name}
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
          <div className="mt-3 flex flex-wrap items-center gap-2">
            <FilePicker file={file} onChange={setFile} label="افزودنِ تصویر یا فایل" />
            {file && <ActionButton label="بارگذاری" busy={isBusy} onClick={() => void upload()} />}
          </div>
        )}
      </Card>

      {incident.canWrite && <CaseThread box={box} data={data} />}
      {manage && <CaseManagement key={incident.id} box={box} data={data} />}
      <HistoryCard rows={data.history} />
    </div>
  )
}
