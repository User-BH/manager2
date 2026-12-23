import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import {
  Check,
  Copy,
  FileDown,
  ImageDown,
  Loader2,
  Printer,
  RefreshCw,
  ToggleLeft,
  TriangleAlert,
} from 'lucide-react'
import { PageHeader } from '@/shared/ui/Card'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { QrCode } from '@/shared/ui/QrCode'
import { api } from '@/shared/lib/api'
import { alertError, toastError } from '@/shared/lib/alert'
import { copyText } from '@/shared/lib/clipboard'
import { formatJalaliDateTime } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { download, POSTER, posterImage, posterPdf } from './poster'

interface JoinLink {
  link: string | null
  createdAt: string | null
  complexName: string
}

type Channel = 'qr' | 'direct'

const TEXT = {
  qr: {
    path: '/join-link',
    title: 'ساخت QR کد دعوت',
    empty: 'هنوز QR کدی برای این مجتمع ساخته نشده است.',
    create: 'ساخت QR کد',
    created: 'QR کد ساخته شد.',
    rotate: 'QR کد جدید',
    rotateText:
      'QR قبلی، هر جا چاپ یا فرستاده شده، از همین لحظه کار نمی‌کند. فایل‌ها و چاپ همین صفحه هم با کد جدید است.',
    rotated: 'QR کد جدید ساخته شد؛ قبلی دیگر کار نمی‌کند.',
  },
  direct: {
    path: '/invite-link',
    title: 'ساخت لینک دعوت',
    empty: 'هنوز لینک دعوتی برای این مجتمع ساخته نشده است.',
    create: 'ساخت لینک دعوت',
    created: 'لینک دعوت ساخته شد.',
    rotate: 'لینک جدید',
    rotateText: 'لینک قبلی از همین لحظه کار نمی‌کند و فقط لینک جدید پذیرفته می‌شود.',
    rotated: 'لینک جدید ساخته شد؛ قبلی دیگر کار نمی‌کند.',
  },
} as const

export const InviteQrPage = () => <InviteCode channel="qr" />
export const InviteLinkPage = () => <InviteCode channel="direct" />

/**
 * QR و لینکِ دعوت (مرحلهٔ ۱۶ · فاز ۶). دو کدِ جدا با دو معنا: QR درخواست می‌سازد و مدیر تأیید می‌کند؛ لینک همان لحظه عضو
 * می‌کند. برای همین هشدارِ «در مجتمع نچسبانید» فقط زیرِ لینک است و لینک QR ندارد.
 */
function InviteCode({ channel }: { channel: Channel }) {
  const text = TEXT[channel]
  useDocumentTitle(text.title)
  const { run, pendingKey } = useAction()
  const [copied, setCopied] = useState<string | null>(null)
  const [saving, setSaving] = useState<'pdf' | 'image' | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.joinLink.current(channel),
    queryFn: ({ signal }) => api<JoinLink>(text.path, { signal }),
  })

  const change = (
    key: string,
    method: 'POST' | 'DELETE',
    path: string,
    options: Parameters<typeof run>[1],
  ) =>
    run(() => api<JoinLink>(path, { method }), {
      key,
      invalidate: [queryKeys.joinLink.current(channel)],
      ...options,
    })

  async function save(kind: 'pdf' | 'image') {
    if (!data?.link) return
    setSaving(kind)
    try {
      if (kind === 'pdf')
        download(await posterPdf(data.link, data.complexName), 'sakena-invite.pdf')
      else download(await posterImage(data.link, data.complexName), 'sakena-invite.png')
    } catch (err) {
      alertError(err, 'ساخت فایل ممکن نشد؛ از دکمه‌ی چاپ استفاده کنید.')
    } finally {
      setSaving(null)
    }
  }

  async function copy(link: string) {
    if (await copyText(link)) setCopied(link)
    else toastError('کپی ممکن نشد؛ لینک را دستی بردارید.')
  }

  const secondary =
    'flex items-center justify-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold disabled:opacity-60'
  const secondaryStyle = { borderColor: 'var(--border-default)', color: 'var(--text-primary)' }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={text.title} back="/invitations" />

      {channel === 'direct' && (
        <p
          role="note"
          className="flex items-start gap-2 rounded-2xl border p-4 text-small leading-7"
          style={{
            borderColor: 'color-mix(in srgb, var(--color-danger) 35%, transparent)',
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 7%, transparent)',
            color: 'var(--text-primary)',
          }}
        >
          <TriangleAlert
            size={18}
            className="mt-1 shrink-0"
            style={{ color: 'var(--color-danger)' }}
          />
          این لینک را فقط در اختیار واحدها بگذارید، مثلاً در گروه خودشان. آن را در مجتمع نچسبانید و
          عمومی منتشر نکنید: هر کس با آن وارد شود، بدون تأیید شما عضو مجتمع می‌شود.
        </p>
      )}

      {isLoading && <FormSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && !data.link && (
        <section
          className="flex flex-col items-center gap-4 rounded-3xl border px-4 py-12 text-center"
          style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
        >
          <p className="text-body" style={{ color: 'var(--text-secondary)' }}>
            {text.empty}
          </p>
          <button
            type="button"
            disabled={pendingKey !== null}
            onClick={() => void change('create', 'POST', text.path, { success: text.created })}
            className="rounded-xl px-6 py-3 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {text.create}
          </button>
        </section>
      )}

      {data?.link && (
        <>
          {channel === 'qr' && (
            <article className="print-poster mx-auto flex w-full max-w-xl flex-col items-center gap-4 rounded-3xl border p-6 text-center sm:p-8">
              <h2 className="text-2xl font-extrabold sm:text-3xl">{data.complexName}</h2>
              <p className="text-base font-bold">{POSTER.invite}</p>
              <QrCode value={data.link} label={`QR دعوت به ${data.complexName}`} size={260} />
              <ol className="flex list-inside list-[persian] flex-col gap-1.5 text-start text-small">
                {POSTER.steps.map((step) => (
                  <li key={step}>{step}</li>
                ))}
              </ol>
              <p className="text-small font-bold">{POSTER.brand}</p>
            </article>
          )}

          <section
            className="no-print mx-auto flex w-full max-w-xl flex-col gap-3 rounded-3xl border p-4 sm:p-5"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            {channel === 'direct' && (
              <div className="flex flex-col gap-2 sm:flex-row">
                <input
                  readOnly
                  value={data.link}
                  dir="ltr"
                  aria-label="لینک دعوت"
                  onFocus={(event) => event.currentTarget.select()}
                  className="field min-w-0 flex-1 rounded-xl px-3 py-3 text-small"
                />
                <button
                  type="button"
                  onClick={() => void copy(data.link as string)}
                  className="flex items-center justify-center gap-1.5 rounded-xl px-5 py-3 text-small font-bold text-white"
                  style={{ backgroundColor: 'var(--color-brand-500)' }}
                >
                  {copied === data.link ? <Check size={15} /> : <Copy size={15} />}
                  {copied === data.link ? 'کپی شد' : 'کپی لینک'}
                </button>
              </div>
            )}

            {channel === 'qr' && (
              <div className="grid gap-2 sm:grid-cols-3">
                <button
                  type="button"
                  onClick={() => void save('pdf')}
                  disabled={saving !== null}
                  className={secondary}
                  style={secondaryStyle}
                >
                  {saving === 'pdf' ? (
                    <Loader2 size={15} className="animate-spin" />
                  ) : (
                    <FileDown size={15} />
                  )}
                  دانلود PDF
                </button>
                <button
                  type="button"
                  onClick={() => void save('image')}
                  disabled={saving !== null}
                  className={secondary}
                  style={secondaryStyle}
                >
                  {saving === 'image' ? (
                    <Loader2 size={15} className="animate-spin" />
                  ) : (
                    <ImageDown size={15} />
                  )}
                  دانلود تصویر
                </button>
                <button
                  type="button"
                  onClick={() => window.print()}
                  className={secondary}
                  style={secondaryStyle}
                >
                  <Printer size={15} />
                  چاپ
                </button>
              </div>
            )}

            <div className="grid gap-2 sm:grid-cols-2">
              <button
                type="button"
                disabled={pendingKey !== null}
                onClick={() =>
                  void change('rotate', 'POST', `${text.path}/rotate`, {
                    confirm: {
                      title: `${text.rotate} ساخته شود؟`,
                      text: text.rotateText,
                      confirmLabel: text.rotate,
                      danger: true,
                    },
                    success: text.rotated,
                  })
                }
                className={secondary}
                style={secondaryStyle}
              >
                <RefreshCw size={15} />
                {text.rotate}
              </button>
              <button
                type="button"
                disabled={pendingKey !== null}
                onClick={() =>
                  void change('disable', 'DELETE', text.path, {
                    confirm: {
                      title: 'خاموش شود؟',
                      text: 'تا وقتی دوباره نسازید، کسی از این راه وارد نمی‌شود. اعضای فعلی و درخواست‌های رسیده می‌مانند.',
                      confirmLabel: 'خاموش کن',
                      danger: true,
                    },
                    success: 'خاموش شد.',
                  })
                }
                className={secondary}
                style={{ ...secondaryStyle, color: 'var(--text-secondary)' }}
              >
                <ToggleLeft size={15} />
                خاموش کردن
              </button>
            </div>
            {data.createdAt && (
              <p className="text-center text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                ساخته‌شده در {formatJalaliDateTime(new Date(data.createdAt))}
              </p>
            )}
          </section>
        </>
      )}
    </div>
  )
}
