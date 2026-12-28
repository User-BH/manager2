import { Fragment, useEffect, useRef, useState, type ReactNode } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import {
  Check,
  CheckCheck,
  Download,
  FileText,
  Loader2,
  Lock,
  Paperclip,
  Send,
  X,
} from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { MAX_DOCUMENTS, TICKET_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { CharCount } from '@/shared/ui/Field'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { TICKET_BODY_MAX, TICKET_STAFF_BODY_MAX, type TicketMessage } from './ticketTypes'

/** پیامِ تازه‌ی طرفِ مقابل بی تازه‌کردنِ صفحه می‌رسد */
export const TICKET_POLL_MS = 12_000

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
 * نشانِ وضعیتِ تیکت — درونِ همین ماژولِ مشترکِ صفحه‌های تیکت: نه وام از ویژگیِ دیگر (مرزِ ویژگی‌ها) و نه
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
 * گفت‌وگوی تیکت به شکلِ پیام‌رسان («جزئیات ۳»، بندِ ۵) — مشترکِ صفحه‌ی کاربر و صفحه‌ی سوپر ادمین: پیام‌های خودم یک سو و
 * طرفِ مقابل سوی دیگر، جداکننده‌ی روز، فایل‌ها، «دیده شد» و رویدادها در همان خطِ زمان. یادداشتِ داخلی فقط در پاسخِ سوپر
 * ادمین هست (سرور برای کاربر نمی‌فرستدش)؛ این‌جا جدا رنگ می‌خورد تا با پاسخ اشتباه نشود (سندِ سوپر ادمین ۶۶).
 */
export function TicketChat({
  messages,
  staff = false,
  children,
}: {
  messages: TicketMessage[]
  /** بیننده از تیمِ پشتیبانی است */
  staff?: boolean
  /** فرمِ پاسخ یا توضیحِ بسته‌بودن، چسبیده به پایینِ گفت‌وگو */
  children: ReactNode
}) {
  const list = useRef<HTMLOListElement>(null)
  const last = messages.at(-1)?.id

  // آخرین پیام دیده شود؛ فقط خودِ گفت‌وگو می‌لغزد، نه صفحه
  useEffect(() => {
    if (list.current) list.current.scrollTop = list.current.scrollHeight
  }, [last])

  return (
    <section
      className="chat-panel flex flex-col overflow-hidden rounded-2xl border"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <ol
        ref={list}
        aria-label="گفت‌وگوی تیکت"
        className="chat-log flex flex-col gap-2 overflow-y-auto p-4"
        style={{
          backgroundColor: 'color-mix(in srgb, var(--color-brand-500) 4%, var(--surface-sunken))',
        }}
      >
        {messages.map((m, index) => (
          <Fragment key={m.id}>
            {messages[index - 1]?.day !== m.day && <Pill>{m.day}</Pill>}
            {m.kind === 'event' ? (
              <Pill>
                {m.internal && <Lock size={10} className="me-1 inline" />}
                {m.event} · {m.time}
              </Pill>
            ) : (
              <Bubble message={m} mine={m.fromStaff === staff} />
            )}
          </Fragment>
        ))}
      </ol>
      <div className="shrink-0 border-t p-3" style={{ borderColor: 'var(--border-subtle)' }}>
        {children}
      </div>
    </section>
  )
}

function Pill({ children }: { children: ReactNode }) {
  return (
    <li
      className="shrink-0 self-center rounded-full px-3 py-1 text-tiny"
      style={{ backgroundColor: 'var(--surface-base)', color: 'var(--text-tertiary)' }}
    >
      {children}
    </li>
  )
}

function Bubble({ message: m, mine }: { message: TicketMessage; mine: boolean }) {
  const images = m.files.filter((file) => file.image)
  const others = m.files.filter((file) => !file.image)
  const background = m.internal
    ? 'color-mix(in srgb, var(--color-warning) 16%, var(--surface-base))'
    : mine
      ? 'color-mix(in srgb, var(--color-brand-500) 18%, var(--surface-base))'
      : 'var(--surface-base)'

  return (
    <li
      className="flex max-w-[92%] shrink-0 flex-col gap-1.5 rounded-2xl px-4 py-3 text-body"
      style={{
        alignSelf: mine ? 'flex-start' : 'flex-end',
        // گوشه‌ی تیز سمتِ گوینده
        borderStartStartRadius: mine ? 4 : undefined,
        borderStartEndRadius: mine ? undefined : 4,
        backgroundColor: background,
        border: m.internal ? '1px dashed var(--color-warning)' : '1px solid var(--border-subtle)',
        color: 'var(--text-primary)',
      }}
    >
      {(!mine || m.internal) && (
        <span
          className="flex items-center gap-1.5 text-tiny font-bold"
          style={{ color: 'var(--color-brand-600)' }}
        >
          {m.internal && <Lock size={11} />}
          {m.internal ? `یادداشت داخلی · ${m.author}` : m.author}
        </span>
      )}
      {images.length > 0 && (
        <div className={images.length > 1 ? 'grid grid-cols-2 gap-1.5' : undefined}>
          {images.map((file) => (
            <a key={file.url} href={file.url} target="_blank" rel="noopener" className="block">
              <img
                src={file.url}
                alt={file.name}
                loading="lazy"
                width={320}
                height={240}
                className="h-auto max-h-60 w-auto max-w-full rounded-lg"
              />
            </a>
          ))}
        </div>
      )}
      {others.map((file) => (
        <a
          key={file.url}
          href={file.url}
          download={file.name}
          className="flex min-w-0 items-center gap-2 rounded-xl px-3 py-2 text-small"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
        >
          <FileText size={18} className="shrink-0" style={{ color: 'var(--color-brand-600)' }} />
          <bdi className="min-w-0 flex-1 truncate">{file.name}</bdi>
          {file.sizeKb !== null && (
            <span className="shrink-0 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              {formatNumber(file.sizeKb)} کیلوبایت
            </span>
          )}
          <Download size={14} className="shrink-0" />
        </a>
      ))}
      {m.body && <p className="whitespace-pre-wrap break-words leading-7">{m.body}</p>}
      <span
        className="flex items-center gap-1 self-end text-tiny tabular-nums"
        style={{ color: 'var(--text-tertiary)' }}
      >
        {m.time}
        {mine &&
          !m.internal &&
          (m.seen ? (
            <CheckCheck
              size={14}
              aria-label="دیده شد"
              style={{ color: 'var(--color-brand-500)' }}
            />
          ) : (
            <Check size={14} aria-label="فرستاده شد" />
          ))}
      </span>
    </li>
  )
}

const replySchema = z.object({
  body: z.string().trim(),
  await_user: z.boolean(),
})

type ReplyValues = z.infer<typeof replySchema>

/** نوارِ نوشتنِ پیام با تا پنج فایل؛ `awaitOption` فقط برای تیم — «پاسخ دادم و منتظرِ کاربرم» */
export function TicketReplyForm({
  url,
  awaitOption = false,
  onSent,
}: {
  url: string
  awaitOption?: boolean
  onSent: () => void
}) {
  const upload = useUpload()
  const [files, setFiles] = useState<File[]>([])
  const [problem, setProblem] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    reset,
    control,
    formState: { errors, isSubmitting },
  } = useForm<ReplyValues>({
    resolver: zodResolver(replySchema),
    defaultValues: { body: '', await_user: false },
  })
  const message = errors.body?.message ?? problem
  const max = awaitOption ? TICKET_STAFF_BODY_MAX : TICKET_BODY_MAX
  const length = useWatch({ control, name: 'body' }).length

  async function onSubmit(values: ReplyValues) {
    if (values.body === '' && files.length === 0) {
      setProblem('متن پیام را بنویسید یا فایل بگذارید.')
      return
    }
    const form = new FormData()
    form.append('body', values.body)
    if (awaitOption) form.append('await_user', values.await_user ? '1' : '0')
    files.forEach((file) => form.append('attachments[]', file))
    try {
      await upload.send((options) => api(url, { method: 'POST', body: form, ...options }))
      reset()
      setFiles([])
      setProblem(null)
      onSent()
    } catch (error) {
      if (!isUploadCancelled(error)) alertError(error, 'فرستادن پیام ممکن نشد.')
    }
  }

  function add(list: FileList | null) {
    const chosen = Array.from(list ?? [])
    const bad = chosen.find((file) => uploadProblem(file, TICKET_EXTENSIONS) !== null)
    const good = chosen.filter((file) => uploadProblem(file, TICKET_EXTENSIONS) === null)
    const room = MAX_DOCUMENTS - files.length
    setProblem(
      bad
        ? `«${bad.name}»: ${uploadProblem(bad, TICKET_EXTENSIONS)}`
        : good.length > room
          ? `هر پیام حداکثر ${formatNumber(MAX_DOCUMENTS)} فایل می‌گیرد.`
          : null,
    )
    setFiles([...files, ...good.slice(0, room)])
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-2">
      {files.length > 0 && (
        <ul
          className="flex max-h-24 flex-wrap gap-2 overflow-y-auto"
          aria-label="فایل‌های انتخاب‌شده"
        >
          {files.map((file, index) => (
            <li
              key={`${file.name}-${index}`}
              className="flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-small"
              style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
            >
              <Paperclip size={12} />
              <bdi className="max-w-40 truncate">{file.name}</bdi>
              <button
                type="button"
                onClick={() => setFiles(files.filter((_, i) => i !== index))}
                aria-label={`برداشتن ${file.name}`}
              >
                <X size={13} />
              </button>
            </li>
          ))}
        </ul>
      )}
      <div className="flex items-end gap-2">
        <label
          className="relative flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-xl"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--color-brand-600)' }}
          title="افزودن فایل"
        >
          <Paperclip size={18} aria-hidden />
          <input
            type="file"
            multiple
            aria-label="افزودن فایل"
            accept={acceptFor(TICKET_EXTENSIONS)}
            className="sr-only"
            onChange={(event) => {
              add(event.target.files)
              event.target.value = ''
            }}
          />
        </label>
        <textarea
          {...register('body')}
          rows={2}
          maxLength={max}
          aria-label="متن پیام"
          placeholder="پیامتان را بنویسید…"
          className="field max-h-40 min-w-0 flex-1 resize-y rounded-xl px-3 py-2 text-body"
          onKeyDown={(event) => {
            if (event.key === 'Enter' && (event.ctrlKey || event.metaKey))
              void handleSubmit(onSubmit)()
          }}
        />
        <button
          type="submit"
          disabled={isSubmitting}
          aria-label="فرستادن پیام"
          className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={18} className="animate-spin" /> : <Send size={18} />}
        </button>
      </div>
      <UploadProgress upload={upload} />
      {awaitOption && (
        <label
          className="flex items-center gap-1.5 text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          <input type="checkbox" {...register('await_user')} />
          منتظر پاسخ کاربر
        </label>
      )}
      <div className="flex items-start justify-between gap-3">
        {message ? (
          <span role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
            {message}
          </span>
        ) : (
          <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
            عکس، PDF، ورد، اکسل یا پاورپوینت؛ تا {formatNumber(MAX_DOCUMENTS)} فایل ۴ مگابایتی. هر
            فایل پیش از ثبت بررسی امنیتی می‌شود.
          </span>
        )}
        <span className="shrink-0">
          <CharCount count={length} max={max} />
        </span>
      </div>
    </form>
  )
}
