/* نشانِ وضعیت و انتخابِ پیوست برای عملیات و اسناد (۱۴/۶، ۱۴/۷): یک فایل تا باندلر چانکِ ریزِ تازه نسازد (`bundleBudget`). */
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Paperclip, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { looseMatch } from '@/shared/lib/looseMatch'
import { queryKeys } from '@/shared/lib/queryKeys'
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
  label = 'افزودن پیوست (اختیاری)',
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

/** انتخابِ چندتایی از یک فهرست؛ شناسه‌ها را سرور دوباره می‌سنجد */
export function CheckList({
  label,
  options,
  value,
  onChange,
  error,
}: {
  label: string
  options: { value: number | string; label: string }[]
  value: number[]
  onChange: (next: number[]) => void
  error?: string
}) {
  const [search, setSearch] = useState('')
  const shown = search ? options.filter((o) => looseMatch(o.label, search)) : options
  return (
    <fieldset className="flex flex-col gap-1.5 text-small">
      <legend className="mb-1 font-semibold" style={{ color: 'var(--text-secondary)' }}>
        {label}
        {value.length > 0 && ` (${formatNumber(value.length)} انتخاب)`}
      </legend>
      {options.length > 8 && (
        <input
          type="search"
          aria-label={`جستجو در ${label}`}
          placeholder="جستجو…"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          className="field w-full rounded-xl px-3 py-2 text-small"
        />
      )}
      <div
        className="flex max-h-40 flex-col gap-1 overflow-y-auto rounded-xl border p-2.5"
        style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
      >
        {shown.length === 0 && <span>گزینه‌ای نیست.</span>}
        {shown.map((option) => {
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

/**
 * کلیدِ کشوییِ بزرگ با توضیح، در زمینه‌ی خودش و جدا از فرم («جزئیات ۳»، بندهای ۷ و ۱۵): روشن و خاموش‌بودن با متن هم گفته
 * می‌شود، نه فقط با رنگ.
 */
export function ToggleCard({
  title,
  on,
  off,
  checked,
  onChange,
  disabled = false,
}: {
  title: string
  /** توضیحِ حالتِ روشن و خاموش */
  on: string
  off: string
  checked: boolean
  onChange: (next: boolean) => void
  disabled?: boolean
}) {
  return (
    <label
      className={`flex items-center justify-between gap-4 rounded-2xl border p-5 transition-colors ${disabled ? 'opacity-60' : 'cursor-pointer'}`}
      style={{
        borderColor: checked ? 'var(--color-brand-500)' : 'var(--border-default)',
        backgroundColor: checked
          ? 'color-mix(in srgb, var(--color-brand-500) 10%, var(--surface-base))'
          : 'var(--surface-sunken)',
      }}
    >
      <span className="min-w-0">
        <span
          className="flex flex-wrap items-center gap-2 text-base font-extrabold"
          style={{ color: 'var(--text-primary)' }}
        >
          {title}
          <ToneBadge label={checked ? 'روشن' : 'خاموش'} color={checked ? 'emerald' : 'slate'} />
        </span>
        <span className="mt-1 block text-body leading-7" style={{ color: 'var(--text-secondary)' }}>
          {checked ? on : off}
        </span>
      </span>
      <input
        type="checkbox"
        role="switch"
        aria-label={title}
        checked={checked}
        disabled={disabled}
        onChange={(event) => onChange(event.target.checked)}
        className="peer sr-only"
      />
      <span
        aria-hidden
        className="relative shrink-0 rounded-full transition-colors peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--color-brand-500)]"
        style={{
          width: 68,
          height: 36,
          backgroundColor: checked ? 'var(--color-brand-500)' : 'var(--text-tertiary)',
        }}
      >
        <span
          className="absolute rounded-full bg-white shadow"
          style={{
            top: 4,
            width: 28,
            height: 28,
            insetInlineStart: checked ? 36 : 4,
            transition: 'inset-inline-start 200ms ease',
          }}
        />
      </span>
    </label>
  )
}

export interface Audience {
  units: number[]
  people: number[]
}

/**
 * گیرنده‌های «چند واحد» یا «چند نفر» (۱۶/۱۰) — اطلاعیه، خسارت و شکایت. فهرست را سرور فقط به فرستنده‌ی مجاز می‌دهد و هر
 * شناسه را دوباره می‌سنجد.
 */
export function AudienceFields({
  scope,
  value,
  onChange,
  error,
}: {
  /** `units` یا `people`؛ هر چیزِ دیگر یعنی انتخابی لازم نیست */
  scope: string
  value: Audience
  onChange: (next: Audience) => void
  error?: string
}) {
  const chosen = scope === 'units' || scope === 'people'
  const { data } = useQuery({
    queryKey: queryKeys.announcements.audience(),
    queryFn: ({ signal }) =>
      api<Record<'units' | 'people', { value: number; label: string }[]>>('/audience', { signal }),
    enabled: chosen,
  })
  if (!chosen) return null

  return (
    <CheckList
      key={scope}
      label={scope === 'units' ? 'واحدها' : 'افراد'}
      options={data?.[scope] ?? []}
      value={value[scope]}
      onChange={(ids) => onChange({ ...value, [scope]: ids })}
      error={error}
    />
  )
}
