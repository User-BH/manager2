import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { ArrowRight, Loader2, Pencil, Send } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { TextField } from '@/shared/ui/Field'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import {
  AttachmentsCard,
  HistoryCard,
  TextBlock,
  type AttachmentRow,
  type HistoryRow,
} from './documentParts'
import { MinuteForm } from './MinuteForm'

interface Version {
  number: number
  isCurrent: boolean
  title: string
  heldOn: string
  heldOnIso: string
  location: string | null
  attendees: string | null
  agenda: string | null
  summary: string | null
  body: string
  decisions: string | null
  changeNote: string | null
  createdAt: string | null
  author: string | null
  fileUrl: string | null
  fileName: string | null
  confirmations: { name: string; at: string }[]
}

interface MinuteDetail {
  minute: {
    id: number
    title: string
    status: string
    statusLabel: string
    statusColor: string
    visibilityLabel: string
    currentVersion: number
    confirmNotice: string
    signers: string[]
    canConfirm: boolean
    poll: {
      question: string
      closed: boolean
      totalVotes: number
      weightLabel: string
      options: { label: string; votes: number; share: number }[]
    } | null
    attachments: AttachmentRow[]
    visibility?: string
    unitIds?: number[]
    signerIds?: number[]
    messagePollId?: number | null
  }
  versions: Version[]
  history: HistoryRow[]
  can: { manage: boolean }
}

const confirmSchema = z.object({
  code: z.string().regex(/^\d{6}$/, 'کدِ شش‌رقمی را وارد کنید'),
})

type ConfirmValues = z.infer<typeof confirmSchema>

/** تأییدِ نسخه‌ی جاری با کدِ پیامکی (تصمیمِ د-۷، واحد ۸۱). برچسب صریح است: تأییدِ داخلی، نه امضای الکترونیکیِ قانونی. */
function ConfirmCard({
  minuteId,
  version,
  notice,
  onDone,
}: {
  minuteId: number
  version: number
  notice: string
  onDone: () => void
}) {
  const [sent, setSent] = useState(false)
  const [sending, setSending] = useState(false)
  const {
    register,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<ConfirmValues>({ resolver: zodResolver(confirmSchema), defaultValues: { code: '' } })

  async function sendCode() {
    setSending(true)
    try {
      const res = await api<{ message: string }>(`/meeting-minutes/${minuteId}/confirmation-code`, {
        method: 'POST',
      })
      toastSuccess(res.message)
      setSent(true)
    } catch (error) {
      alertError(error, 'ارسالِ کد ممکن نشد.')
    } finally {
      setSending(false)
    }
  }

  async function onSubmit(values: ConfirmValues) {
    try {
      const res = await api<{ message: string }>(`/meeting-minutes/${minuteId}/confirm`, {
        method: 'POST',
        body: { version, code: values.code },
      })
      toastSuccess(res.message)
      onDone()
    } catch (error) {
      if (error instanceof ApiError && error.errors.code) {
        setError('code', { message: error.errors.code[0] })
        return
      }
      alertError(error, 'ثبتِ تأیید ممکن نشد.')
      onDone()
    }
  }

  return (
    <Card title={`تأییدِ نسخه‌ی ${formatNumber(version)}`}>
      <div className="flex flex-col gap-3 text-small" style={{ color: 'var(--text-secondary)' }}>
        <p className="leading-6">
          {notice}. تأیید به همین نسخه می‌چسبد و لغو نمی‌شود؛ اگر متن اصلاح شود، نسخه‌ی تازه دوباره
          تأیید می‌خواهد.
        </p>
        {sent ? (
          <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-2">
            <TextField
              label="کدِ پیامک‌شده"
              dir="ltr"
              inputMode="numeric"
              autoComplete="one-time-code"
              error={errors.code?.message}
              {...register('code')}
            />
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isSubmitting && <Loader2 size={15} className="animate-spin" />}
              ثبتِ تأیید
            </button>
          </form>
        ) : (
          <button
            type="button"
            disabled={sending}
            onClick={() => void sendCode()}
            className="flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {sending ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}
            دریافتِ کدِ تأیید
          </button>
        )}
      </div>
    </Card>
  )
}

export function MinuteDetailPage() {
  useDocumentTitle('صورت‌جلسه')
  const { id = '' } = useParams()
  const client = useQueryClient()
  const [editing, setEditing] = useState(false)
  const [selected, setSelected] = useState<number | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.documents.one('minute', id),
    queryFn: ({ signal }) => api<MinuteDetail>(`/meeting-minutes/${id}`, { signal }),
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.documents.all() })

  async function act(action: 'publish' | 'archive', fallback: string) {
    try {
      const res = await api<{ message: string }>(`/meeting-minutes/${id}/${action}`, {
        method: 'POST',
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, fallback)
    }
  }

  const minute = data?.minute
  const current = data?.versions.find((v) => v.isCurrent)
  const shown = data?.versions.find((v) => v.number === selected) ?? current
  const manage = data?.can.manage ?? false

  return (
    <div className="flex flex-col gap-5">
      <Link
        to="/minutes"
        className="flex items-center gap-1 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        <ArrowRight size={14} />
        صورت‌جلسات
      </Link>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {minute && shown && current && data && (
        <>
          <header className="flex flex-wrap items-center justify-between gap-3">
            <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
              {shown.title}
            </h1>
            <span className="flex items-center gap-1.5">
              <ToneBadge label={`نسخه‌ی ${formatNumber(shown.number)}`} />
              <ToneBadge label={minute.statusLabel} color={minute.statusColor} />
            </span>
          </header>

          {minute.canConfirm && (
            <ConfirmCard
              minuteId={minute.id}
              version={minute.currentVersion}
              notice={minute.confirmNotice}
              onDone={refresh}
            />
          )}

          {manage && minute.status !== 'archived' && (
            <div className="flex flex-wrap gap-2 text-small">
              <button
                type="button"
                onClick={() => setEditing(true)}
                className="flex items-center gap-1 rounded-lg border px-3 py-1.5 font-semibold"
                style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
              >
                <Pencil size={12} />
                ویرایش
              </button>
              {minute.status === 'draft' && (
                <button
                  type="button"
                  onClick={() => void act('publish', 'انتشار ممکن نشد.')}
                  className="rounded-lg px-3 py-1.5 font-bold text-white"
                  style={{ backgroundColor: 'var(--color-brand-500)' }}
                >
                  انتشار
                </button>
              )}
              {minute.status === 'published' && (
                <button
                  type="button"
                  onClick={() => void act('archive', 'بایگانی ممکن نشد.')}
                  className="rounded-lg border px-3 py-1.5 font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  بایگانی
                </button>
              )}
            </div>
          )}

          <Card title="متن">
            <div className="flex flex-col gap-3">
              {data.versions.length > 1 && (
                <label
                  className="flex items-center gap-2 text-small"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  نسخه
                  <select
                    aria-label="نسخه"
                    value={shown.number}
                    onChange={(e) => setSelected(Number(e.target.value))}
                    className="field rounded-lg px-2 py-1"
                  >
                    {data.versions.map((v) => (
                      <option key={v.number} value={v.number}>
                        {formatNumber(v.number)}
                        {v.isCurrent ? ' (جاری)' : ''}
                      </option>
                    ))}
                  </select>
                </label>
              )}
              <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {[shown.heldOn, shown.location, manage && `نمایش: ${minute.visibilityLabel}`]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
              <TextBlock title="دلیلِ تغییر" text={shown.changeNote} />
              <TextBlock title="شرکت‌کنندگان" text={shown.attendees} />
              <TextBlock title="دستورِ جلسه" text={shown.agenda} />
              <TextBlock title="خلاصه" text={shown.summary} />
              <TextBlock title="متن" text={shown.body} />
              <TextBlock title="تصمیم‌ها" text={shown.decisions} />
              {shown.fileUrl && (
                <a
                  href={shown.fileUrl}
                  target="_blank"
                  rel="noopener"
                  className="text-small font-semibold"
                  style={{ color: 'var(--color-brand-600)' }}
                >
                  فایلِ نهایی: {shown.fileName}
                </a>
              )}
            </div>
          </Card>

          {minute.poll && (
            <Card title="نتیجه‌ی نظرسنجی">
              <div
                className="flex flex-col gap-1.5 text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                <strong style={{ color: 'var(--text-primary)' }}>{minute.poll.question}</strong>
                <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  از رأی‌های ثبت‌شده در نظرسنجی · {minute.poll.weightLabel} ·{' '}
                  {formatNumber(minute.poll.totalVotes)} رأی‌دهنده
                </span>
                <ul className="flex flex-col gap-1">
                  {minute.poll.options.map((option) => (
                    <li key={option.label}>
                      {option.label}: {formatNumber(option.votes)} رأی ({formatNumber(option.share)}
                      ٪)
                    </li>
                  ))}
                </ul>
              </div>
            </Card>
          )}

          <Card title="تأییدها">
            <div
              className="flex flex-col gap-2 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                {minute.confirmNotice}
              </p>
              {minute.signers.length > 0 && <p>تأییدکنندگان: {minute.signers.join('، ')}</p>}
              {shown.confirmations.length === 0 ? (
                <p>برای این نسخه تأییدی ثبت نشده است.</p>
              ) : (
                <ul aria-label="تأییدها" className="flex flex-col gap-1">
                  {shown.confirmations.map((row) => (
                    <li key={`${row.name}-${row.at}`}>
                      <strong style={{ color: 'var(--text-primary)' }}>{row.name}</strong> ·{' '}
                      {row.at}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </Card>

          <AttachmentsCard
            basePath={`/meeting-minutes/${minute.id}`}
            rows={minute.attachments}
            canEdit={manage && minute.status !== 'archived'}
          />
          <HistoryCard rows={data.history} />

          {editing && (
            <MinuteForm
              minute={{
                id: minute.id,
                published: minute.status === 'published',
                visibility: minute.visibility ?? 'managers',
                unitIds: minute.unitIds ?? [],
                signerIds: minute.signerIds ?? [],
                messagePollId: minute.messagePollId ?? null,
                title: current.title,
                heldOnIso: current.heldOnIso,
                location: current.location,
                attendees: current.attendees,
                agenda: current.agenda,
                summary: current.summary,
                body: current.body,
                decisions: current.decisions,
              }}
              onClose={() => setEditing(false)}
              onSaved={() => {
                setEditing(false)
                setSelected(null)
                refresh()
              }}
            />
          )}
        </>
      )}
    </div>
  )
}
