import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowRight, EyeOff } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { SelectField } from '@/shared/ui/Field'
import { api } from '@/shared/lib/api'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { Badge, FilePicker, type Option } from './operationsParts'

interface IncidentDetail {
  incident: {
    id: number
    number: string
    title: string
    categoryLabel: string
    severityLabel: string
    status: string
    statusLabel: string
    statusColor: string
    occurredOn: string
    unitLabel: string
    description: string
    location: string | null
    canAttach: boolean
    attachments: { id: number; name: string; hidden: boolean; url: string }[]
    reporter?: string | null
    assigneeId?: number | null
    adminNote?: string | null
    visibility?: string
    visibleUnitIds?: number[]
    expenseId?: number | null
    expense?: { title: string; amount: number } | null
  }
  history: { at: string | null; summary: string; note: string | null; actor: string | null }[]
  managers: Option[]
  units: Option[]
}

const STATUSES = [
  { value: 'registered', label: 'ثبت‌شده' },
  { value: 'under_review', label: 'در حال بررسی' },
  { value: 'resolved', label: 'حل‌شده' },
]

const VISIBILITIES = [
  { value: 'managers', label: 'فقط مدیران و ثبت‌کننده' },
  { value: 'units', label: 'واحدهای مشخص' },
  { value: 'all', label: 'همه‌ی اعضا' },
]

/** یک حادثه (۱۴/۶؛ سندِ واحد ۷۲–۷۷): جزئیات و تاریخچه؛ رسیدگی و سیاستِ نمایش فقط برای مدیر. هر تغییر ردی در تاریخچه می‌گذارد. */
export function IncidentDetailPage() {
  const { id = '' } = useParams()
  const client = useQueryClient()
  const [file, setFile] = useState<File | null>(null)
  const [saving, setSaving] = useState(false)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.incident(id),
    queryFn: ({ signal }) =>
      api<IncidentDetail>(`/incidents/${encodeURIComponent(id)}`, { signal }),
  })
  const expenses = useQuery({
    queryKey: queryKeys.operations.expenseOptions(),
    queryFn: ({ signal }) =>
      api<{ data: { id: number; title: string; amount: number }[] }>('/services/expense-options', {
        signal,
      }),
    enabled: data?.incident.visibility !== undefined,
  })
  useDocumentTitle(data ? `${data.incident.number} · حوادث` : 'حوادث')

  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.operations.all() })

  async function change(body: Record<string, unknown>) {
    setSaving(true)
    try {
      const res = await api<{ message: string }>(`/incidents/${encodeURIComponent(id)}`, {
        method: 'PATCH',
        body,
      })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'تغییرِ حادثه ممکن نشد.')
    } finally {
      setSaving(false)
    }
  }

  async function changeStatus(status: string) {
    const note = await promptText({
      title: 'تغییرِ وضعیت',
      text: 'توضیحِ اختیاری؛ در تاریخچه می‌ماند و ثبت‌کننده می‌بیند.',
      confirmLabel: 'ثبت',
    })
    if (note !== null) await change({ status, public_note: note || null })
  }

  async function addNote() {
    const note = await promptText({
      title: 'یادداشتِ مدیر',
      text: 'فقط مدیران می‌بینند.',
      defaultValue: data?.incident.adminNote ?? '',
      confirmLabel: 'ثبت',
    })
    if (note !== null) await change({ admin_note: note || null })
  }

  async function chooseUnits() {
    const list = data?.units ?? []
    const answer = await promptText({
      title: 'واحدهای مجاز',
      text: `شماره‌ی واحدها را با فاصله بنویسید. موجود: ${list.map((u) => u.label.replace('واحد ', '')).join('، ')}`,
      confirmLabel: 'ثبت',
      required: true,
    })
    if (answer === null) return
    const wanted = answer.split(/[\s,،]+/).filter(Boolean)
    const ids = list
      .filter((u) => wanted.includes(u.label.replace('واحد ', '')))
      .map((u) => u.value)
    await change({ visibility: 'units', unit_ids: ids })
  }

  async function upload() {
    if (!file) return
    const form = new FormData()
    form.append('attachment', file)
    try {
      const res = await api<{ message: string }>(
        `/incidents/${encodeURIComponent(id)}/attachments`,
        { method: 'POST', body: form },
      )
      toastSuccess(res.message)
      setFile(null)
      refresh()
    } catch (err) {
      alertError(err, 'افزودنِ پیوست ممکن نشد.')
    }
  }

  async function hide(attachment: number) {
    try {
      const res = await api<{ message: string }>(
        `/incidents/${encodeURIComponent(id)}/attachments/${attachment}/hide`,
        { method: 'POST' },
      )
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, 'پنهان‌کردنِ پیوست ممکن نشد.')
    }
  }

  const incident = data?.incident
  const manage = incident?.visibility !== undefined

  return (
    <div className="flex flex-col gap-5">
      <Link
        to="/incidents"
        className="flex items-center gap-1 text-small"
        style={{ color: 'var(--color-brand-600)' }}
      >
        <ArrowRight size={14} />
        همه‌ی حوادث
      </Link>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {incident && (
        <>
          <header className="flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-0">
              <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
                {incident.title}
              </h1>
              <p className="mt-1 text-small" style={{ color: 'var(--text-tertiary)' }}>
                {[
                  incident.number,
                  incident.categoryLabel,
                  incident.unitLabel,
                  incident.location,
                  incident.occurredOn,
                  `شدت: ${incident.severityLabel}`,
                  incident.reporter && `ثبت‌کننده: ${incident.reporter}`,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
            </div>
            <Badge label={incident.statusLabel} color={incident.statusColor} />
          </header>

          <Card title="شرح">
            <p
              className="whitespace-pre-wrap text-body leading-7"
              style={{ color: 'var(--text-primary)' }}
            >
              {incident.description}
            </p>
            {incident.attachments.length > 0 && (
              <ul className="mt-3 flex flex-col gap-1 text-small">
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
                        onClick={() => void hide(a.id)}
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
                {file && (
                  <button
                    type="button"
                    onClick={() => void upload()}
                    className="rounded-lg px-3 py-1.5 text-small font-bold text-white"
                    style={{ backgroundColor: 'var(--color-brand-500)' }}
                  >
                    بارگذاری
                  </button>
                )}
              </div>
            )}
          </Card>

          {manage && (
            <Card title="رسیدگی">
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <SelectField
                  label="وضعیت"
                  options={STATUSES}
                  value={incident.status}
                  disabled={saving}
                  onChange={(e) => void changeStatus(e.target.value)}
                />
                <SelectField
                  label="چه کسانی ببینند"
                  options={VISIBILITIES}
                  value={incident.visibility}
                  disabled={saving}
                  onChange={(e) =>
                    e.target.value === 'units'
                      ? void chooseUnits()
                      : void change({ visibility: e.target.value })
                  }
                />
                <SelectField
                  label="مسئولِ پیگیری"
                  placeholder="بی مسئول"
                  options={data.managers}
                  value={incident.assigneeId ?? ''}
                  disabled={saving}
                  onChange={(e) =>
                    void change({ assignee_id: e.target.value ? Number(e.target.value) : null })
                  }
                />
                <SelectField
                  label="هزینه‌ی ثبت‌شده‌ی مرتبط"
                  placeholder="بی هزینه"
                  options={(expenses.data?.data ?? []).map((e) => ({
                    value: e.id,
                    label: `${e.title} (${formatMoney(e.amount)})`,
                  }))}
                  value={incident.expenseId ?? ''}
                  disabled={saving}
                  onChange={(e) =>
                    void change({ expense_id: e.target.value ? Number(e.target.value) : null })
                  }
                />
              </div>
              <div
                className="mt-3 flex flex-wrap items-center gap-2 text-small"
                style={{ color: 'var(--text-secondary)' }}
              >
                {incident.adminNote && <span>یادداشت: {incident.adminNote}</span>}
                <button
                  type="button"
                  onClick={() => void addNote()}
                  className="rounded-lg border px-2.5 py-1 font-semibold"
                  style={{ borderColor: 'var(--border-default)' }}
                >
                  یادداشتِ مدیر
                </button>
              </div>
            </Card>
          )}

          <Card title="تاریخچه">
            <ol
              className="flex flex-col gap-2 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              {data.history.map((row, index) => (
                <li key={`${row.at}-${index}`}>
                  <strong style={{ color: 'var(--text-primary)' }}>{row.summary}</strong>
                  {' · '}
                  {[row.at, row.actor].filter(Boolean).join(' · ')}
                  {row.note && <p className="mt-0.5">{row.note}</p>}
                </li>
              ))}
            </ol>
          </Card>
        </>
      )}
    </div>
  )
}
