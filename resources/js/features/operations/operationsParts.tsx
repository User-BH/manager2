import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Paperclip, Phone, Send, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { api } from '@/shared/lib/api'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { isoOf, todayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ATTACHMENT_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'

export interface Option {
  value: string | number
  label: string
}

/** امروز به وقتِ تهران، به قالبِ میلادیِ سرور؛ نیمه‌شبِ UTC روز را عوض نمی‌کند */
export const today = () => {
  const { jy, jm, jd } = todayInTehran()
  return isoOf(jy, jm, jd)
}

const TONES: Record<string, string> = {
  sky: 'info',
  amber: 'warning',
  emerald: 'success',
  rose: 'danger',
  slate: 'neutral',
}

/** نشانِ وضعیت؛ نامِ رنگ از سرور و همان توکن‌های `--tone-*` */
export function Badge({ label, color = 'slate' }: { label: string; color?: string }) {
  const tone = TONES[color] ?? 'neutral'
  return (
    <span
      className="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-tiny font-semibold"
      style={{ backgroundColor: `var(--tone-${tone}-bg)`, color: `var(--tone-${tone}-fg)` }}
    >
      {label}
    </span>
  )
}

/** تماس با لمس، هرگز خودکار */
export function PhoneLink({ phone }: { phone: string }) {
  return (
    <a
      href={`tel:${phone}`}
      dir="ltr"
      className="flex items-center gap-1 text-small font-bold tabular-nums"
      style={{ color: 'var(--color-brand-600)' }}
    >
      <Phone size={12} />
      {phone}
    </a>
  )
}

/** پیوستِ اختیاری: تصویر یا PDF؛ همان قاعده‌ی سرور */
export function FilePicker({
  file,
  onChange,
  label = 'افزودنِ پیوست (اختیاری)',
}: {
  file: File | null
  onChange: (file: File | null) => void
  label?: string
}) {
  const [problem, setProblem] = useState<string | null>(null)

  function pick(next: File | null) {
    const issue = next ? uploadProblem(next, ATTACHMENT_EXTENSIONS) : null
    setProblem(issue)
    if (!issue) onChange(next)
  }

  return (
    <div className="flex flex-col gap-1 text-small">
      {file ? (
        <span
          className="flex items-center gap-2 rounded-lg px-3 py-2"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <Paperclip size={13} />
          <span className="flex-1 truncate">{file.name}</span>
          <button type="button" onClick={() => pick(null)} aria-label="حذف پیوست">
            <X size={14} />
          </button>
        </span>
      ) : (
        <label
          className="flex cursor-pointer items-center gap-1.5"
          style={{ color: 'var(--color-brand-500)' }}
        >
          <Paperclip size={14} />
          {label}
          <input
            type="file"
            accept={acceptFor(ATTACHMENT_EXTENSIONS)}
            className="hidden"
            onChange={(e) => pick(e.target.files?.[0] ?? null)}
          />
        </label>
      )}
      {problem && <span style={{ color: 'var(--color-danger)' }}>{problem}</span>}
    </div>
  )
}

const reportSchema = z.object({
  topic: z.string().trim().min(3, 'موضوع را بنویسید').max(150),
  body: z.string().trim().min(5, 'شرح را بنویسید').max(3000),
  occurred_on: z.string().min(1, 'تاریخ را انتخاب کنید'),
})

type ReportValues = z.infer<typeof reportSchema>

/** گزارشِ مشکلِ ساکن (سندِ واحد ۷۰): تاریخ، موضوع، شرح و پیوستِ اختیاری. حقی برای تغییرِ سرویس یا شیفت نمی‌دهد. */
export function ReportModal({
  type,
  subjectId,
  title,
  onClose,
}: {
  type: 'service' | 'guard'
  subjectId: number | null
  title: string
  onClose: () => void
}) {
  const client = useQueryClient()
  const [file, setFile] = useState<File | null>(null)
  const {
    register,
    control,
    setValue,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<ReportValues>({
    resolver: zodResolver(reportSchema),
    defaultValues: { topic: '', body: '', occurred_on: today() },
  })
  const occurredOn = useWatch({ control, name: 'occurred_on' })

  async function onSubmit(values: ReportValues) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => form.append(key, value))
    form.append('subject_type', type)
    if (subjectId !== null) form.append('subject_id', String(subjectId))
    if (file) form.append('attachment', file)
    try {
      const res = await api<{ message: string }>('/operation-reports', {
        method: 'POST',
        body: form,
      })
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
      onClose()
    } catch (error) {
      alertError(error, 'ثبتِ گزارش ممکن نشد.')
    }
  }

  return (
    <Modal open title={title} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="موضوع" error={errors.topic?.message} {...register('topic')} />
        <TextAreaField label="شرح" rows={4} error={errors.body?.message} {...register('body')} />
        <JalaliDatePicker
          label="تاریخ"
          value={occurredOn}
          onChange={(iso) => setValue('occurred_on', iso, { shouldValidate: true })}
          error={errors.occurred_on?.message}
          maxToday
        />
        <FilePicker file={file} onChange={setFile} />
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}
          ثبتِ گزارش
        </button>
      </form>
    </Modal>
  )
}

interface ReportRow {
  id: number
  subjectLabel: string
  topic: string
  body: string
  occurredOn: string
  status: string
  statusLabel: string
  statusColor: string
  response: string | null
  hasAttachment: boolean
  reporter?: string | null
  unit?: string | null
}

/** گزارش‌های مشکل: مدیر همه و رسیدگی؛ ساکن فقط گزارش‌های خودش و پاسخ. سرور مرز را نگه می‌دارد. */
export function ReportsCard({ type }: { type: 'service' | 'guard' }) {
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const { data } = useQuery({
    queryKey: queryKeys.operations.reports({ type, page }),
    queryFn: ({ signal }) =>
      api<{
        data: ReportRow[]
        meta: PageMeta
        can: { manage: boolean }
        statuses: { value: string; label: string }[]
      }>(`/operation-reports?page=${page}&type=${type}`, { signal }),
  })

  async function respond(row: ReportRow, status: string) {
    const response = await promptText({
      title: 'پاسخ به گزارش',
      text: 'این متن را ثبت‌کننده می‌بیند (اختیاری).',
      defaultValue: row.response ?? '',
      confirmLabel: 'ثبت',
    })
    if (response === null) return
    try {
      const res = await api<{ message: string }>(`/operation-reports/${row.id}/respond`, {
        method: 'POST',
        body: { status, response: response || null },
      })
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
    } catch (error) {
      alertError(error, 'ثبتِ پاسخ ممکن نشد.')
    }
  }

  if (!data || data.data.length === 0) return null

  return (
    <Card title={data.can.manage ? 'گزارش‌های مشکل' : 'گزارش‌های من'}>
      <ul className="flex flex-col gap-2">
        {data.data.map((row) => (
          <li
            key={row.id}
            className="flex flex-col gap-1 rounded-xl px-3.5 py-3 text-small"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            <div className="flex flex-wrap items-center justify-between gap-2">
              <strong style={{ color: 'var(--text-primary)' }}>{row.topic}</strong>
              <Badge label={row.statusLabel} color={row.statusColor} />
            </div>
            <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              {[row.subjectLabel, row.occurredOn, row.reporter, row.unit]
                .filter(Boolean)
                .join(' · ')}
            </span>
            <p className="whitespace-pre-wrap leading-6">{row.body}</p>
            {row.hasAttachment && (
              <a
                href={`/api/v1/operation-reports/${row.id}/attachment`}
                target="_blank"
                rel="noopener"
                style={{ color: 'var(--color-brand-600)' }}
              >
                دیدنِ پیوست
              </a>
            )}
            {row.response && <p style={{ color: 'var(--text-primary)' }}>پاسخ: {row.response}</p>}
            {data.can.manage && (
              <div className="mt-1 flex flex-wrap gap-1.5">
                {data.statuses
                  .filter((s) => s.value !== row.status)
                  .map((s) => (
                    <button
                      key={s.value}
                      type="button"
                      onClick={() => void respond(row, s.value)}
                      className="rounded-lg border px-2.5 py-1 font-semibold"
                      style={{ borderColor: 'var(--border-default)' }}
                    >
                      {s.label}
                    </button>
                  ))}
              </div>
            )}
          </li>
        ))}
      </ul>
      <Pager meta={data.meta} onChange={setPage} noun="گزارش" />
    </Card>
  )
}
