/* نشانِ وضعیت و انتخابِ پیوست برای عملیات و اسناد (۱۴/۶، ۱۴/۷): یک فایل تا باندلر چانکِ ریزِ تازه نسازد (`bundleBudget`). */
import { useState } from 'react'
import { Paperclip, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ATTACHMENT_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'

const TONES: Record<string, string> = {
  sky: 'info',
  amber: 'warning',
  emerald: 'success',
  rose: 'danger',
  slate: 'neutral',
}

/** نشانِ وضعیت؛ نامِ رنگ از سرور و همان توکن‌های `--tone-*` */
export function ToneBadge({ label, color = 'slate' }: { label: string; color?: string }) {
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

export interface HistoryRow {
  at: string | null
  summary: string
  note: string | null
  actor: string | null
}

/** تاریخچه‌ی یک رکورد با زمان و انجام‌دهنده؛ آنچه هر بیننده می‌بیند را سرور می‌دهد */
export function HistoryCard({ rows }: { rows: HistoryRow[] }) {
  return (
    <Card title="تاریخچه">
      <ol
        aria-label="تاریخچه"
        className="flex flex-col gap-2 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        {rows.map((row, index) => (
          <li key={`${row.at}-${index}`}>
            <strong style={{ color: 'var(--text-primary)' }}>{row.summary}</strong>
            {' · '}
            {[row.at, row.actor].filter(Boolean).join(' · ')}
            {row.note && <p className="mt-0.5">{row.note}</p>}
          </li>
        ))}
      </ol>
    </Card>
  )
}
