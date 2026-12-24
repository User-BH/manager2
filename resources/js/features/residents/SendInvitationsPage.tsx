import { useRef, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Copy, FileSpreadsheet, History, Loader2, Send, X } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { PendingInvitations } from '@/shared/ui/PendingInvitations'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastError } from '@/shared/lib/alert'
import { copyText } from '@/shared/lib/clipboard'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { filterMobile } from '@/shared/lib/inputFilters'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { InvitationHistoryPanel } from './InvitationHistoryPanel'

const MOBILE = /^09\d{9}$/

const schema = z.object({
  phones: z
    .array(z.string())
    .refine((phones) => phones.some((phone) => phone !== ''), 'حداقل یک شماره بنویسید.')
    .refine(
      (phones) => phones.every((phone) => phone === '' || MOBILE.test(phone)),
      'شماره‌ها باید موبایل ایرانی و یازده رقم باشند (۰۹…).',
    )
    .refine((phones) => {
      const filled = phones.filter(Boolean)
      return new Set(filled).size === filled.length
    }, 'یک شماره دو بار نوشته شده است.'),
})

interface Options {
  maxRows: number
  canSendSms: boolean
  smsBlockReason: string | null
}

interface RowResult {
  phone: string
  status: 'invited' | 'duplicate' | 'invalid' | 'failed'
  message: string | null
  link: string | null
  sms: 'not_requested' | 'sent' | 'failed' | 'skipped'
}

interface Outcome {
  message: string
  results: RowResult[]
  smsNote: string | null
}

interface Preview {
  phones: string[]
  alreadyMembers: string[]
  duplicates: number
  unreadable: string[]
  leftOut: number
}

/**
 * «ارسال دعوت» (مرحلهٔ ۱۶ · فاز ۶): یا چند شماره‌ی دستی — اول تعداد، بعد همان تعداد خانه — یا فایلِ اکسل که خوانده و
 * پیش‌نمایش می‌شود و فقط با تأییدِ مدیر فرستاده می‌شود. واحد این‌جا پرسیده نمی‌شود: گیرنده پس از پذیرفتن خودش می‌نویسد.
 */
export function SendInvitationsPage() {
  useDocumentTitle('ارسال دعوت')
  const queryClient = useQueryClient()
  const [withSms, setWithSms] = useState(true)
  const [outcome, setOutcome] = useState<Outcome | null>(null)
  const [showingHistory, setShowingHistory] = useState(false)

  const { data: options } = useQuery({
    queryKey: queryKeys.sentInvitations.bulkOptions(),
    queryFn: ({ signal }) => api<Options>('/sent-invitations/bulk', { signal }),
  })

  async function send(phones: string[]): Promise<boolean> {
    try {
      setOutcome(
        await api<Outcome>('/sent-invitations/bulk', {
          method: 'POST',
          body: {
            rows: phones.map((phone) => ({ phone })),
            send_sms: withSms && Boolean(options?.canSendSms),
          },
        }),
      )
      void queryClient.invalidateQueries({ queryKey: queryKeys.sentInvitations.all() })
      return true
    } catch (error) {
      alertError(error, 'ارسال دعوت‌ها ممکن نشد.')
      return false
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="ارسال دعوت"
        text="گیرنده دعوت را در داشبوردش می‌بیند و می‌پذیرد؛ شماره‌ی واحد را خودش می‌نویسد."
        back="/invitations/in-app"
      >
        <button
          type="button"
          onClick={() => setShowingHistory(true)}
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          <History size={15} />
          تاریخچه ارسال دعوت
        </button>
      </PageHeader>

      {options &&
        (options.canSendSms ? (
          <label
            className="flex items-start gap-2 text-small leading-6"
            style={{ color: 'var(--text-secondary)' }}
          >
            <input
              type="checkbox"
              checked={withSms}
              onChange={(event) => setWithSms(event.target.checked)}
              className="mt-1"
            />
            پیامک خبر هم برود (هر ارسال، یک بار از سهمیه‌ی پیامک این ماه)
          </label>
        ) : (
          <p className="text-small leading-6" style={{ color: 'var(--text-tertiary)' }}>
            پیامک در دسترس نیست: {options.smsBlockReason} گیرنده دعوت را در داشبوردش می‌بیند. اگر
            خواستید، لینک دعوت را هم خودتان برایش بفرستید.
          </p>
        ))}

      <div className="grid items-start gap-5 lg:grid-cols-2">
        <ManualInvite max={options?.maxRows ?? 20} onSend={send} />
        <SheetInvite onSend={send} />
      </div>

      <PendingInvitations kind="residents" />

      {outcome && <OutcomeModal outcome={outcome} onClose={() => setOutcome(null)} />}
      <Modal
        open={showingHistory}
        title="تاریخچه ارسال دعوت"
        onClose={() => setShowingHistory(false)}
      >
        <InvitationHistoryPanel kind="invites" />
      </Modal>
    </div>
  )
}

function ManualInvite({
  max,
  onSend,
}: {
  max: number
  onSend: (phones: string[]) => Promise<boolean>
}) {
  const [count, setCount] = useState('')
  const {
    control,
    setValue,
    reset,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { phones: [] },
  })
  const phones = useWatch({ control, name: 'phones' })
  const wanted = Number(count)
  const valid = Number.isInteger(wanted) && wanted >= 1 && wanted <= max

  // خانه‌های پُرشده با عوض‌شدنِ تعداد نمی‌پرند
  const open = () =>
    setValue(
      'phones',
      Array.from({ length: wanted }, (_, index) => phones[index] ?? ''),
    )

  async function submit({ phones: written }: { phones: string[] }) {
    if (await onSend(written.filter(Boolean))) {
      reset({ phones: [] })
      setCount('')
    }
  }

  const problem = errors.phones?.message ?? errors.phones?.root?.message

  return (
    <Card title="نوشتن شماره‌ها" subtitle={`در هر ارسال تا ${formatNumber(max)} شماره`}>
      <div className="flex items-end gap-2">
        <label
          className="flex min-w-0 flex-1 flex-col gap-1.5 text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          به چند نفر دعوت می‌فرستید؟
          <input
            value={toPersianDigits(count)}
            onChange={(event) => setCount(filterMobile(event.target.value).value.slice(0, 3))}
            onKeyDown={(event) => {
              if (event.key === 'Enter' && valid) {
                event.preventDefault()
                open()
              }
            }}
            inputMode="numeric"
            className="field rounded-xl px-3 py-2.5 text-body"
          />
        </label>
        <button
          type="button"
          onClick={open}
          disabled={!valid}
          className="rounded-xl px-5 py-2.5 text-small font-bold text-white disabled:opacity-50"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          تأیید
        </button>
      </div>
      {count !== '' && !valid && (
        <p className="mt-2 text-small" style={{ color: 'var(--color-danger)' }}>
          عددی از ۱ تا {formatNumber(max)} بنویسید؛ برای تعداد بیشتر از فایل اکسل استفاده کنید.
        </p>
      )}

      {phones.length > 0 && (
        <form
          noValidate
          onSubmit={(event) => void handleSubmit(submit)(event)}
          className="mt-4 flex flex-col gap-3"
        >
          <div className="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2">
            {phones.map((phone, index) => (
              <input
                // ردیف‌ها جابه‌جا نمی‌شوند؛ جای هر خانه همان شماره‌ی آن است
                key={index}
                value={toPersianDigits(phone)}
                onChange={(event) =>
                  setValue(
                    'phones',
                    phones.map((old, i) =>
                      i === index ? filterMobile(event.target.value).value : old,
                    ),
                    { shouldValidate: errors.phones !== undefined },
                  )
                }
                aria-label={`موبایل نفر ${formatNumber(index + 1)}`}
                aria-invalid={
                  (phone !== '' && !MOBILE.test(phone) && Boolean(problem)) || undefined
                }
                placeholder="۰۹۱۲۳۴۵۶۷۸۹"
                inputMode="tel"
                autoComplete="off"
                dir="ltr"
                className="field rounded-xl px-3 py-2.5 text-center text-body tabular-nums"
              />
            ))}
          </div>
          {problem && (
            <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
              {problem}
            </p>
          )}
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}
            ارسال دعوت
          </button>
        </form>
      )}
    </Card>
  )
}

function SheetInvite({ onSend }: { onSend: (phones: string[]) => Promise<boolean> }) {
  const input = useRef<HTMLInputElement>(null)
  const [preview, setPreview] = useState<Preview | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function read(file: File | undefined) {
    if (!file) return
    setError(null)
    setPreview(null)
    if (!/\.(xlsx|xls|csv)$/i.test(file.name))
      return setError('فقط فایل اکسل (xlsx، xls) یا csv پذیرفته می‌شود.')
    if (file.size > 2 * 1024 * 1024) return setError('حجم فایل باید کمتر از ۲ مگابایت باشد.')

    setBusy(true)
    const body = new FormData()
    body.append('file', file)
    try {
      setPreview(await api<Preview>('/sent-invitations/import', { method: 'POST', body }))
    } catch (err) {
      setError(
        err instanceof ApiError
          ? (err.fieldError('file') ?? err.message)
          : 'فایل خوانده نشد؛ دوباره تلاش کنید.',
      )
    } finally {
      setBusy(false)
      // همان فایلِ اصلاح‌شده را بشود دوباره برگزید
      if (input.current) input.current.value = ''
    }
  }

  async function confirm() {
    if (!preview) return
    const ok = await confirmAction({
      title: `به ${formatNumber(preview.phones.length)} شماره دعوت فرستاده شود؟`,
      text: 'نتیجه‌ی هر شماره جدا گزارش می‌شود.',
      confirmLabel: 'ارسال دعوت',
    })
    if (!ok) return
    setBusy(true)
    if (await onSend(preview.phones)) setPreview(null)
    setBusy(false)
  }

  const remove = (phone: string) =>
    setPreview((current) =>
      current ? { ...current, phones: current.phones.filter((p) => p !== phone) } : current,
    )

  const notes =
    preview &&
    [
      preview.alreadyMembers.length > 0 &&
        `${formatNumber(preview.alreadyMembers.length)} شماره از قبل عضو همین مجتمع بود و دوباره دعوت نشد.`,
      preview.duplicates > 0 && `${formatNumber(preview.duplicates)} شماره تکراری بود.`,
      preview.unreadable.length > 0 &&
        `این خانه‌ها موبایل ایرانی نبودند: ${preview.unreadable.join('، ')}`,
      preview.leftOut > 0 &&
        `${formatNumber(preview.leftOut)} شماره در این ارسال جا نشد؛ بعد از این ارسال دوباره همین فایل را بدهید.`,
    ].filter(Boolean)

  return (
    <Card title="فایل اکسل" subtitle="شماره‌ها در هر خانه‌ای از فایل باشند خوانده می‌شوند">
      <input
        ref={input}
        type="file"
        accept=".xlsx,.xls,.csv"
        aria-label="فایل اکسل شماره‌ها"
        className="sr-only"
        onChange={(event) => void read(event.target.files?.[0])}
      />
      <button
        type="button"
        onClick={() => input.current?.click()}
        disabled={busy}
        className="flex w-full flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-8 text-small font-semibold disabled:opacity-60"
        style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
      >
        {busy ? (
          <Loader2 size={24} className="animate-spin" />
        ) : (
          <FileSpreadsheet size={24} style={{ color: 'var(--color-brand-500)' }} />
        )}
        انتخاب فایل (xlsx، xls یا csv)
      </button>
      {error && (
        <p role="alert" className="mt-3 text-small" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}

      {preview && (
        <div className="mt-4 flex flex-col gap-3">
          <p className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
            {preview.phones.length > 0
              ? `${formatNumber(preview.phones.length)} شماره آماده‌ی ارسال است`
              : 'شماره‌ی جدیدی در این فایل نیست.'}
          </p>
          {notes?.map((note) => (
            <p
              key={String(note)}
              className="text-small leading-6"
              style={{ color: 'var(--text-tertiary)' }}
            >
              {note}
            </p>
          ))}
          <ul
            aria-label="شماره‌های خوانده‌شده"
            className="flex max-h-64 flex-wrap gap-2 overflow-y-auto"
          >
            {preview.phones.map((phone) => (
              <li
                key={phone}
                className="flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-small tabular-nums"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
              >
                <bdi>{toPersianDigits(phone)}</bdi>
                <button
                  type="button"
                  onClick={() => remove(phone)}
                  aria-label={`برداشتن ${toPersianDigits(phone)}`}
                >
                  <X size={13} style={{ color: 'var(--text-tertiary)' }} />
                </button>
              </li>
            ))}
          </ul>
          {preview.phones.length > 0 && (
            <button
              type="button"
              onClick={() => void confirm()}
              disabled={busy}
              className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {busy ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}
              تأیید و ارسال به همه
            </button>
          )}
        </div>
      )}
    </Card>
  )
}

const SMS_LABEL: Record<RowResult['sms'], string | null> = {
  not_requested: null,
  sent: 'پیامک رفت',
  failed: 'پیامک نرفت',
  skipped: 'پیامک فرستاده نشد',
}

/** نتیجه‌ی هر شماره؛ پیوندِ شخصی فقط همین یک بار دیده می‌شود (توکنِ خام جایی ذخیره نیست) */
function OutcomeModal({ outcome, onClose }: { outcome: Outcome; onClose: () => void }) {
  const [copied, setCopied] = useState<string | null>(null)

  async function copy(link: string) {
    if (await copyText(link)) setCopied(link)
    else toastError('کپی ممکن نشد؛ لینک را دستی بردارید.')
  }

  return (
    <Modal open title="نتیجه‌ی ارسال" onClose={onClose}>
      <div className="flex flex-col gap-3">
        <p className="text-body font-semibold" style={{ color: 'var(--text-primary)' }}>
          {outcome.message}
        </p>
        {outcome.smsNote && (
          <p className="text-small" style={{ color: 'var(--color-danger)' }}>
            {outcome.smsNote}
          </p>
        )}
        <ul className="flex max-h-96 flex-col gap-2 overflow-y-auto">
          {outcome.results.map((row, index) => (
            <li
              key={`${row.phone}-${index}`}
              className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-small"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <span className="min-w-0">
                <bdi className="font-bold tabular-nums" style={{ color: 'var(--text-primary)' }}>
                  {toPersianDigits(row.phone)}
                </bdi>
                <span
                  className="ms-2"
                  style={{
                    color:
                      row.status === 'invited' ? 'var(--state-success)' : 'var(--color-danger)',
                  }}
                >
                  {row.message}
                </span>
                {SMS_LABEL[row.sms] && (
                  <span className="ms-2" style={{ color: 'var(--text-tertiary)' }}>
                    {SMS_LABEL[row.sms]}
                  </span>
                )}
              </span>
              {row.link && (
                <button
                  type="button"
                  onClick={() => void copy(row.link as string)}
                  className="flex items-center gap-1 rounded-lg border px-2.5 py-1 font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                >
                  {copied === row.link ? <Check size={12} /> : <Copy size={12} />}
                  {copied === row.link ? 'کپی شد' : 'کپی لینک'}
                </button>
              )}
            </li>
          ))}
        </ul>
      </div>
    </Modal>
  )
}
