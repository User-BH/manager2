import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Lock, Paperclip, Send, X } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { TICKET_IMAGE_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'
import type { TicketMessage } from './ticketTypes'

/** همان توکن‌های `--tone-*` ِ نشانِ وضعیتِ درخواست‌ها؛ نامِ رنگ از سرور (`TicketStatus::color`) */
const TONES: Record<string, string> = {
  sky: 'info',
  amber: 'warning',
  violet: 'accent',
  emerald: 'success',
  rose: 'danger',
  slate: 'neutral',
}

/**
 * نشانِ وضعیتِ تیکت — درونِ همین ماژولِ مشترکِ صفحه‌های تیکت: نه وام از `features/requests` (مرزِ ویژگی‌ها) و نه
 * فایلِ ریزِ جدا در `shared` (`bundleBudget.test.ts`).
 */
export function TicketStatusBadge({ label, color }: { label: string; color: string }) {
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

/**
 * گفت‌وگوی تیکت و فرمِ پاسخ (۱۴/۴) — مشترکِ صفحه‌ی کاربر و صفحه‌ی سوپر ادمین. یادداشتِ داخلی فقط در پاسخِ سوپر ادمین
 * هست (سرور برای کاربر نمی‌فرستدش)؛ این‌جا فقط جدا رنگ می‌خورد تا با پاسخ اشتباه نشود (سندِ سوپر ادمین ۶۶).
 */
export function TicketThread({ messages }: { messages: TicketMessage[] }) {
  return (
    <ol className="flex flex-col gap-3" aria-label="گفت‌وگوی تیکت">
      {messages.map((m) =>
        m.kind === 'event' ? (
          <li
            key={m.id}
            className="self-center rounded-full px-3 py-1 text-tiny"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-tertiary)' }}
          >
            {m.internal && <Lock size={10} className="me-1 inline" />}
            {m.event} · {m.createdAt}
          </li>
        ) : (
          <li
            key={m.id}
            className="flex max-w-[92%] flex-col gap-1.5 rounded-2xl px-4 py-3 text-body"
            style={{
              alignSelf: m.fromStaff ? 'flex-end' : 'flex-start',
              backgroundColor: m.internal
                ? 'color-mix(in srgb, var(--color-warning) 14%, transparent)'
                : m.fromStaff
                  ? 'color-mix(in srgb, var(--color-brand-500) 10%, transparent)'
                  : 'var(--surface-sunken)',
              border: m.internal ? '1px dashed var(--color-warning)' : undefined,
              color: 'var(--text-primary)',
            }}
          >
            <span
              className="flex items-center gap-1.5 text-tiny"
              style={{ color: 'var(--text-tertiary)' }}
            >
              {m.internal && (
                <>
                  <Lock size={11} /> یادداشتِ داخلی ·
                </>
              )}
              <strong>{m.author}</strong> · {m.createdAt}
            </span>
            {m.body && <p className="whitespace-pre-wrap break-words leading-7">{m.body}</p>}
            {m.attachment && (
              <a href={m.attachment.url} target="_blank" rel="noopener" className="block">
                <img
                  src={m.attachment.url}
                  alt={m.attachment.name ?? 'تصویرِ پیوست'}
                  loading="lazy"
                  width={320}
                  height={240}
                  className="h-auto max-h-60 w-auto max-w-full rounded-lg"
                />
              </a>
            )}
          </li>
        ),
      )}
    </ol>
  )
}

const replySchema = z.object({
  body: z.string().trim().min(2, 'متنِ پیام را بنویسید').max(5000, 'متن بیش از حد طولانی است'),
  await_user: z.boolean(),
})

type ReplyValues = z.infer<typeof replySchema>

/** فرمِ پاسخ با یک تصویرِ اختیاری؛ `awaitOption` فقط برای تیم — «پاسخ دادم و منتظرِ کاربرم» */
export function TicketReplyForm({
  url,
  awaitOption = false,
  submitLabel = 'فرستادن',
  onSent,
}: {
  url: string
  awaitOption?: boolean
  submitLabel?: string
  onSent: () => void
}) {
  const [file, setFile] = useState<File | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors, isSubmitting },
  } = useForm<ReplyValues>({
    resolver: zodResolver(replySchema),
    defaultValues: { body: '', await_user: false },
  })

  async function onSubmit(values: ReplyValues) {
    const form = new FormData()
    form.append('body', values.body)
    if (awaitOption) form.append('await_user', values.await_user ? '1' : '0')
    if (file) form.append('attachment', file)
    try {
      await api(url, { method: 'POST', body: form })
      reset()
      setFile(null)
      onSent()
    } catch (error) {
      alertError(error, 'فرستادنِ پیام ممکن نشد.')
    }
  }

  function pick(next: File | null) {
    const problem = next ? uploadProblem(next, TICKET_IMAGE_EXTENSIONS) : null
    setFileError(problem)
    if (!problem) setFile(next)
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-2">
      <textarea
        {...register('body')}
        rows={4}
        aria-label="متنِ پیام"
        placeholder="پیامتان را بنویسید…"
        className="field resize-y rounded-xl px-3 py-2 text-body"
      />
      {errors.body && (
        <span className="text-small" style={{ color: 'var(--color-danger)' }}>
          {errors.body.message}
        </span>
      )}
      <div className="flex flex-wrap items-center gap-3">
        {file ? (
          <span
            className="flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-small"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            <Paperclip size={12} />
            <span className="max-w-40 truncate">{file.name}</span>
            <button type="button" onClick={() => setFile(null)} aria-label="حذف تصویر">
              <X size={13} />
            </button>
          </span>
        ) : (
          <label
            className="flex cursor-pointer items-center gap-1.5 text-small"
            style={{ color: 'var(--color-brand-500)' }}
          >
            <Paperclip size={13} />
            افزودنِ تصویر
            <input
              type="file"
              accept={acceptFor(TICKET_IMAGE_EXTENSIONS)}
              className="hidden"
              onChange={(e) => pick(e.target.files?.[0] ?? null)}
            />
          </label>
        )}
        {awaitOption && (
          <label
            className="flex items-center gap-1.5 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            <input type="checkbox" {...register('await_user')} />
            منتظرِ پاسخِ کاربر
          </label>
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="ms-auto flex items-center gap-1.5 rounded-xl px-4 py-2 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={14} className="animate-spin" /> : <Send size={14} />}
          {submitLabel}
        </button>
      </div>
      {fileError && (
        <span className="text-small" style={{ color: 'var(--color-danger)' }}>
          {fileError}
        </span>
      )}
    </form>
  )
}
