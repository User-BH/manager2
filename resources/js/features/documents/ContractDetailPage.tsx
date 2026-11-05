import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { ArrowRight, Loader2, Pencil, Plus, Save } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { TextField } from '@/shared/ui/Field'
import { FilePicker, ToneBadge } from '@/shared/ui/DocumentUi'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney, formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import {
  AttachmentsCard,
  HistoryCard,
  TextBlock,
  type AttachmentRow,
  type HistoryRow,
} from './documentParts'
import { ContractForm } from './ContractForms'

interface ContractDetail {
  contract: {
    id: number
    title: string
    categoryLabel: string
    status: string
    statusLabel: string
    statusColor: string
    pastEndDate: boolean
    counterparty: string | null
    startsOn: string
    endsOn: string | null
    unitLabel: string | null
    isPrivate: boolean
    visibilityLabel: string
    version: number
    amount?: number | null
    paymentPeriod?: string | null
    escalationTerms?: string | null
    renewalTerms?: string | null
    attachments: AttachmentRow[]
    versions: {
      number: number
      isCurrent: boolean
      changeNote: string | null
      createdAt: string | null
      author: string | null
      fileName: string | null
      fileUrl: string | null
    }[]
    parties: { name: string; relation: string | null }[]
    canEdit: boolean
    category?: string
    unitId?: number | null
    partyIds?: number[]
    startsOnIso?: string
    endsOnIso?: string | null
    alertDays?: number | null
    adminNote?: string | null
    visibility?: string
  }
  history: HistoryRow[]
}

const versionSchema = z.object({
  change_note: z.string().trim().min(3, 'دلیلِ تغییر را بنویسید').max(500),
})

type VersionValues = z.infer<typeof versionSchema>

/** نسخه‌ی تازه: فایلِ قبلی می‌ماند و دلیل لازم است (واحد ۸۸) */
function VersionForm({
  contractId,
  onClose,
  onSaved,
}: {
  contractId: number
  onClose: () => void
  onSaved: () => void
}) {
  const [file, setFile] = useState<File | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)
  const {
    register,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<VersionValues>({
    resolver: zodResolver(versionSchema),
    defaultValues: { change_note: '' },
  })

  async function onSubmit(values: VersionValues) {
    if (!file) {
      setFileError('فایلِ نسخه‌ی تازه را انتخاب کنید.')
      return
    }
    const form = new FormData()
    form.append('change_note', values.change_note)
    form.append('file', file)
    try {
      const res = await api<{ message: string }>(`/contracts/${contractId}/versions`, {
        method: 'POST',
        body: form,
      })
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && error.errors.change_note) {
        setError('change_note', { message: error.errors.change_note[0] })
      } else if (error instanceof ApiError && error.errors.file) {
        setFileError(error.errors.file[0])
      } else {
        alertError(error, 'ثبتِ نسخه ممکن نشد.')
      }
    }
  }

  return (
    <Modal open title="نسخه‌ی تازه‌ی قرارداد" onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField
          label="دلیلِ تغییر"
          error={errors.change_note?.message}
          {...register('change_note')}
        />
        <FilePicker
          file={file}
          onChange={(next) => {
            setFile(next)
            setFileError(null)
          }}
          label="فایلِ نسخه‌ی تازه"
        />
        {fileError && (
          <span className="text-small" style={{ color: 'var(--color-danger)' }}>
            {fileError}
          </span>
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ثبتِ نسخه
        </button>
      </form>
    </Modal>
  )
}

export function ContractDetailPage() {
  useDocumentTitle('قرارداد')
  const { id = '' } = useParams()
  const client = useQueryClient()
  const [modal, setModal] = useState<'edit' | 'version' | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.documents.one('contract', id),
    queryFn: ({ signal }) => api<ContractDetail>(`/contracts/${id}`, { signal }),
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.documents.all() })
  const contract = data?.contract

  async function setStatus(status: string, title: string) {
    const note = await promptText({ title, text: 'توضیح اختیاری است.', confirmLabel: 'ثبت' })
    if (note === null) return
    try {
      const res = await api<{ message: string }>(`/contracts/${id}/status`, {
        method: 'POST',
        body: { status, note: note || null },
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'تغییرِ وضعیت ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <Link
        to="/contracts"
        className="flex items-center gap-1 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        <ArrowRight size={14} />
        قراردادها
      </Link>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {contract && data && (
        <>
          <header className="flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
              {contract.title}
            </h1>
            <span className="flex items-center gap-1.5">
              {contract.pastEndDate && <ToneBadge label="تاریخش گذشته" color="amber" />}
              <ToneBadge label={contract.statusLabel} color={contract.statusColor} />
            </span>
          </header>

          {contract.canEdit && (
            <div className="flex flex-wrap gap-2 text-small">
              {!contract.isPrivate && (
                <button
                  type="button"
                  onClick={() => setModal('edit')}
                  className="flex items-center gap-1 rounded-lg border px-3 py-1.5 font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  <Pencil size={12} />
                  ویرایش
                </button>
              )}
              <button
                type="button"
                onClick={() => setModal('version')}
                className="flex items-center gap-1 rounded-lg border px-3 py-1.5 font-semibold"
                style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
              >
                <Plus size={12} />
                نسخه‌ی تازه
              </button>
              {contract.status === 'active' ? (
                <>
                  <button
                    type="button"
                    onClick={() => void setStatus('ended', 'پایانِ قرارداد')}
                    className="rounded-lg border px-3 py-1.5 font-semibold"
                    style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                  >
                    پایان
                  </button>
                  <button
                    type="button"
                    onClick={() => void setStatus('cancelled', 'لغوِ قرارداد')}
                    className="rounded-lg border px-3 py-1.5 font-semibold"
                    style={{ borderColor: 'var(--border-default)', color: 'var(--color-danger)' }}
                  >
                    لغو
                  </button>
                </>
              ) : (
                <button
                  type="button"
                  onClick={() => void setStatus('active', 'فعال‌کردنِ دوباره‌ی قرارداد')}
                  className="rounded-lg border px-3 py-1.5 font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  فعال‌کردن
                </button>
              )}
            </div>
          )}

          <Card title="اطلاعات">
            <div
              className="flex flex-col gap-3 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {[
                  contract.categoryLabel,
                  contract.unitLabel,
                  `از ${contract.startsOn}`,
                  contract.endsOn && `تا ${contract.endsOn}`,
                  `نمایش: ${contract.visibilityLabel}`,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
              <TextBlock title="طرفِ قرارداد" text={contract.counterparty} />
              {contract.parties.length > 0 && (
                <TextBlock
                  title="طرف‌ها"
                  text={contract.parties
                    .map((p) => (p.relation ? `${p.name} (${p.relation})` : p.name))
                    .join('، ')}
                />
              )}
              {contract.amount != null && (
                <TextBlock title="مبلغ یا تعرفه" text={formatMoney(contract.amount)} />
              )}
              <TextBlock title="دوره‌ی پرداخت" text={contract.paymentPeriod} />
              <TextBlock title="شرایطِ افزایش" text={contract.escalationTerms} />
              <TextBlock title="شرایطِ تمدید" text={contract.renewalTerms} />
              <TextBlock title="یادداشتِ مدیر" text={contract.adminNote} />
            </div>
          </Card>

          {contract.versions.length > 0 && (
            <Card title="نسخه‌ها">
              <ul
                aria-label="نسخه‌ها"
                className="flex flex-col gap-2 text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                {contract.versions.map((v) => (
                  <li key={v.number}>
                    <strong style={{ color: 'var(--text-primary)' }}>
                      نسخه‌ی {formatNumber(v.number)}
                      {v.isCurrent && ' (جاری)'}
                    </strong>
                    {' · '}
                    {[v.createdAt, v.author].filter(Boolean).join(' · ')}
                    {v.changeNote && <p className="mt-0.5">{v.changeNote}</p>}
                    {v.fileUrl && (
                      <a
                        href={v.fileUrl}
                        target="_blank"
                        rel="noopener"
                        className="mt-0.5 block"
                        style={{ color: 'var(--color-brand-600)' }}
                      >
                        {v.fileName}
                      </a>
                    )}
                  </li>
                ))}
              </ul>
            </Card>
          )}

          <AttachmentsCard
            basePath={`/contracts/${contract.id}`}
            rows={contract.attachments}
            canEdit={contract.canEdit}
          />
          <HistoryCard rows={data.history} />

          {modal === 'version' && (
            <VersionForm
              contractId={contract.id}
              onClose={() => setModal(null)}
              onSaved={() => {
                setModal(null)
                refresh()
              }}
            />
          )}
          {modal === 'edit' && (
            <ContractForm
              contract={{
                id: contract.id,
                title: contract.title,
                category: contract.category ?? '',
                counterparty: contract.counterparty,
                unitId: contract.unitId ?? null,
                partyIds: contract.partyIds ?? [],
                startsOnIso: contract.startsOnIso ?? '',
                endsOnIso: contract.endsOnIso ?? null,
                amount: contract.amount ?? null,
                paymentPeriod: contract.paymentPeriod ?? null,
                escalationTerms: contract.escalationTerms ?? null,
                renewalTerms: contract.renewalTerms ?? null,
                alertDays: contract.alertDays ?? null,
                adminNote: contract.adminNote ?? null,
                visibility: contract.visibility ?? 'restricted',
              }}
              onClose={() => setModal(null)}
              onSaved={() => {
                setModal(null)
                refresh()
              }}
            />
          )}
        </>
      )}
    </div>
  )
}
