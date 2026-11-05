import { useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { EyeOff, Loader2, Plus } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { FilePicker } from '@/shared/ui/DocumentUi'
import { api } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { isoOf, todayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'

export type { HistoryRow } from '@/shared/ui/DocumentUi'

export interface Option {
  value: number | string
  label: string
}

export interface AttachmentRow {
  id: number
  name: string
  restricted: boolean
  hidden: boolean
  url: string
}

/** امروز به وقتِ تهران، به قالبِ میلادیِ سرور */
export const today = () => {
  const { jy, jm, jd } = todayInTehran()
  return isoOf(jy, jm, jd)
}

/** یک بخشِ متنی از سند؛ خالی که باشد چیزی نشان نمی‌دهد */
export function TextBlock({ title, text }: { title: string; text: string | null | undefined }) {
  if (!text) return null
  return (
    <div className="flex flex-col gap-1">
      <strong className="text-small" style={{ color: 'var(--text-primary)' }}>
        {title}
      </strong>
      <p
        className="whitespace-pre-wrap text-small leading-6"
        style={{ color: 'var(--text-secondary)' }}
      >
        {text}
      </p>
    </div>
  )
}

export { HistoryCard } from '@/shared/ui/DocumentUi'

/** انتخابِ چندتایی از یک فهرست؛ شناسه‌ها را سرور دوباره می‌سنجد */
export function CheckList({
  label,
  options,
  value,
  onChange,
  error,
}: {
  label: string
  options: Option[]
  value: number[]
  onChange: (next: number[]) => void
  error?: string
}) {
  return (
    <fieldset className="flex flex-col gap-1.5 text-small">
      <legend className="mb-1 font-semibold" style={{ color: 'var(--text-secondary)' }}>
        {label}
      </legend>
      <div
        className="flex max-h-40 flex-col gap-1 overflow-y-auto rounded-xl border p-2.5"
        style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
      >
        {options.length === 0 && <span>گزینه‌ای نیست.</span>}
        {options.map((option) => {
          const id = Number(option.value)
          return (
            <label key={id} className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={value.includes(id)}
                onChange={(e) =>
                  onChange(e.target.checked ? [...value, id] : value.filter((v) => v !== id))
                }
              />
              {option.label}
            </label>
          )
        })}
      </div>
      {error && <span style={{ color: 'var(--color-danger)' }}>{error}</span>}
    </fieldset>
  )
}

/** پیوست‌های سند: پنهان می‌شوند، نه حذف. پیوستِ محدود فقط برای مدیر و طرفین می‌آید و مرزش در سرور است. */
export function AttachmentsCard({
  basePath,
  rows,
  canEdit,
}: {
  basePath: string
  rows: AttachmentRow[]
  canEdit: boolean
}) {
  const client = useQueryClient()
  const [file, setFile] = useState<File | null>(null)
  const [restricted, setRestricted] = useState(false)
  const [busy, setBusy] = useState(false)
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.documents.all() })

  async function add() {
    if (!file) return
    setBusy(true)
    try {
      const form = new FormData()
      form.append('attachment', file)
      if (restricted) form.append('restricted', '1')
      const res = await api<{ message: string }>(`${basePath}/attachments`, {
        method: 'POST',
        body: form,
      })
      toastSuccess(res.message)
      setFile(null)
      setRestricted(false)
      refresh()
    } catch (error) {
      alertError(error, 'افزودنِ پیوست ممکن نشد.')
    } finally {
      setBusy(false)
    }
  }

  async function hide(row: AttachmentRow) {
    try {
      const res = await api<{ message: string }>(`${basePath}/attachments/${row.id}/hide`, {
        method: 'POST',
      })
      toastSuccess(res.message)
      refresh()
    } catch (error) {
      alertError(error, 'پنهان‌کردنِ پیوست ممکن نشد.')
    }
  }

  if (rows.length === 0 && !canEdit) return null

  return (
    <Card title="پیوست‌ها">
      <div className="flex flex-col gap-2 text-small" style={{ color: 'var(--text-secondary)' }}>
        {rows.map((row) => (
          <div key={row.id} className="flex flex-wrap items-center justify-between gap-2">
            <a
              href={row.url}
              target="_blank"
              rel="noopener"
              style={{ color: 'var(--color-brand-600)' }}
            >
              {row.name}
              {row.restricted && ' · محدود'}
              {row.hidden && ' · پنهان'}
            </a>
            {canEdit && !row.hidden && (
              <button
                type="button"
                aria-label={`پنهان‌کردن ${row.name}`}
                onClick={() => void hide(row)}
                className="flex h-7 w-7 items-center justify-center rounded-lg"
                style={{ color: 'var(--text-secondary)' }}
              >
                <EyeOff size={13} />
              </button>
            )}
          </div>
        ))}
        {canEdit && (
          <div className="mt-1 flex flex-col gap-2">
            <FilePicker file={file} onChange={setFile} label="انتخابِ پیوست" />
            {file && (
              <>
                <label className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    checked={restricted}
                    onChange={(e) => setRestricted(e.target.checked)}
                  />
                  پیوستِ محدود؛ فقط مدیران و طرفین
                </label>
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => void add()}
                  className="flex items-center justify-center gap-2 rounded-xl py-2 font-bold text-white disabled:opacity-60"
                  style={{ backgroundColor: 'var(--color-brand-500)' }}
                >
                  {busy ? <Loader2 size={14} className="animate-spin" /> : <Plus size={14} />}
                  افزودن
                </button>
              </>
            )}
          </div>
        )}
      </div>
    </Card>
  )
}

export function PageHeader({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <header className="flex flex-wrap items-center justify-between gap-3">
      <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
        {title}
      </h1>
      {children}
    </header>
  )
}
